<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentLink;
use App\Models\Product;
use App\Models\ProductVariant;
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
        $order = ($data['order_mode'] ?? 'existing') === 'new' ? null : $call->order;

        if (! $order instanceof Order && ! $createWhenMissing) {
            return null;
        }

        $address = $this->shippingAddress($customer, $data, $order);
        $order = $order instanceof Order ? $this->updateOrder($order, $customer, $address, $data) : $this->createOrder($call, $customer, $address, $data);

        if (($data['lead_type'] ?? null) === 'product_buying') {
            $this->replaceItems($order, $this->productItems($data));
        }

        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'IVR Order', null, [
            'ivr_call_id' => $call->id,
        ]);

        return $order->fresh(['items', 'customer', 'shippingAddress']);
    }

    public function markCod(Order $order, string $remarks): Order
    {
        $order->forceFill([
            'payment_status' => PaymentStatus::Pending,
            'notes' => $this->appendNote($order, 'COD confirmed from IVR: '.$remarks),
            'raw_payload' => array_merge((array) $order->raw_payload, ['payment_option' => 'cod']),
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
        $total = (float) $order->grand_total;
        $paymentOption = $action === 'partial_payment' ? 'partial_payment' : 'pay_now';
        $linkAmount = (float) $paymentLink->amount;

        if ((int) $paymentLink->order_id !== (int) $order->id || $paymentLink->status === 'failed') {
            throw new InvalidArgumentException('Payment link intent requires a generated payment link for this order.');
        }

        $rawPayload = array_merge((array) $order->raw_payload, [
            'payment_option' => $paymentOption,
            'payment_link_id' => $paymentLink->id,
            'payment_link_amount' => $linkAmount,
            'payment_link_status' => $paymentLink->status,
        ]);

        if ($action === 'partial_payment') {
            $rawPayload['partial_payment_requested_amount'] = $linkAmount;
            $rawPayload['balance_amount'] = max(0, $total - $linkAmount);
        }

        $order->forceFill([
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::PaymentPending,
            'notes' => $this->appendNote($order, 'Payment link generated from IVR: '.$remarks),
            'raw_payload' => $rawPayload,
        ])->save();

        return $order->refresh();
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
        $subtotal = $this->itemsTotal($items);
        $itemDiscountTotal = array_reduce($items, fn (float $total, array $item): float => $total + round(max(0, ($item['quantity'] * $item['unit_price']) * ((float) $item['discount'] / 100)), 2), 0.0);
        $netSubtotal = max(0, $subtotal - $itemDiscountTotal);
        $totals = $this->orderCommercialRulesService->totalsForSubtotal($netSubtotal);

        return Order::create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address?->id,
            'order_number' => 'IVR-'.now()->format('YmdHis').'-'.$customer->id,
            'source' => 'ivr',
            'source_reference' => $call->call_reference,
            'status' => OrderStatus::PaymentPending,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => $subtotal,
            'discount_total' => round(max(0, $itemDiscountTotal + $totals['discount_total']), 2),
            'grand_total' => round(max(0, $subtotal - $itemDiscountTotal - $totals['discount_total']), 2),
            'currency' => 'INR',
            'ordered_at' => now(),
            'assigned_to' => $call->assigned_to,
            'assigned_at' => $call->assigned_at,
            'notes' => $this->appendNote(new Order, (string) ($data['remarks'] ?? 'Order created from IVR call.')),
            'raw_payload' => [
                'ivr_call_id' => $call->id,
                'lead_type' => $data['lead_type'] ?? null,
                'discount_percent' => $totals['discount_percent'],
                'item_discount_total' => round($itemDiscountTotal, 2),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateOrder(Order $order, Customer $customer, ?CustomerAddress $address, array $data): Order
    {
        $items = ($data['lead_type'] ?? null) === 'product_buying' ? $this->productItems($data) : [];
        $subtotal = $items === [] ? (float) $order->subtotal : $this->itemsTotal($items);
        $totals = $items === []
            ? [
                'subtotal' => (float) $order->subtotal,
                'discount_total' => (float) $order->discount_total,
                'grand_total' => (float) $order->grand_total,
                'discount_percent' => data_get($order->raw_payload, 'discount_percent'),
            ]
            : (function () use ($items) {
                $subtotal = $this->itemsTotal($items);
                $itemDiscountTotal = array_reduce($items, fn (float $total, array $item): float =>
                    $total + round(max(0, ($item['quantity'] * $item['unit_price']) * ((float) $item['discount'] / 100)), 2),
                    0.0
                );
                $netSubtotal = max(0, $subtotal - $itemDiscountTotal);
                $commercial = $this->orderCommercialRulesService->totalsForSubtotal($netSubtotal);

                return [
                    'subtotal' => $subtotal,
                    'discount_total' => round(max(0, $itemDiscountTotal + $commercial['discount_total']), 2),
                    'grand_total' => round(max(0, $subtotal - $itemDiscountTotal - $commercial['discount_total']), 2),
                    'discount_percent' => $commercial['discount_percent'],
                ];
            })();

        $order->forceFill([
            'customer_id' => $customer->id,
            'shipping_address_id' => $this->addressLocked($order) ? $order->shipping_address_id : ($address?->id ?: $order->shipping_address_id),
            'subtotal' => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'grand_total' => $totals['grand_total'],
            'notes' => $this->appendNote($order, 'Updated from IVR: '.(string) ($data['remarks'] ?? 'Customer requested order update.')),
            'raw_payload' => array_merge((array) $order->raw_payload, [
                'discount_percent' => $totals['discount_percent'],
            ]),
        ])->save();

        return $order->refresh();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function replaceItems(Order $order, array $items): void
    {
        $order->items()->delete();

        foreach ($items as $item) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $item['product']?->id,
                'product_variant_id' => $item['variant']?->id,
                'sku' => $item['sku'],
                'name' => $item['name'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'line_total' => $item['line_total'],
                'raw_payload' => [
                    'source' => 'ivr_console',
                    'discount_percent' => $item['discount'],
                    'total_discount' => round(max(0, ($item['quantity'] * $item['unit_price']) * ((float) $item['discount'] / 100)), 2),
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
            $items[] = [
                'product' => $product,
                'variant' => $variant,
                'sku' => ($row['sku'] ?? null) ?: $variant?->sku ?: $product?->sku,
                'name' => ($row['product_name'] ?? null) ?: $product?->name ?: 'Manual IVR Order',
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'line_total' => $quantity * $unitPrice,
            ];
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function itemsTotal(array $items): float
    {
        return array_reduce($items, fn (float $total, array $item): float => $total + (float) $item['line_total'], 0.0);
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

    private function addressLocked(Order $order): bool
    {
        $paymentStatus = $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : (string) $order->payment_status;

        return in_array($paymentStatus, [PaymentStatus::Paid->value, PaymentStatus::Authorized->value], true);
    }
}
