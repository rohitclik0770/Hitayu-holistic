<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class ShiprocketOrderPayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function buildForUpdate(Order $order, string $shiprocketOrderId): array
    {
        return array_merge($this->build($order), ['order_id' => $shiprocketOrderId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Order $order): array
    {
        $address = $order->shippingAddress;
        $customer = $order->customer;
        $name = $this->nameParts($address?->name ?: $customer?->name ?: 'Customer');
        ['items' => $orderItems, 'sub_total' => $shiprocketSubTotal] = $this->orderItemsPayload($order);
        $subTotal = $this->shiprocketSubTotal($order, $shiprocketSubTotal);

        return [
            'order_id' => $this->shiprocketReference($order),
            'order_date' => ($order->ordered_at ?: now())->format('Y-m-d H:i'),
            'pickup_location' => (string) config('services.shiprocket.pickup_location'),
            'comment' => $this->orderComment($order),
            'billing_customer_name' => $name['first'],
            'billing_last_name' => $name['last'],
            'billing_address' => $this->requiredString($address?->address1, 'Address pending'),
            'billing_address_2' => $this->stringValue($address?->address2),
            'billing_city' => $this->requiredString($address?->city, 'City pending'),
            'billing_pincode' => $this->requiredString($address?->pincode, '000000'),
            'billing_state' => $this->requiredString($address?->state, 'State pending'),
            'billing_country' => $this->requiredString($address?->country, 'India'),
            'billing_email' => $this->stringValue($customer?->email),
            'billing_phone' => $this->requiredString($address?->phone ?: $customer?->phone, '9999999999'),
            'shipping_is_billing' => 1,
            'order_items' => $orderItems,
            'payment_method' => $this->paymentMethod($order),
            'shipping_charges' => (float) $order->shipping_total,
            'giftwrap_charges' => 0,
            'transaction_charges' => 0,
            'total_discount' => 0.0,
            'sub_total' => $subTotal,
            'length' => (float) config('services.shiprocket.default_length', 10),
            'breadth' => (float) config('services.shiprocket.default_breadth', 10),
            'height' => (float) config('services.shiprocket.default_height', 10),
            'weight' => $this->orderWeight($order),
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>, sub_total: float}
     */
    private function orderItemsPayload(Order $order): array
    {
        $order->loadMissing(['items.product', 'items.productVariant']);
        $rawLineDiscounts = $order->items->map(fn (OrderItem $item): float => $this->rawLineDiscount($item));
        $remainingOrderDiscount = max(0, (float) $order->discount_total - $rawLineDiscounts->sum());
        $discountAllocated = 0.0;
        $itemCount = $order->items->count();
        $usedSkus = [];
        $subTotal = 0.0;

        $items = $order->items->values()->map(function (OrderItem $item, int $index) use ($order, $rawLineDiscounts, $remainingOrderDiscount, &$discountAllocated, $itemCount, &$usedSkus, &$subTotal): array {
            $variant = $item->productVariant instanceof ProductVariant ? $item->productVariant : null;
            $product = $item->product instanceof Product ? $item->product : null;
            $gstRate = $this->nullableFloat($variant?->gst_rate)
                ?? $this->nullableFloat($product?->gst_rate)
                ?? $this->nullableFloat(data_get($item->raw_payload, 'tax_percentage'))
                ?? 0.0;
            $configuredTaxIncluded = null;
            if ($variant instanceof ProductVariant && $variant->tax_included !== null) {
                $configuredTaxIncluded = $variant->tax_included;
            } elseif ($product instanceof Product) {
                $configuredTaxIncluded = $product->tax_included;
            }
            $taxIncluded = $this->taxIncluded($item, $configuredTaxIncluded);
            $quantity = max(1, (int) $item->quantity);
            $grossUnitPrice = round(max(0, (float) $item->unit_price), 2);
            $sellingPrice = $this->gstInclusiveAmount($grossUnitPrice, $gstRate, $taxIncluded);
            $lineBaseTotal = round($sellingPrice * $quantity, 2);
            $rawDiscount = (float) $rawLineDiscounts->get($index, 0.0)
                + $this->allocatedLineDiscount($order, $item, $index, $itemCount, $remainingOrderDiscount, $discountAllocated);
            $lineDiscount = round(min($this->gstInclusiveAmount($rawDiscount, $gstRate, $taxIncluded), $lineBaseTotal), 2);
            $subTotal += $lineBaseTotal - $lineDiscount;

            return [
                'name' => $item->name,
                'sku' => $this->uniqueOrderItemSku($item->sku ?: 'SKU-'.$item->id, $item->id, $usedSkus),
                'units' => $quantity,
                'selling_price' => $sellingPrice,
                'discount' => $lineDiscount,
                'tax' => round(max(0, (float) $gstRate), 2),
                'hsn' => $this->stringValue(data_get($item->raw_payload, 'hsn'))
                    ?: $this->stringValue($variant?->hsn_code)
                    ?: $this->stringValue($product?->hsn_code),
            ];
        })->values()->all();

        if ($items !== []) {
            return ['items' => $items, 'sub_total' => round($subTotal, 2)];
        }

        $taxableBase = max(0, (float) $order->subtotal - (float) $order->discount_total);
        $fallbackTaxRate = $taxableBase > 0 ? round(((float) $order->tax_total / $taxableBase) * 100, 2) : 0.0;

        return [
            'items' => [[
                'name' => 'Order '.$this->shiprocketReference($order),
                'sku' => 'ORDER-'.$order->id,
                'units' => 1,
                'selling_price' => (float) $order->grand_total,
                'discount' => 0,
                'tax' => $fallbackTaxRate,
                'hsn' => '',
            ]],
            'sub_total' => (float) $order->grand_total,
        ];
    }

    private function gstInclusiveAmount(float $amount, float $gstRate, bool $alreadyIncluded): float
    {
        return round($alreadyIncluded || $gstRate <= 0 ? $amount : $amount * (1 + ($gstRate / 100)), 2);
    }

    private function taxIncluded(OrderItem $item, ?bool $configured): bool
    {
        if ($configured !== null) {
            return $configured;
        }

        $value = data_get($item->raw_payload, 'tax_included');

        return $value === null ? false : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function allocatedLineDiscount(Order $order, OrderItem $item, int $index, int $itemCount, float $discountTotal, float &$discountAllocated): float
    {
        if ($discountTotal <= 0 || (float) $order->subtotal <= 0 || $itemCount <= 0) {
            return 0.0;
        }

        if ($index === $itemCount - 1) {
            return round(max(0, $discountTotal - $discountAllocated), 2);
        }

        $discount = round($discountTotal * ((float) $item->line_total / (float) $order->subtotal), 2);
        $discountAllocated += $discount;

        return $discount;
    }

    private function rawLineDiscount(OrderItem $item): float
    {
        $discount = $this->nullableFloat(data_get($item->raw_payload, 'total_discount'));

        return $discount !== null
            ? max(0, $discount)
            : collect(data_get($item->raw_payload, 'discount_allocations', []))->sum(fn (mixed $allocation): float => $this->nullableFloat(data_get($allocation, 'amount')) ?? 0.0);
    }

    private function uniqueOrderItemSku(string $sku, int $itemId, array &$usedSkus): string
    {
        $sku = trim($sku) !== '' ? trim($sku) : 'SKU-'.$itemId;

        if (! isset($usedSkus[$sku])) {
            $usedSkus[$sku] = true;

            return $sku;
        }

        $unique = str($sku.'-'.$itemId)->limit(50, '')->toString();
        $counter = 2;

        while (isset($usedSkus[$unique])) {
            $unique = str($sku.'-'.$itemId.'-'.$counter)->limit(50, '')->toString();
            $counter++;
        }

        $usedSkus[$unique] = true;

        return $unique;
    }

    private function paymentMethod(Order $order): string
    {
        $status = $order->payment_status instanceof PaymentStatus
            ? $order->payment_status
            : PaymentStatus::tryFrom((string) $order->payment_status);

        return $status === PaymentStatus::Paid ? 'Prepaid' : 'COD';
    }

    private function orderComment(Order $order): string
    {
        $notes = trim((string) $order->notes);
        $advancePaid = $this->partialPaidAmount($order);

        if ($advancePaid <= 0) {
            return $notes;
        }

        $balanceDue = $this->balanceAmount($order, $advancePaid) ?? round(max(0, (float) $order->grand_total - $advancePaid), 2);
        $advanceNote = "Advance paid: Rs.{$advancePaid}. Balance to collect (COD): Rs.{$balanceDue}.";

        return $notes !== '' ? $notes.' | '.$advanceNote : $advanceNote;
    }

    private function shiprocketSubTotal(Order $order, float $orderItemsSubTotal): float
    {
        $defaultSubTotal = round($orderItemsSubTotal > 0 ? $orderItemsSubTotal : (float) ($order->grand_total ?: $order->subtotal), 2);
        $advancePaid = $this->partialPaidAmount($order);
        $balanceAmount = $this->balanceAmount($order, $advancePaid);

        if ($advancePaid <= 0 || $balanceAmount === null) {
            return $defaultSubTotal;
        }

        $grandTotal = round(max(0, (float) $order->grand_total), 2);

        return $balanceAmount > 0 && ($grandTotal <= 0 || $balanceAmount < $grandTotal)
            ? $balanceAmount
            : $defaultSubTotal;
    }

    private function partialPaidAmount(Order $order): float
    {
        return round(max(0, (float) data_get($order->raw_payload, 'partial_paid_amount', 0.0)), 2);
    }

    private function balanceAmount(Order $order, float $advancePaid): ?float
    {
        $rawBalance = $this->nullableFloat(data_get($order->raw_payload, 'balance_amount'));

        if ($rawBalance !== null) {
            return round(max(0, $rawBalance), 2);
        }

        if ($advancePaid <= 0) {
            return null;
        }

        return round(max(0, (float) $order->grand_total - $advancePaid), 2);
    }

    private function orderWeight(Order $order): float
    {
        $grams = $order->items->sum(fn (OrderItem $item): float => ((float) data_get($item->raw_payload, 'grams', 0)) * max(1, (int) $item->quantity));

        return $grams > 0 ? max(0.1, round($grams / 1000, 3)) : (float) config('services.shiprocket.default_weight', 0.5);
    }

    private function nameParts(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return ['first' => $parts[0] ?? 'Customer', 'last' => $parts[1] ?? ''];
    }

    private function shiprocketReference(Order $order): string
    {
        if ((string) $order->source === SrCheckoutAbandonedCheckoutService::SOURCE) {
            return $this->abandonedShiprocketReference($order);
        }

        return ltrim((string) $order->order_number, "# \t\n\r\0\x0B") ?: (string) $order->id;
    }

    private function abandonedShiprocketReference(Order $order): string
    {
        $existing = $this->stringValue(data_get($order->raw_payload, 'shiprocket_order_reference'));

        if ($existing !== '') {
            return $existing;
        }

        return DB::transaction(function () use ($order): string {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder instanceof Order) {
                return $this->formatAbandonedShiprocketReference(max(1, (int) $order->id));
            }

            $rawPayload = is_array($lockedOrder->raw_payload) ? $lockedOrder->raw_payload : [];
            $existing = $this->stringValue(data_get($rawPayload, 'shiprocket_order_reference'));

            if ($existing !== '') {
                $order->raw_payload = $rawPayload;

                return $existing;
            }

            $sequence = $this->nextAbandonedShiprocketSequence();
            $reference = $this->formatAbandonedShiprocketReference($sequence);

            $lockedOrder->forceFill([
                'raw_payload' => array_merge($rawPayload, [
                    'shiprocket_order_sequence' => $sequence,
                    'shiprocket_order_reference' => $reference,
                ]),
            ])->save();

            $order->raw_payload = $lockedOrder->raw_payload;

            return $reference;
        });
    }

    private function nextAbandonedShiprocketSequence(): int
    {
        $start = max(1, (int) config('services.shiprocket.abandoned_order_sequence_start', 1));
        $maxSequence = Order::query()
            ->where('source', SrCheckoutAbandonedCheckoutService::SOURCE)
            ->get(['raw_payload'])
            ->max(fn (Order $order): int => (int) data_get($order->raw_payload, 'shiprocket_order_sequence', 0));

        $sequence = max($start, ((int) $maxSequence) + 1);

        while ($this->abandonedShiprocketReferenceExists($this->formatAbandonedShiprocketReference($sequence))) {
            $sequence++;
        }

        return $sequence;
    }

    private function abandonedShiprocketReferenceExists(string $reference): bool
    {
        return Order::query()
            ->where('source', SrCheckoutAbandonedCheckoutService::SOURCE)
            ->where('raw_payload->shiprocket_order_reference', $reference)
            ->exists();
    }

    private function formatAbandonedShiprocketReference(int $sequence): string
    {
        $prefix = $this->stringValue(config('services.shiprocket.abandoned_order_prefix', 'AK')) ?: 'AK';
        $padding = max(0, (int) config('services.shiprocket.abandoned_order_sequence_padding', 6));

        return $prefix.str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT);
    }

    private function requiredString(mixed $value, string $fallback): string
    {
        $value = $this->stringValue($value);

        return $value !== '' ? $value : $fallback;
    }

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
