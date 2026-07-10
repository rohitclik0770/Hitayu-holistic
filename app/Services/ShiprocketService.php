<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use Illuminate\Support\Carbon;
use Throwable;

class ShiprocketService
{
    public function __construct(
        private readonly ShiprocketApiClient $client,
        private readonly ShiprocketTrackingService $trackingService,
    ) {}

    public function createShipmentHandoff(Order $order): Shipment
    {
        $existingShipment = Shipment::query()
            ->where('order_id', $order->id)
            ->first();

        if ($existingShipment && ($existingShipment->shiprocket_order_id || $existingShipment->shipment_id || $existingShipment->awb_code)) {
            return $existingShipment->refresh();
        }

        if (! $this->shouldCreateShiprocketOrder()) {
            return $this->createShipmentPlaceholder($order);
        }

        $shipment = $this->createShipmentPlaceholder($order);

        try {
            $orderForPayload = $order->fresh(['customer', 'shippingAddress', 'items'])
                ?: $order->loadMissing(['customer', 'shippingAddress', 'items']);
            $response = $this->client->createCustomOrder($this->orderPayload($orderForPayload));
        } catch (Throwable $exception) {
            $shipment->forceFill([
                'last_synced_at' => now(),
                'sync_error' => str($exception->getMessage())->limit(1000),
            ])->save();

            return $shipment->refresh();
        }

        return $this->applyCreateOrderResponse($shipment, $response);
    }

    public function cancelOrderShipment(Order $order, ?string $reason = null): ?Shipment
    {
        $shipment = $order->shipment ?: Shipment::query()->where('order_id', $order->id)->first();

        if (! $shipment instanceof Shipment) {
            return null;
        }

        $shiprocketOrderId = $this->stringValue($shipment->shiprocket_order_id);

        if ($shiprocketOrderId === '') {
            return $this->markShipmentCancelled($shipment, [
                'message' => 'CRM order cancelled before Shiprocket order creation.',
                'reason' => $reason,
            ]);
        }

        if (! $this->client->configured()) {
            $shipment->forceFill([
                'last_synced_at' => now(),
                'sync_error' => 'Shiprocket cancellation skipped: API credentials are not configured.',
            ])->save();

            return $shipment->refresh();
        }

        try {
            $response = $this->client->cancelOrders([$shiprocketOrderId]);
        } catch (Throwable $exception) {
            $shipment->forceFill([
                'last_synced_at' => now(),
                'sync_error' => str('Shiprocket cancellation failed: '.$exception->getMessage())->limit(1000),
            ])->save();

            return $shipment->refresh();
        }

        return $this->markShipmentCancelled($shipment, $response + ['reason' => $reason]);
    }

    public function createShipmentPlaceholder(Order $order): Shipment
    {
        $shipment = Shipment::firstOrNew(['order_id' => $order->id]);
        $fulfillment = $this->latestFulfillment($order);
        $trackingNumber = $this->stringValue(data_get($fulfillment, 'tracking_number'))
            ?: $this->stringValue(data_get($fulfillment, 'tracking_numbers.0'));
        $trackingCompany = $this->stringValue(data_get($fulfillment, 'tracking_company'));
        $trackingUrl = $this->stringValue(data_get($fulfillment, 'tracking_url'))
            ?: $this->stringValue(data_get($fulfillment, 'tracking_urls.0'));
        $fulfillmentStatus = $this->stringValue(data_get($fulfillment, 'shipment_status'))
            ?: $this->stringValue(data_get($fulfillment, 'status'));
        $currentStatus = $shipment->current_status instanceof \BackedEnum
            ? $shipment->current_status->value
            : (string) $shipment->current_status;
        $currentShipmentStatus = ShipmentStatus::tryFrom($currentStatus);
        $fulfillmentShipmentStatus = $this->fulfillmentShipmentStatus($fulfillmentStatus);
        $shouldApplyFulfillmentStatus = $fulfillmentShipmentStatus instanceof ShipmentStatus
            && $this->trackingService->priorityForStatus($fulfillmentShipmentStatus) >= $this->trackingService->priorityForStatus($currentShipmentStatus);
        $canSetAwbAssigned = $trackingNumber !== '' && in_array($currentStatus, ['', 'pending', 'created'], true);

        $shipment->fill([
            'channel_id' => $order->channel_id ?: $shipment->channel_id,
            'current_status' => $shouldApplyFulfillmentStatus
                ? $fulfillmentShipmentStatus
                : ($canSetAwbAssigned ? ShipmentStatus::AwbAssigned : ($shipment->current_status ?: ShipmentStatus::Created)),
            'current_shipping_status' => $fulfillmentStatus ?: $shipment->current_shipping_status,
            'current_status_at' => $this->dateValue(data_get($fulfillment, 'updated_at'))
                ?: $shipment->current_status_at
                ?: now(),
        ]);

        if ($trackingNumber !== '') {
            $shipment->fill([
                'awb_code' => $shipment->awb_code ?: $trackingNumber,
                'courier_name' => $shipment->courier_name ?: $trackingCompany,
                'tracking_url' => $shipment->tracking_url ?: $trackingUrl,
            ]);
        }

        $shipment->save();

        return $shipment;
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(Order $order): array
    {
        $address = $order->shippingAddress;
        $customer = $order->customer;
        $name = $this->nameParts($address?->name ?: $customer?->name ?: 'Customer');
        $orderItems = $this->orderItemsPayload($order);
        $shiprocketSubTotal = $this->shiprocketSubTotal($orderItems);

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
            'total_discount' => $this->shiprocketOrderDiscount($order),
            'sub_total' => $shiprocketSubTotal > 0 ? $shiprocketSubTotal : (float) ($order->grand_total ?: $order->subtotal),
            'length' => (float) config('services.shiprocket.default_length', 10),
            'breadth' => (float) config('services.shiprocket.default_breadth', 10),
            'height' => (float) config('services.shiprocket.default_height', 10),
            'weight' => $this->orderWeight($order),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function orderItemsPayload(Order $order): array
    {
        $order->loadMissing(['items.product', 'items.productVariant']);
        $rawLineDiscounts = $order->items->map(fn (OrderItem $item): float => $this->rawLineDiscount($item));
        $discountTotal = max(0, (float) $order->discount_total);
        $remainingOrderDiscount = max(0, $discountTotal - $rawLineDiscounts->sum());
        $discountAllocated = 0.0;
        $itemCount = $order->items->count();
        $usedSkus = [];

        $items = $order->items->values()->map(function (OrderItem $item, int $index) use ($order, $rawLineDiscounts, $remainingOrderDiscount, &$discountAllocated, $itemCount, &$usedSkus): array {
            $variant = $item->productVariant;
            $product = $item->product;
            $gstRate = $this->nullableFloat(data_get($item->raw_payload, 'tax_percentage'))
                ?? $variant->gst_rate
                ?? 0.0;
            $taxIncluded = $variant->tax_included ?? false;
            $quantity = max(1, (int) $item->quantity);
            $grossUnitPrice = round(max(0, (float) $item->unit_price), 2);
            $sellingPrice = $this->shiprocketSellingPrice($grossUnitPrice, $gstRate, $taxIncluded);
            $grossLineTotal = round($grossUnitPrice * $quantity, 2);
            $lineBaseTotal = round($sellingPrice * $quantity, 2);
            $grossDiscount = (float) $rawLineDiscounts->get($index, 0.0)
                + $this->allocatedLineDiscount($order, $item, $index, $itemCount, $remainingOrderDiscount, $discountAllocated);
            $discount = $this->shiprocketDiscount($grossDiscount, $gstRate, $taxIncluded);
            $taxAmount = (float) $item->tax_total;

            if ($taxAmount <= 0 && $gstRate > 0) {
                $taxableAmount = max(0, $lineBaseTotal - $discount);
                $taxAmount = $taxIncluded
                    ? round(max(0, $grossLineTotal - $grossDiscount) - $taxableAmount, 2)
                    : round(($taxableAmount * $gstRate) / 100, 2);
            }

            $sku = $this->uniqueOrderItemSku($item->sku ?: 'SKU-'.$item->id, $item->id, $usedSkus);

            return [
                'name' => $item->name,
                'sku' => $sku,
                'units' => $quantity,
                'selling_price' => $sellingPrice,
                'discount' => round(min($discount, $lineBaseTotal), 2),
                'tax' => round(max(0, $taxAmount), 2),
                'hsn' => $this->stringValue(data_get($item->raw_payload, 'hsn'))
                    ?: $this->stringValue($variant?->hsn_code)
                    ?: $this->stringValue($product?->hsn_code),
            ];
        })->values()->all();

        if ($items !== []) {
            return $items;
        }

        return [[
            'name' => 'Order '.$this->shiprocketReference($order),
            'sku' => 'ORDER-'.$order->id,
            'units' => 1,
            'selling_price' => (float) $order->grand_total,
            'discount' => 0,
            'tax' => (float) $order->tax_total,
            'hsn' => '',
        ]];
    }

    /**
     * Shiprocket rejects an order payload when two line items carry the same SKU.
     * Keep the first SKU unchanged, then suffix later duplicates with the CRM item id.
     *
     * @param  array<string, true>  $usedSkus
     */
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

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function shiprocketSubTotal(array $items): float
    {
        return round(array_reduce($items, function (float $total, array $item): float {
            return $total
                + (((float) $item['selling_price']) * max(1, (int) $item['units']))
                - (float) $item['discount']
                + (float) $item['tax'];
        }, 0.0), 2);
    }

    private function shiprocketSellingPrice(float $unitPrice, float $gstRate, bool $taxIncluded): float
    {
        if (! $taxIncluded || $gstRate <= 0) {
            return round($unitPrice, 2);
        }

        return round($unitPrice / (1 + ($gstRate / 100)), 2);
    }

    private function shiprocketDiscount(float $discount, float $gstRate, bool $taxIncluded): float
    {
        if (! $taxIncluded || $gstRate <= 0) {
            return round(max(0, $discount), 2);
        }

        return round(max(0, $discount) / (1 + ($gstRate / 100)), 2);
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

        if ($discount !== null) {
            return max(0, $discount);
        }

        return collect(data_get($item->raw_payload, 'discount_allocations', []))
            ->sum(fn (mixed $allocation): float => $this->nullableFloat(data_get($allocation, 'amount')) ?? 0.0);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function applyCreateOrderResponse(Shipment $shipment, array $response): Shipment
    {
        $statusId = $this->integerValue(data_get($response, 'status_code'));
        $statusLabel = $this->requiredString(data_get($response, 'status'), 'NEW');
        $normalizedStatus = $this->trackingService->normalizeStatusLabel($statusLabel, strcasecmp($statusLabel, 'NEW') === 0 ? null : $statusId);

        $shipment->forceFill([
            'shiprocket_order_id' => $this->nullableString(data_get($response, 'order_id')) ?: $shipment->shiprocket_order_id,
            'shipment_id' => $this->nullableString(data_get($response, 'shipment_id')) ?: $shipment->shipment_id,
            'awb_code' => $this->nullableString(data_get($response, 'awb_code')) ?: $shipment->awb_code,
            'courier_company_id' => $this->nullableString(data_get($response, 'courier_company_id')) ?: $shipment->courier_company_id,
            'courier_name' => $this->nullableString(data_get($response, 'courier_name')) ?: $shipment->courier_name,
            'current_status' => $normalizedStatus,
            'current_shipping_status' => $statusLabel,
            'shiprocket_status_id' => $statusId,
            'current_status_at' => now(),
            'raw_response' => $response,
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->save();

        return $shipment->refresh();
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function markShipmentCancelled(Shipment $shipment, array $response): Shipment
    {
        $rawResponse = is_array($shipment->raw_response) ? $shipment->raw_response : [];
        $rawResponse['crm_cancellation'] = $response;

        $shipment->forceFill([
            'current_status' => ShipmentStatus::Cancelled,
            'current_shipping_status' => 'CANCELLED',
            'current_status_at' => now(),
            'raw_response' => $rawResponse,
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->save();

        return $shipment->refresh();
    }

    private function shouldCreateShiprocketOrder(): bool
    {
        return app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'create_orders_enabled',
            (bool) config('services.shiprocket.create_orders_enabled', false),
        )
            && $this->client->configured()
            && filled(config('services.shiprocket.pickup_location'));
    }

    /**
     * @return array<string, mixed>
     */
    private function latestFulfillment(Order $order): array
    {
        $fulfillments = data_get($order->raw_payload, 'fulfillments', []);

        if (! is_iterable($fulfillments)) {
            return [];
        }

        return collect($fulfillments)
            ->filter(fn (mixed $fulfillment): bool => is_array($fulfillment))
            ->sortByDesc(fn (array $fulfillment): int => $this->dateValue(data_get($fulfillment, 'updated_at'))?->getTimestamp() ?? 0)
            ->first() ?: [];
    }

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function requiredString(mixed $value, string $fallback): string
    {
        $value = $this->stringValue($value);

        return $value !== '' ? $value : $fallback;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value !== '' ? $value : null;
    }

    private function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function fulfillmentShipmentStatus(string $status): ?ShipmentStatus
    {
        $key = str($status)->lower()->replace([' ', '-'], '_')->toString();

        if (! str($key)->contains([
            'delivered',
            'in_transit',
            'transit',
            'out_for_delivery',
            'destination_hub',
            'reached_destination',
            'undeliver',
            'ndr',
            'rto',
            'return_to_origin',
            'return_initiated',
        ])) {
            return null;
        }

        return $this->trackingService->normalizeStatusLabel($status);
    }

    private function integerValue(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return array{first: string, last: string}
     */
    private function nameParts(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [
            'first' => $parts[0] ?? 'Customer',
            'last' => $parts[1] ?? '',
        ];
    }

    private function shiprocketReference(Order $order): string
    {
        return ltrim((string) $order->order_number, "# \t\n\r\0\x0B") ?: (string) $order->id;
    }

    private function paymentMethod(Order $order): string
    {
        $status = $order->payment_status instanceof PaymentStatus
            ? $order->payment_status
            : PaymentStatus::tryFrom((string) $order->payment_status);

        return $status === PaymentStatus::Paid ? 'Prepaid' : 'COD';
    }

    private function shiprocketOrderDiscount(Order $order): float
    {
        // Shiprocket's order-level "total_discount" is used here to represent the amount
        // already collected from the customer (e.g. a partial prepaid amount before the
        // COD balance handoff), so the COD collection agent doesn't re-collect it. The
        // merchandise discount itself is already carried per-line-item in order_items[].discount.
        //
        // NOTE: Shiprocket's UI labels this field "Discount" on the order summary, which
        // reads as a merchandise discount rather than an advance payment. We keep this
        // value as-is (see orderComment()) because we have not confirmed whether removing
        // it would change the "Amount to be Collected" shown to the delivery agent — do not
        // change this without verifying that behaviour with Shiprocket first.
        return round(max(0, (float) data_get($order->raw_payload, 'partial_paid_amount', 0.0)), 2);
    }

    private function orderComment(Order $order): string
    {
        $notes = trim((string) $order->notes);
        $advancePaid = round(max(0, (float) data_get($order->raw_payload, 'partial_paid_amount', 0.0)), 2);

        if ($advancePaid <= 0) {
            return $notes;
        }

        $balanceDue = round(max(0, (float) $order->grand_total - $advancePaid), 2);
        $advanceNote = "Advance paid: Rs.{$advancePaid}. Balance to collect (COD): Rs.{$balanceDue}.";

        return $notes !== '' ? $notes.' | '.$advanceNote : $advanceNote;
    }

    private function orderWeight(Order $order): float
    {
        $grams = $order->items->sum(fn (OrderItem $item): float => ((float) data_get($item->raw_payload, 'grams', 0)) * max(1, (int) $item->quantity));

        if ($grams > 0) {
            return max(0.1, round($grams / 1000, 3));
        }

        return (float) config('services.shiprocket.default_weight', 0.5);
    }

    private function dateValue(mixed $value): ?Carbon
    {
        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }
}
