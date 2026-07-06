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

        return [
            'order_id' => $this->shiprocketReference($order),
            'order_date' => ($order->ordered_at ?: now())->format('Y-m-d H:i'),
            'pickup_location' => (string) config('services.shiprocket.pickup_location'),
            'comment' => trim((string) $order->notes),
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
            'order_items' => $this->orderItemsPayload($order),
            'payment_method' => $this->paymentMethod($order),
            'shipping_charges' => (float) $order->shipping_total,
            'giftwrap_charges' => 0,
            'transaction_charges' => 0,
            'total_discount' => (float) $order->discount_total,
            'sub_total' => (float) ($order->subtotal ?: $order->grand_total),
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

        $items = $order->items->map(function (OrderItem $item): array {
            $variant = $item->productVariant;
            $product = $item->product;
            $gstRate = $this->nullableFloat(data_get($item->raw_payload, 'tax_percentage'))
                ?? $variant->gst_rate
                ?? 0.0;
            $taxIncluded = $variant->tax_included ?? false;
            $unitPrice = (float) $item->unit_price;
            $taxAmount = (float) $item->tax_total;

            if ($taxAmount <= 0 && $gstRate > 0) {
                $taxAmount = $taxIncluded
                    ? round($unitPrice - ($unitPrice / (1 + ($gstRate / 100))), 2)
                    : round(($unitPrice * $gstRate) / 100, 2);
            }

            return [
                'name' => $item->name,
                'sku' => $item->sku ?: 'SKU-'.$item->id,
                'units' => max(1, (int) $item->quantity),
                'selling_price' => $unitPrice,
                'discount' => (float) data_get($item->raw_payload, 'total_discount', 0),
                'tax' => $taxAmount,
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
