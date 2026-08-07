<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Carbon;
use Throwable;

class ShiprocketService
{
    public function __construct(
        private readonly ShiprocketApiClient $client,
        private readonly ShiprocketTrackingService $trackingService,
        private readonly ShiprocketOrderPayloadBuilder $payloadBuilder,
        private readonly ShiprocketSyncService $syncService,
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

        // Another integration (e.g. Shopify's own Shiprocket connection) may have
        // already pushed this order directly, without ever touching our local
        // `shipments` table. Check Shiprocket itself before creating a new order,
        // otherwise we'd hand the same shipment two AWBs.
        $remoteShipment = $this->syncService->findRemoteOrder($order);

        if ($remoteShipment instanceof Shipment) {
            return $remoteShipment;
        }

        $shipment = $this->createShipmentPlaceholder($order);

        try {
            $orderForPayload = $order->fresh(['customer', 'shippingAddress', 'items'])
                ?: $order->loadMissing(['customer', 'shippingAddress', 'items']);
            $response = $this->client->createCustomOrder($this->payloadBuilder->build($orderForPayload));
        } catch (Throwable $exception) {
            $shipment->forceFill([
                'last_synced_at' => now(),
                'sync_error' => str($exception->getMessage())->limit(1000),
            ])->save();

            return $shipment->refresh();
        }

        return $this->applyCreateOrderResponse($shipment, $response);
    }

    /**
     * Pushes an item/amount/address change to the same Shiprocket order instead of
     * creating a new one. Only meaningful once a Shiprocket order id already exists and
     * the shipment hasn't been picked up yet — callers must check
     * ShipmentStatus::isShipped() before invoking this.
     */
    public function syncShipmentUpdate(Order $order): ?Shipment
    {
        $shipment = $order->shipment ?: Shipment::query()->where('order_id', $order->id)->first();

        if (! $shipment instanceof Shipment || ! $shipment->shiprocket_order_id) {
            return $shipment;
        }

        if (! $this->client->configured()) {
            $shipment->forceFill([
                'last_synced_at' => now(),
                'sync_error' => 'Shiprocket update skipped: API credentials are not configured.',
            ])->save();

            return $shipment->refresh();
        }

        try {
            $orderForPayload = $order->fresh(['customer', 'shippingAddress', 'items'])
                ?: $order->loadMissing(['customer', 'shippingAddress', 'items']);
            $payload = $this->payloadBuilder->buildForUpdate($orderForPayload, (string) $shipment->shiprocket_order_id);
            $response = $this->client->updateCustomOrder($payload);
        } catch (Throwable $exception) {
            $shipment->forceFill([
                'last_synced_at' => now(),
                'sync_error' => str('Shiprocket update failed: '.$exception->getMessage())->limit(1000),
            ])->save();

            return $shipment->refresh();
        }

        $shipment->forceFill([
            'raw_response' => $response,
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->save();

        return $shipment->refresh();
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
