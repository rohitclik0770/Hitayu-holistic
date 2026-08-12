<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\EcommerceChannel;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Collection;
use Throwable;

class ShiprocketSyncService
{
    public function __construct(
        private readonly ShiprocketApiClient $client,
        private readonly ShiprocketTrackingService $trackingService,
    ) {}

    /**
     * Discover recent Shiprocket orders, link them to CRM orders, and refresh tracking.
     *
     * @return array{discovered: int, linked: int, tracked: int, failed: int}
     */
    public function syncAll(?int $limit = null, bool $forceTracking = false): array
    {
        if (! $this->syncEnabled()) {
            return ['discovered' => 0, 'linked' => 0, 'tracked' => 0, 'failed' => 0];
        }

        $limit ??= (int) config('services.shiprocket.sync_limit', 100);
        $limit = max(1, min($limit, 500));
        $result = ['discovered' => 0, 'linked' => 0, 'tracked' => 0, 'failed' => 0];
        $page = 1;

        while ($result['discovered'] < $limit) {
            $remaining = $limit - $result['discovered'];
            $response = $this->client->orders([
                'page' => $page,
                'per_page' => min(50, $remaining),
                'sort' => 'DESC',
                'sort_by' => 'id',
                'from' => now()->subDays((int) config('services.shiprocket.sync_days', 30))->toDateString(),
                'to' => now()->toDateString(),
            ]);
            $orders = data_get($response, 'data', []);

            if (! is_array($orders) || $orders === []) {
                break;
            }

            foreach ($orders as $shiprocketOrder) {
                if (! is_array($shiprocketOrder) || $result['discovered'] >= $limit) {
                    continue;
                }

                $result['discovered']++;
                $shipment = $this->linkDiscoveredOrder($shiprocketOrder);
                if (! $shipment) {
                    continue;
                }

                $result['linked']++;
                $this->countSyncResult($result, $this->syncSafely($shipment));
            }

            $totalPages = (int) data_get($response, 'meta.pagination.total_pages', $page);
            if ($page >= $totalPages) {
                break;
            }
            $page++;
        }

        $this->backfillFromShopifyFulfillments($limit);

        $existing = Shipment::query()
            ->whereNotNull('awb_code')
            ->where('awb_code', '!=', '')
            ->when(! $forceTracking, fn ($query) => $query
                ->where(fn ($query) => $query
                    ->whereNull('last_synced_at')
                    ->orWhere('last_synced_at', '<', now()->subMinutes(10))))
            ->orderBy('last_synced_at')
            ->limit(max(0, $limit - $result['tracked']))
            ->get();

        foreach ($existing as $shipment) {
            $this->countSyncResult($result, $this->syncSafely($shipment));
        }

        return $result;
    }

    /**
     * Looks up Shiprocket for an order already carrying this CRM order's reference as
     * its channel_order_id, and links it locally if found. This catches orders that
     * were pushed to Shiprocket by a source other than this CRM (e.g. Shopify's own
     * native Shiprocket integration), so the CRM doesn't create a duplicate shipment.
     */
    public function findRemoteOrder(Order $order): ?Shipment
    {
        if (! $this->client->configured()) {
            return null;
        }

        $reference = $this->shiprocketReference($order);

        if ($reference === '') {
            return null;
        }

        try {
            $response = $this->client->orders(['search' => $reference, 'per_page' => 10]);
        } catch (Throwable) {
            return null;
        }

        $match = collect(data_get($response, 'data', []))
            ->first(fn (mixed $shiprocketOrder): bool => is_array($shiprocketOrder)
                && $this->stringValue(data_get($shiprocketOrder, 'channel_order_id')) === $reference);

        if (! is_array($match)) {
            return null;
        }

        $channel = app(EcommerceChannelService::class)->resolveForShiprocketOrder($match);

        return $this->applyShiprocketOrderData($order, $match, $channel);
    }

    public function syncShipment(Shipment $shipment): Shipment
    {
        if (! $this->syncEnabled()) {
            throw new \InvalidArgumentException('Shiprocket order and tracking sync is disabled from Integration Settings.');
        }

        if (! is_string($shipment->awb_code) || trim($shipment->awb_code) === '') {
            throw new \InvalidArgumentException('This shipment does not have an AWB code.');
        }

        return $this->trackingService->recordTrackingResponse(
            $shipment,
            $this->client->trackByAwb($shipment->awb_code)
        );
    }

    /**
     * @param  array<string, mixed>  $shiprocketOrder
     */
    private function linkDiscoveredOrder(array $shiprocketOrder): ?Shipment
    {
        $channel = app(EcommerceChannelService::class)->resolveForShiprocketOrder($shiprocketOrder);
        $order = $this->findOrder($this->stringValue(data_get($shiprocketOrder, 'channel_order_id')), $channel?->id);
        if (! $order) {
            return null;
        }

        return $this->applyShiprocketOrderData($order, $shiprocketOrder, $channel);
    }

    /**
     * @param  array<string, mixed>  $shiprocketOrder
     */
    private function applyShiprocketOrderData(Order $order, array $shiprocketOrder, ?EcommerceChannel $channel): Shipment
    {
        $shipmentData = collect(data_get($shiprocketOrder, 'shipments', []))
            ->filter(fn (mixed $shipment): bool => is_array($shipment))
            ->sortByDesc(fn (array $shipment): int => (int) data_get($shipment, 'id'))
            ->first();
        $shipmentData = is_array($shipmentData) ? $shipmentData : [];
        $statusLabel = $this->nullableString(data_get($shipmentData, 'status'))
            ?: $this->nullableString(data_get($shiprocketOrder, 'status'))
            ?: 'created';
        $statusId = $this->integerValue(
            data_get($shipmentData, 'shipment_status_id')
                ?: data_get($shipmentData, 'sr-status')
                ?: data_get($shipmentData, 'status_code')
                ?: data_get($shipmentData, 'status_id')
                ?: data_get($shiprocketOrder, 'shipment_status_id')
                ?: data_get($shiprocketOrder, 'sr-status')
                ?: data_get($shiprocketOrder, 'status_code')
                ?: data_get($shiprocketOrder, 'status_id')
        );
        $normalizedStatus = $this->trackingService->normalizeStatusLabel($statusLabel, $statusId);
        $pickupScheduledAt = $this->nullableDate(data_get($shipmentData, 'pickup_scheduled_date'));
        $expectedDeliveryDate = $this->nullableDate(data_get($shipmentData, 'etd'), true);
        $deliveredDate = $this->nullableDate(data_get($shipmentData, 'delivered_date'), true);
        $rtoDate = $this->nullableDate(
            data_get($shipmentData, 'rto_delivered_date')
                ?: data_get($shipmentData, 'rto_initiated_date')
                ?: data_get($shipmentData, 'rto_date'),
            true
        );
        $statusAt = match ($normalizedStatus) {
            ShipmentStatus::Delivered => $deliveredDate,
            ShipmentStatus::Rto, ShipmentStatus::RtoInTransit, ShipmentStatus::RtoDelivered => $rtoDate,
            ShipmentStatus::ManifestGenerated, ShipmentStatus::PickupQueued, ShipmentStatus::PickupScheduled, ShipmentStatus::PickupException, ShipmentStatus::PickedUp => $pickupScheduledAt,
            default => null,
        };

        $shipment = Shipment::firstOrNew(['order_id' => $order->id]);
        $currentStatus = $shipment->current_status instanceof ShipmentStatus
            ? $shipment->current_status
            : ShipmentStatus::tryFrom((string) $shipment->current_status);
        $shouldApplyStatus = $this->trackingService->priorityForStatus($normalizedStatus)
            >= $this->trackingService->priorityForStatus($currentStatus);

        $shipment->fill([
            'channel_id' => $order->channel_id ?: $channel?->id ?: $shipment->channel_id,
            'shiprocket_order_id' => $this->nullableString(data_get($shiprocketOrder, 'id')) ?: $shipment->shiprocket_order_id,
            'shipment_id' => $this->nullableString(data_get($shipmentData, 'id')) ?: $shipment->shipment_id,
            'awb_code' => $this->nullableString(data_get($shipmentData, 'awb')) ?: $shipment->awb_code,
            'courier_name' => $this->nullableString(data_get($shipmentData, 'courier')) ?: $shipment->courier_name,
            'pickup_scheduled_at' => $pickupScheduledAt ?: $shipment->pickup_scheduled_at,
            'expected_delivery_date' => $expectedDeliveryDate ?: $shipment->expected_delivery_date,
            'delivered_date' => $deliveredDate ?: $shipment->delivered_date,
            'rto_date' => $rtoDate ?: $shipment->rto_date,
            'raw_response' => $shiprocketOrder,
        ]);

        if ($shouldApplyStatus) {
            $shipment->fill([
                'current_status' => $normalizedStatus,
                'current_shipping_status' => $statusLabel,
                'shiprocket_status_id' => $statusId,
                'current_status_at' => $statusAt ?: $shipment->current_status_at ?: now(),
            ]);
        }

        $shipment->save();

        if ($shouldApplyStatus && $orderStatus = $this->trackingService->orderStatusForShipmentStatus($normalizedStatus)) {
            app(OrderWorkflowService::class)->transition($order, $orderStatus, 'Shiprocket order sync update.', [
                'shiprocket_status_id' => $statusId,
                'shiprocket_status' => $statusLabel,
                'awb' => $shipment->awb_code,
            ]);
        }

        return $shipment;
    }

    private function syncSafely(Shipment $shipment): ?bool
    {
        if (! $shipment->awb_code) {
            return null;
        }

        try {
            $this->syncShipment($shipment);

            return true;
        } catch (Throwable $exception) {
            $shipment->forceFill([
                'last_synced_at' => now(),
                'sync_error' => str($exception->getMessage())->limit(1000),
            ])->save();

            return false;
        }
    }

    private function backfillFromShopifyFulfillments(int $limit): void
    {
        Shipment::query()
            ->with('order')
            ->where(function ($query): void {
                $query->whereNull('awb_code')->orWhere('awb_code', '');
            })
            ->whereHas('order', fn ($query) => $query->whereNotNull('raw_payload'))
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->each(function (Shipment $shipment): void {
                if ($shipment->order) {
                    app(ShiprocketService::class)->createShipmentPlaceholder($shipment->order);
                }
            });
    }

    /**
     * @param  array{discovered: int, linked: int, tracked: int, failed: int}  $result
     */
    private function countSyncResult(array &$result, ?bool $success): void
    {
        if ($success === true) {
            $result['tracked']++;
        } elseif ($success === false) {
            $result['failed']++;
        }
    }

    private function findOrder(string $reference, ?int $channelId = null): ?Order
    {
        if ($reference === '') {
            return null;
        }

        $normalized = ltrim($reference, "# \t\n\r\0\x0B");
        $candidates = Collection::make([$reference, '#'.$normalized, $normalized])->unique()->all();

        $order = Order::query()
            ->when($channelId, fn ($query, int $channelId) => $query->where('channel_id', $channelId))
            ->whereIn('order_number', $candidates)
            ->first();

        if ($order instanceof Order) {
            return $order;
        }

        return Order::query()
            ->when($channelId, fn ($query, int $channelId) => $query->where('channel_id', $channelId))
            ->where('source', SrCheckoutAbandonedCheckoutService::SOURCE)
            ->where('raw_payload->shiprocket_order_reference', $reference)
            ->first();
    }

    private function shiprocketReference(Order $order): string
    {
        $abandonedReference = $this->stringValue(data_get($order->raw_payload, 'shiprocket_order_reference'));

        if ((string) $order->source === SrCheckoutAbandonedCheckoutService::SOURCE && $abandonedReference !== '') {
            return $abandonedReference;
        }

        return ltrim((string) $order->order_number, "# \t\n\r\0\x0B") ?: (string) $order->id;
    }

    private function nullableDate(mixed $value, bool $dateOnly = false): ?string
    {
        if (! is_scalar($value) || in_array(trim((string) $value), ['', 'NA', '0000-00-00 00:00:00'], true)) {
            return null;
        }

        try {
            $date = now()->parse((string) $value);

            return $dateOnly ? $date->toDateString() : $date->toDateTimeString();
        } catch (Throwable) {
            return null;
        }
    }

    private function integerValue(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function nullableString(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value !== '' ? $value : null;
    }

    private function syncEnabled(): bool
    {
        return app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'sync_enabled',
            (bool) config('services.shiprocket.sync_enabled', false),
        );
    }
}
