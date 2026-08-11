<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentLink;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use InvalidArgumentException;

class IvrOrderMutationService
{
    public function __construct(
        private readonly OrderWorkflowService $orderWorkflowService,
        private readonly ShiprocketService $shiprocketService,
        private readonly OrderCommercialRulesService $orderCommercialRulesService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createOrUpdate(IvrCall $call, Customer $customer, array $data, bool $createWhenMissing): ?Order
    {
        $order = $this->resolveSelectedOrder($call, $customer, $data);
        $isExistingOrder = $order instanceof Order;

        if (! $isExistingOrder && ! $createWhenMissing) {
            return null;
        }

        $address = $this->shippingAddress($customer, $data, $order);
        $order = $isExistingOrder ? $this->updateOrder($order, $customer, $address, $data) : $this->createOrder($call, $customer, $address, $data);
        $itemsSubmitted = ($data['lead_type'] ?? null) === 'product_buying';

        if ($itemsSubmitted) {
            $this->replaceItems($order, $this->productItems($data));
        }

        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'IVR Order', null, [
            'ivr_call_id' => $call->id,
        ]);

        if ($isExistingOrder && $itemsSubmitted && $this->hasShiprocketOrder($order)) {
            $this->shiprocketService->syncShipmentUpdate($order->fresh(['items', 'shippingAddress', 'customer']));
        }

        return $order->fresh(['items', 'customer', 'shippingAddress']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveSelectedOrder(IvrCall $call, Customer $customer, array $data): ?Order
    {
        if (($data['order_mode'] ?? 'existing') === 'new') {
            return null;
        }

        if (! empty($data['order_id'])) {
            return Order::query()->where('customer_id', $customer->id)->find($data['order_id']);
        }

        return $call->order?->customer_id === $customer->id ? $call->order : null;
    }

    public function markCod(Order $order, string $remarks): Order
    {
        $order->forceFill([
            'payment_status' => PaymentStatus::Pending,
            'notes' => $this->appendNote($order, 'COD confirmed from IVR: '.$remarks),
            'raw_payload' => $this->ivrRawPayload($order, ['payment_option' => 'cod']),
        ])->save();

        $confirmed = $this->orderWorkflowService->transition($order->refresh(), OrderStatus::PaymentPending, $remarks, ['action' => 'ivr_cod']);
        $shipment = $this->shiprocketService->createShipmentHandoff($confirmed);

        return $this->orderWorkflowService->transition($confirmed->refresh(), OrderStatus::ShipmentCreated, 'IVR COD confirmed. Shiprocket handoff created.', [
            'action' => 'ivr_shiprocket_handoff',
            'shipment_id' => $shipment->id,
            'shiprocket_order_id' => $shipment->shiprocket_order_id,
            'shiprocket_shipment_id' => $shipment->shipment_id,
        ]);
    }

    public function recordPaymentLinkIntent(Order $order, string $action, string $remarks, PaymentLink $paymentLink): Order
    {
        $pendingBeforeLink = $this->ivrPendingAmount($order);
        $paymentOption = $action === 'partial_payment' ? 'partial_payment' : 'pay_now';
        $linkAmount = (float) $paymentLink->amount;

        if ((int) $paymentLink->order_id !== (int) $order->id || $paymentLink->status === 'failed') {
            throw new InvalidArgumentException('Payment link intent requires a generated payment link for this order.');
        }

        $rawPayload = $this->ivrRawPayload($order, [
            'payment_option' => $paymentOption,
            'payment_link_id' => $paymentLink->id,
            'payment_link_amount' => $linkAmount,
            'payment_link_status' => $paymentLink->status,
        ]);

        if ($action === 'partial_payment') {
            if (! $this->hasUsableShippingAddress($order)) {
                throw new InvalidArgumentException('Add a shipping address for this order before generating a partial payment link.');
            }

            $rawPayload['partial_payment_requested_amount'] = $linkAmount;
            $rawPayload['balance_amount'] = max(0, round($pendingBeforeLink - $linkAmount, 2));
        }

        $order->forceFill([
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::PaymentPending,
            'notes' => $this->appendNote($order, 'Payment link generated from IVR: '.$remarks),
            'raw_payload' => $rawPayload,
        ])->save();

        return $order->refresh();
    }

    private function hasUsableShippingAddress(Order $order): bool
    {
        $address = $order->shippingAddress ?: $order->loadMissing('shippingAddress')->shippingAddress;

        return $address instanceof CustomerAddress
            && trim((string) $address->address1) !== ''
            && trim((string) $address->pincode) !== '';
    }

    private function ivrPendingAmount(Order $order): float
    {
        return round(max(0, (float) $order->grand_total - $order->collectedAmount()), 2);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function ivrRawPayload(Order $order, array $attributes = []): array
    {
        $payload = array_merge((array) $order->raw_payload, $attributes);

        foreach ([
            'paid_baseline_amount',
            'shiprocket_sync_pending_after_payment',
            'shiprocket_sync_pending_reason',
            'shiprocket_synced_after_payment_at',
        ] as $crmEditKey) {
            unset($payload[$crmEditKey]);
        }

        return $payload;
    }

    public function cancel(Order $order, string $remarks): Order
    {
        $order->forceFill([
            'tags' => array_values(array_unique(array_filter([...(array) $order->tags, 'ivr_cancelled']))),
            'notes' => $this->appendNote($order, 'Cancelled from IVR: '.$remarks),
        ])->save();

        return $this->orderWorkflowService->transition($order->refresh(), OrderStatus::Cancelled, $remarks, ['action' => 'ivr_cancel']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createOrder(IvrCall $call, Customer $customer, ?CustomerAddress $address, array $data): Order
    {
        $items = $this->productItems($data);
        $totals = $this->totalsForItems($items);

        return Order::create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address?->id,
            'order_number' => 'IVR-'.now()->format('YmdHis').'-'.$customer->id,
            'source' => 'ivr',
            'source_reference' => $call->call_reference,
            'status' => OrderStatus::PaymentPending,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'tax_total' => $totals['tax_total'],
            'grand_total' => $totals['grand_total'],
            'currency' => 'INR',
            'ordered_at' => now(),
            'assigned_to' => $call->assigned_to,
            'assigned_at' => $call->assigned_at,
            'notes' => $this->appendNote(new Order, (string) ($data['remarks'] ?? 'Order created from IVR call.')),
            'raw_payload' => [
                'ivr_call_id' => $call->id,
                'lead_type' => $data['lead_type'] ?? null,
                'discount_percent' => $totals['discount_percent'],
                'item_discount_total' => $totals['item_discount_total'],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateOrder(Order $order, Customer $customer, ?CustomerAddress $address, array $data): Order
    {
        $items = ($data['lead_type'] ?? null) === 'product_buying' ? $this->productItems($data) : [];

        if ($items !== [] && $this->isShippedOrder($order)) {
            throw new InvalidArgumentException('This order has already been shipped and can no longer be edited from the IVR console.');
        }

        $totals = $items === []
            ? [
                'subtotal' => (float) $order->subtotal,
                'discount_total' => (float) $order->discount_total,
                'tax_total' => (float) $order->tax_total,
                'grand_total' => (float) $order->grand_total,
                'discount_percent' => data_get($order->raw_payload, 'discount_percent'),
            ]
            : $this->totalsForItems($items);

        $amountPaid = $order->collectedAmount();

        $refundDue = $amountPaid > 0 ? round(max(0, $amountPaid - (float) $totals['grand_total']), 2) : 0.0;
        $rawPayload = $this->ivrRawPayload($order, [
            'discount_percent' => $totals['discount_percent'],
        ]);
        $tags = (array) $order->tags;
        $note = 'Updated from IVR: '.(string) ($data['remarks'] ?? 'Customer requested order update.');

        if ($refundDue > 0) {
            $rawPayload['refund_due_amount'] = $refundDue;
            $rawPayload['refund_due_reason'] = 'Paid amount is higher than edited order total.';
            $rawPayload['refund_due_recorded_at'] = now()->toDateTimeString();
            $tags[] = 'refund_due';
            $note .= sprintf(
                ' Refund due: Rs. %s because paid amount is Rs. %s and revised order total is Rs. %s.',
                number_format($refundDue, 2),
                number_format($amountPaid, 2),
                number_format((float) $totals['grand_total'], 2),
            );
        } else {
            unset($rawPayload['refund_due_amount'], $rawPayload['refund_due_reason'], $rawPayload['refund_due_recorded_at']);
            $tags = array_values(array_filter($tags, fn (mixed $tag): bool => (string) $tag !== 'refund_due'));
        }

        $order->forceFill([
            'customer_id' => $customer->id,
            'shipping_address_id' => $this->addressLocked($order) ? $order->shipping_address_id : ($address?->id ?: $order->shipping_address_id),
            'subtotal' => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'tax_total' => $totals['tax_total'],
            'grand_total' => $totals['grand_total'],
            'tags' => array_values(array_unique(array_filter($tags))),
            'notes' => $this->appendNote($order, $note),
            'raw_payload' => $rawPayload,
        ])->save();

        return $order->refresh();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function replaceItems(Order $order, array $items): void
    {
        $this->totalsForItems($items);

        $order->items()->delete();

        foreach ($items as $item) {
            $discountTotal = round(max(0, (float) ($item['total_discount'] ?? 0)), 2);
            $taxTotal = round(max(0, (float) ($item['tax_total'] ?? 0)), 2);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $item['product']?->id,
                'product_variant_id' => $item['variant']?->id,
                'sku' => $item['sku'],
                'name' => $item['name'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'tax_total' => $taxTotal,
                'line_total' => round(max(0, (float) $item['line_total']), 2),
                'raw_payload' => [
                    'source' => 'ivr_console',
                    'discount_percent' => $item['discount'],
                    'total_discount' => $discountTotal,
                    'tax_percentage' => $item['gst_rate'] ?? null,
                    'tax_included' => $item['tax_included'] ?? false,
                    'hsn' => $item['hsn_code'] ?? null,
                ],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function shippingAddress(Customer $customer, array $data, ?Order $order = null): ?CustomerAddress
    {
        if ($order instanceof Order && $this->addressLocked($order)) {
            return $order->shippingAddress ?: $customer->addresses()->latest('id')->first();
        }

        if (! ($data['address1'] ?? null)) {
            return $customer->addresses()->latest('id')->first();
        }

        return $customer->addresses()->updateOrCreate(
            ['type' => 'shipping', 'address1' => $data['address1'], 'pincode' => $data['pincode'] ?? null],
            [
                'name' => ($data['customer_name'] ?? null) ?: $customer->name,
                'phone' => $this->normalizePhone($data['customer_phone'] ?? $customer->phone),
                'address2' => $data['address2'] ?? null,
                'city' => $data['city'] ?? null,
                'state' => $data['state'] ?? null,
                'country' => $data['country'] ?? 'India',
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{product: Product|null, variant: ProductVariant|null, sku: string|null, name: string, quantity: int, unit_price: float, discount: float, line_total: float}>
     */
    private function productItems(array $data): array
    {
        $rows = is_array($data['product_items'] ?? null) ? $data['product_items'] : [];
        $items = [];
        $defaultGstRate = $this->defaultGstRate();
        $defaultTaxIncluded = $this->defaultTaxIncluded();

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $variant = $this->selectedVariant($row);
            $product = $variant instanceof ProductVariant ? $variant->product : $this->selectedProduct($row);

            if (! $product && ! $variant && empty($row['product_name'])) {
                continue;
            }

            $quantity = max(1, (int) ($row['quantity'] ?? 1));
            $unitPrice = max(0, (float) ($row['unit_price'] ?? ($variant instanceof ProductVariant ? $variant->price : null) ?? 0));
            $discount = min(100, max(0, (float) ($row['discount'] ?? 0)));
            $gstRate = $defaultGstRate;
            $taxIncluded = $defaultTaxIncluded;

            if ($variant instanceof ProductVariant) {
                $gstRate = $variant->gst_rate !== null
                    ? (float) $variant->gst_rate
                    : ($product?->gst_rate !== null ? (float) $product->gst_rate : $defaultGstRate);
                $taxIncluded = $variant->tax_included !== null
                    ? (bool) $variant->tax_included
                    : ($product?->tax_included !== null ? (bool) $product->tax_included : $defaultTaxIncluded);
            } elseif ($product instanceof Product) {
                $gstRate = $product->gst_rate !== null ? (float) $product->gst_rate : $defaultGstRate;
                $taxIncluded = $product->tax_included !== null ? (bool) $product->tax_included : $defaultTaxIncluded;
            }

            $items[] = [
                'product' => $product,
                'variant' => $variant,
                'sku' => ($row['sku'] ?? null) ?: $variant?->sku ?: $product?->sku,
                'name' => ($row['product_name'] ?? null) ?: $product?->name ?: 'Manual IVR Order',
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'line_total' => $quantity * $unitPrice,
                'gst_rate' => $gstRate,
                'tax_included' => $taxIncluded,
                'hsn_code' => ($variant instanceof ProductVariant ? $variant->hsn_code : null) ?: ($product instanceof Product ? $product->hsn_code : null),
            ];
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{subtotal: float, item_discount_total: float, discount_total: float, tax_total: float, grand_total: float, discount_percent: float}
     */
    private function totalsForItems(array &$items): array
    {
        $subtotal = round(array_reduce($items, fn (float $total, array $item): float => $total + (float) $item['line_total'], 0.0), 2);
        $itemDiscountTotal = array_reduce($items, fn (float $total, array $item): float => $total + $this->itemDiscount($item), 0.0);
        $commercial = $this->orderCommercialRulesService->totalsForSubtotal(max(0, $subtotal - $itemDiscountTotal));
        $commercialRemaining = (float) $commercial['discount_total'];
        $taxTotal = 0.0;
        $taxPayableTotal = 0.0;

        foreach ($items as $index => &$item) {
            $baseAfterItemDiscount = max(0, (float) $item['line_total'] - $this->itemDiscount($item));
            $commercialDiscount = $index === array_key_last($items)
                ? round($commercialRemaining, 2)
                : round(((float) $commercial['subtotal'] > 0 ? $baseAfterItemDiscount / (float) $commercial['subtotal'] : 0) * (float) $commercial['discount_total'], 2);
            $commercialRemaining -= $commercialDiscount;
            $item['total_discount'] = round($this->itemDiscount($item) + $commercialDiscount, 2);
            $item['tax_total'] = $this->itemTax($item, $item['total_discount']);
            $taxTotal += (float) $item['tax_total'];
            $taxPayableTotal += (bool) ($item['tax_included'] ?? false) ? 0.0 : (float) $item['tax_total'];
        }
        unset($item);

        $taxTotal = round($taxTotal, 2);

        return [
            'subtotal' => $subtotal,
            'item_discount_total' => round($itemDiscountTotal, 2),
            'discount_total' => round(max(0, $itemDiscountTotal + (float) $commercial['discount_total']), 2),
            'tax_total' => $taxTotal,
            'grand_total' => round(max(0, $subtotal - $itemDiscountTotal - (float) $commercial['discount_total'] + $taxPayableTotal), 2),
            'discount_percent' => $commercial['discount_percent'],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemDiscount(array $item): float
    {
        return round(max(0, ((int) $item['quantity'] * (float) $item['unit_price']) * ((float) $item['discount'] / 100)), 2);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemTax(array $item, float $discount): float
    {
        $rate = max(0, (float) ($item['gst_rate'] ?? 0));
        $discountedTotal = max(0, (float) $item['line_total'] - $discount);

        if ($rate <= 0) {
            return 0.0;
        }

        if ((bool) ($item['tax_included'] ?? false)) {
            return round($discountedTotal - ($discountedTotal / (1 + ($rate / 100))), 2);
        }

        return round($discountedTotal * $rate / 100, 2);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function selectedProduct(array $data): ?Product
    {
        return ($data['product_id'] ?? null) ? Product::query()->whereKey($data['product_id'])->first() : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function selectedVariant(array $data): ?ProductVariant
    {
        return ($data['product_variant_id'] ?? null) ? ProductVariant::query()->with('product')->whereKey($data['product_variant_id'])->first() : null;
    }

    private function appendNote(Order $order, string $note): string
    {
        return trim(implode("\n", array_filter([
            $order->notes,
            now()->format('d M Y H:i').' - '.$note,
        ])));
    }

    private function normalizePhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        if ($digits === '') {
            return null;
        }

        return strlen($digits) === 10 ? '+91'.$digits : '+'.$digits;
    }

    private function defaultGstRate(): float
    {
        return (float) app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');
    }

    private function defaultTaxIncluded(): bool
    {
        return app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included';
    }

    private function addressLocked(Order $order): bool
    {
        $paymentStatus = $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : (string) $order->payment_status;

        return in_array($paymentStatus, [PaymentStatus::Paid->value, PaymentStatus::Authorized->value], true);
    }

    private function isShippedOrder(Order $order): bool
    {
        $shipment = $order->shipment;
        $status = $shipment?->current_status;

        return $shipment instanceof Shipment
            && $status instanceof ShipmentStatus
            && $status->isShipped();
    }

    private function hasShiprocketOrder(Order $order): bool
    {
        $shipment = $order->shipment ?: $order->loadMissing('shipment')->shipment;

        return $shipment instanceof Shipment && filled($shipment->shiprocket_order_id);
    }
}
