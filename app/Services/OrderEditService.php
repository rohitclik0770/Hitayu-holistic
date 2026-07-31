<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderEditService
{
    public function __construct(
        private readonly OrderCommercialRulesService $orderCommercialRulesService,
        private readonly ShiprocketService $shiprocketService,
        private readonly PaymentLinkDeliveryService $paymentLinkDeliveryService,
        private readonly OrderWorkflowService $orderWorkflowService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Order $order, array $data): Order
    {
        if ($this->isShippedOrder($order->loadMissing('shipment'))) {
            throw new InvalidArgumentException('This order has already shipped and cannot be edited.');
        }

        return DB::transaction(function () use ($order, $data): Order {
            $order = Order::query()
                ->with(['customer', 'shippingAddress', 'shipment'])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $paidBaseline = $this->paidBaselineAmount($order);
            $customer = $this->updateCustomer($order, $data);
            $address = $this->updateAddress($order, $customer, $data);
            $items = $this->normalizeItems((array) ($data['items'] ?? []));
            $totals = $this->totalsForItems($items);
            $amountPaid = $paidBaseline;
            $refundDue = $amountPaid > 0 ? round(max(0, $amountPaid - (float) $totals['grand_total']), 2) : 0.0;
            $rawPayload = array_merge((array) $order->raw_payload, [
                'discount_percent' => $totals['discount_percent'],
                'item_discount_total' => $totals['item_discount_total'],
                'edited_from_crm_at' => now()->toDateTimeString(),
            ]);
            $tags = (array) $order->tags;
            $note = 'Edited from CRM: '.trim((string) ($data['remarks'] ?? 'Order details updated.'));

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
                'shipping_address_id' => $address?->id,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'tags' => array_values(array_unique(array_filter($tags))),
                'notes' => $this->appendNote($order, $note),
                'raw_payload' => $rawPayload,
                'updated_by' => auth()->id(),
            ])->save();

            $this->replaceItems($order, $items);
            app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'CRM Order Edit', 'Order edited from CRM.', [
                'order_id' => $order->id,
                'user_id' => auth()->id(),
            ]);

            $this->applyPaymentAction($order->refresh(['customer', 'items', 'paymentLinks', 'shipment']), $data, $paidBaseline);

            if ($this->hasShiprocketOrder($order)) {
                $this->shiprocketService->syncShipmentUpdate($order->fresh(['items', 'customer', 'shippingAddress', 'shipment']));
            }

            return $order->fresh(['items.product', 'items.productVariant', 'customer', 'shippingAddress', 'shipment', 'paymentLinks']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyPaymentAction(Order $order, array $data, float $paidBaseline): void
    {
        $action = (string) ($data['payment_action'] ?? 'save_only');

        if ($action === 'save_only') {
            return;
        }

        $remarks = trim((string) ($data['remarks'] ?? 'Order edited from CRM.'));

        if ($action === 'pay_later') {
            $order->forceFill([
                'payment_status' => PaymentStatus::Pending,
                'status' => OrderStatus::PaymentPending,
                'notes' => $this->appendNote($order, 'COD confirmed from order edit: '.$remarks),
                'raw_payload' => array_merge((array) $order->raw_payload, [
                    'payment_option' => 'cod',
                    'payment_mode' => 'cod',
                ]),
            ])->save();

            if (! $this->hasShiprocketHandoff($order->shipment)) {
                $shipment = $this->shiprocketService->createShipmentHandoff($order->refresh());
                $this->orderWorkflowService->transition($order->refresh(), OrderStatus::ShipmentCreated, 'COD confirmed from order edit. Shiprocket handoff created.', [
                    'action' => 'crm_edit_cod_shiprocket_handoff',
                    'shipment_id' => $shipment->id,
                    'shiprocket_order_id' => $shipment->shiprocket_order_id,
                    'shiprocket_shipment_id' => $shipment->shipment_id,
                ]);
            }

            return;
        }

        $pendingBeforeLink = round(max(0, (float) $order->grand_total - $paidBaseline), 2);

        if ($pendingBeforeLink <= 0.01) {
            throw new InvalidArgumentException('This order does not have any unpaid amount after the edit.');
        }

        $amount = $action === 'partial_payment'
            ? round((float) ($data['payment_amount'] ?? 0), 2)
            : $pendingBeforeLink;

        if ($action === 'partial_payment') {
            $validationMessage = $this->validatePartialAmount($order, $amount, $pendingBeforeLink);

            if ($validationMessage !== null) {
                throw new InvalidArgumentException($validationMessage);
            }
        }

        $paymentLink = $this->paymentLinkDeliveryService->create($order->refresh(), $amount);
        $linkAmount = (float) $paymentLink->amount;
        $rawPayload = array_merge((array) $order->raw_payload, [
            'payment_option' => $action,
            'payment_link_id' => $paymentLink->id,
            'payment_link_amount' => $linkAmount,
            'payment_link_status' => $paymentLink->status,
        ]);

        if ($action === 'partial_payment') {
            $rawPayload['partial_payment_requested_amount'] = $linkAmount;
            $rawPayload['balance_amount'] = max(0, round($pendingBeforeLink - $linkAmount, 2));
        } else {
            unset($rawPayload['partial_payment_requested_amount']);
            $rawPayload['balance_amount'] = 0;
        }

        $order->forceFill([
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::PaymentPending,
            'notes' => $this->appendNote($order, 'Payment link generated from order edit: '.$remarks),
            'raw_payload' => $rawPayload,
        ])->save();

        if ((bool) ($data['send_payment_link'] ?? true)) {
            $this->paymentLinkDeliveryService->send(
                $paymentLink->order ?: $order->fresh(['customer', 'items.productVariant']),
                $paymentLink,
                $action === 'partial_payment' ? 'partial_payment' : 'full_payment',
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateCustomer(Order $order, array $data): Customer
    {
        $customer = $order->customer ?: new Customer;

        $customer->fill([
            'name' => trim((string) $data['customer_name']),
            'email' => ($data['customer_email'] ?? null) ?: null,
            'phone' => $this->normalizePhone($data['customer_phone'] ?? null),
            'alternate_phone' => $this->normalizePhone($data['customer_alternate_phone'] ?? null),
        ])->save();

        return $customer->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateAddress(Order $order, Customer $customer, array $data): ?CustomerAddress
    {
        if (trim((string) ($data['address1'] ?? '')) === '') {
            return $order->shippingAddress;
        }

        $address = $order->shippingAddress ?: new CustomerAddress(['customer_id' => $customer->id, 'type' => 'shipping']);
        $address->fill([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => $customer->name,
            'phone' => $customer->phone,
            'address1' => trim((string) $data['address1']),
            'address2' => ($data['address2'] ?? null) ?: null,
            'city' => ($data['city'] ?? null) ?: null,
            'state' => ($data['state'] ?? null) ?: null,
            'country' => ($data['country'] ?? null) ?: 'India',
            'pincode' => ($data['pincode'] ?? null) ?: null,
        ])->save();

        return $address->refresh();
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private function normalizeItems(array $rows): array
    {
        $items = [];
        $defaultGstRate = $this->defaultGstRate();
        $defaultTaxIncluded = $this->defaultTaxIncluded();

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $variant = ! empty($row['product_variant_id'])
                ? ProductVariant::query()->with('product')->find((int) $row['product_variant_id'])
                : null;
            $product = $variant?->product ?: (! empty($row['product_id']) ? Product::query()->find((int) $row['product_id']) : null);
            $quantity = max(1, (int) ($row['quantity'] ?? 1));
            $unitPrice = round(max(0, (float) ($row['unit_price'] ?? $variant?->price ?? 0)), 2);
            $discount = min(100, max(0, (float) ($row['discount'] ?? 0)));
            $gstRate = $variant?->gst_rate ?? $product?->gst_rate ?? $defaultGstRate;
            $taxIncluded = $variant?->tax_included ?? $product?->tax_included ?? $defaultTaxIncluded;

            $items[] = [
                'product' => $product,
                'variant' => $variant,
                'sku' => ($row['sku'] ?? null) ?: $variant?->sku ?: $product?->sku,
                'name' => trim((string) ($row['name'] ?? $variant?->name ?? $product?->name ?? 'Manual Order Item')),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'line_total' => round($quantity * $unitPrice, 2),
                'gst_rate' => (float) $gstRate,
                'tax_included' => (bool) $taxIncluded,
                'hsn_code' => $variant?->hsn_code ?: $product?->hsn_code,
            ];
        }

        if ($items === []) {
            throw new InvalidArgumentException('Add at least one order item.');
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
            'discount_percent' => (float) $commercial['discount_percent'],
        ];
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
                'tax_total' => round((float) $item['tax_total'], 2),
                'line_total' => round((float) $item['line_total'], 2),
                'raw_payload' => [
                    'source' => 'crm_order_edit',
                    'discount_percent' => $item['discount'],
                    'total_discount' => round((float) ($item['total_discount'] ?? 0), 2),
                    'tax_percentage' => $item['gst_rate'],
                    'tax_included' => $item['tax_included'],
                    'hsn' => $item['hsn_code'],
                ],
            ]);
        }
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

    private function normalizePhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        if ($digits === '') {
            return null;
        }

        return strlen($digits) === 10 ? '+91'.$digits : '+'.$digits;
    }

    private function appendNote(Order $order, string $note): string
    {
        return trim(implode("\n", array_filter([
            $order->notes,
            now()->format('d M Y H:i').' - '.$note,
        ])));
    }

    private function defaultGstRate(): float
    {
        return (float) app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');
    }

    private function defaultTaxIncluded(): bool
    {
        return app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included';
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

    private function hasShiprocketHandoff(?Shipment $shipment): bool
    {
        return $shipment instanceof Shipment
            && (filled($shipment->shiprocket_order_id) || filled($shipment->shipment_id) || filled($shipment->awb_code));
    }

    private function paidBaselineAmount(Order $order): float
    {
        return $order->paidBaselineAmount();
    }

    private function validatePartialAmount(Order $order, float $amount, float $pending): ?string
    {
        $total = (float) $order->grand_total;

        if ($total >= OrderCommercialRulesService::PARTIAL_PAYMENT_FULL_PAYMENT_THRESHOLD) {
            return 'Partial payment is not available for orders of INR 5,000.00 or above. Use Pay Now for full payment.';
        }

        if ($pending <= 0.01) {
            return 'This order does not have any unpaid amount after the edit.';
        }

        if ($amount >= $pending) {
            return sprintf(
                'Partial payment amount must be less than the unpaid balance (INR %s).',
                number_format($pending, 2),
            );
        }

        $minimum = $this->orderCommercialRulesService->minimumPartialAmount($order);

        if ($minimum > 0 && $amount + 0.01 < $minimum) {
            return sprintf(
                'Partial payment amount must be at least %.2f%% of the order total (INR %s).',
                $this->orderCommercialRulesService->minimumPartialPercent($total),
                number_format($minimum, 2),
            );
        }

        return null;
    }

}
