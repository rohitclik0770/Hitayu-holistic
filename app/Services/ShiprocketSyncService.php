<?php

namespace App\Services;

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

    public function syncShipment(Shipment $shipment): Shipment
    {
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
        $order = $this->findOrder($this->stringValue(data_get($shiprocketOrder, 'channel_order_id')));
        if (! $order) {
            return null;
        }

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

        return Shipment::updateOrCreate(
            ['order_id' => $order->id],
            [
                'shiprocket_order_id' => $this->nullableString(data_get($shiprocketOrder, 'id')),
                'shipment_id' => $this->nullableString(data_get($shipmentData, 'id')),
                'awb_code' => $this->nullableString(data_get($shipmentData, 'awb')),
                'courier_name' => $this->nullableString(data_get($shipmentData, 'courier')),
                'pickup_scheduled_at' => $this->nullableDate(data_get($shipmentData, 'pickup_scheduled_date')),
                'expected_delivery_date' => $this->nullableDate(data_get($shipmentData, 'etd'), true),
                'delivered_date' => $this->nullableDate(data_get($shipmentData, 'delivered_date'), true),
                'current_status' => $normalizedStatus,
                'current_shipping_status' => $statusLabel,
                'shiprocket_status_id' => $statusId,
                'raw_response' => $shiprocketOrder,
            ]
        );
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

    private function findOrder(string $reference): ?Order
    {
        if ($reference === '') {
            return null;
        }

        $normalized = ltrim($reference, "# \t\n\r\0\x0B");
        $candidates = Collection::make([$reference, '#'.$normalized, $normalized])->unique()->all();

        return Order::query()->whereIn('order_number', $candidates)->first();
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
}
