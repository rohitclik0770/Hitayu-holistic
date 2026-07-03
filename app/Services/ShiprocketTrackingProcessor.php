<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\ShipmentTrackingEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ShiprocketTrackingProcessor
{
    public function normalizeStatusLabel(string $status, ?int $statusId = null): ShipmentStatus
    {
        return $this->normalizeStatus($status, $statusId);
    }

    public function orderStatusForShipmentStatus(ShipmentStatus $status): ?OrderStatus
    {
        return $this->mapOrderStatus($status);
    }

    public function priorityForStatus(?ShipmentStatus $status): int
    {
        return $this->priority($status);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordMovement(array $payload, bool $enforceSourceGate = false): ShipmentTrackingEvent
    {
        $shipment = $this->findShipment($payload, $enforceSourceGate);
        $scans = data_get($payload, 'scans', []);

        if (is_array($scans)) {
            collect($scans)
                ->filter(fn (mixed $scan): bool => is_array($scan))
                ->sortBy(fn (array $scan): int => $this->eventTime($scan)->getTimestamp())
                ->each(fn (array $scan) => $this->storeEvent($shipment, [
                    'awb' => data_get($payload, 'awb'),
                    'shipment_id' => data_get($payload, 'shipment_id'),
                    'status' => data_get($scan, 'sr-status-label') ?: data_get($scan, 'activity'),
                    'shipment_status_id' => data_get($scan, 'sr-status'),
                    'event_code' => data_get($scan, 'status'),
                    'location' => data_get($scan, 'location'),
                    'courier_remark' => data_get($scan, 'activity'),
                    'event_time' => data_get($scan, 'date'),
                    'source_payload' => $payload,
                ]));
        }

        return $this->storeEvent($shipment, $payload);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public function recordTrackingResponse(Shipment $shipment, array $response): Shipment
    {
        $tracking = data_get($response, 'tracking_data', []);
        $summary = data_get($tracking, 'shipment_track.0', []);
        $activities = data_get($tracking, 'shipment_track_activities', []);

        if (is_array($activities)) {
            collect($activities)
                ->filter(fn (mixed $activity): bool => is_array($activity))
                ->sortBy(fn (array $activity): int => $this->eventTime($activity)->getTimestamp())
                ->each(fn (array $activity) => $this->storeEvent($shipment, [
                    'awb' => $shipment->awb_code ?: data_get($summary, 'awb_code'),
                    'shipment_id' => data_get($summary, 'shipment_id'),
                    'status' => data_get($activity, 'sr-status-label') ?: data_get($activity, 'activity'),
                    'shipment_status_id' => data_get($activity, 'sr-status'),
                    'event_code' => data_get($activity, 'status'),
                    'location' => data_get($activity, 'location'),
                    'courier_remark' => data_get($activity, 'activity'),
                    'event_time' => data_get($activity, 'date'),
                    'source_payload' => $activity,
                ]));
        }

        $statusId = $this->integerValue(data_get($tracking, 'shipment_status'));
        $statusLabel = $this->stringValue(data_get($summary, 'current_status'), 'pending');

        $shipment->forceFill([
            'shipment_id' => $this->nullableString(data_get($summary, 'shipment_id')) ?: $shipment->shipment_id,
            'shiprocket_order_id' => $this->nullableString(data_get($summary, 'order_id')) ?: $shipment->shiprocket_order_id,
            'awb_code' => $this->nullableString(data_get($summary, 'awb_code')) ?: $shipment->awb_code,
            'courier_company_id' => $this->nullableString(data_get($summary, 'courier_company_id')) ?: $shipment->courier_company_id,
            'courier_name' => $this->nullableString(data_get($summary, 'courier_name')) ?: $shipment->courier_name,
            'tracking_url' => $this->nullableString(data_get($tracking, 'track_url')) ?: $shipment->tracking_url,
            'expected_delivery_date' => $this->dateValue(data_get($tracking, 'etd') ?: data_get($summary, 'edd')),
            'delivered_date' => $this->dateValue(data_get($summary, 'delivered_date')) ?: $shipment->delivered_date,
            'current_shipping_status' => $statusLabel,
            'shiprocket_status_id' => $statusId,
            'raw_response' => $response,
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->save();

        if ((! is_array($activities) || $activities === []) && (! empty($summary) || $statusId !== null)) {
            $this->storeEvent($shipment, [
                'awb' => $shipment->awb_code,
                'shipment_id' => $shipment->shipment_id,
                'status' => $statusLabel,
                'shipment_status_id' => $statusId,
                'event_time' => data_get($summary, 'delivered_date')
                    ?: data_get($summary, 'pickup_date')
                    ?: now()->toISOString(),
                'courier_remark' => $statusLabel,
                'source_payload' => $summary,
            ]);
        }

        return $shipment->refresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storeEvent(?Shipment $shipment, array $payload): ShipmentTrackingEvent
    {
        $awbCode = $this->stringValue(data_get($payload, 'awb') ?: data_get($payload, 'awb_code') ?: data_get($payload, 'awb_code_number'));
        $eventTime = $this->eventTime($payload);
        $statusId = $this->integerValue(data_get($payload, 'shipment_status_id') ?: data_get($payload, 'current_status_id') ?: data_get($payload, 'sr-status'));
        $statusLabel = $this->stringValue(data_get($payload, 'shipment_status') ?: data_get($payload, 'current_status') ?: data_get($payload, 'status'), 'pending');
        $normalizedStatus = $this->normalizeStatus($statusLabel, $statusId);
        $eventCode = $this->nullableString(data_get($payload, 'event_code'));
        $location = $this->nullableString(data_get($payload, 'location'));
        $remark = $this->nullableString(data_get($payload, 'courier_remark') ?: data_get($payload, 'remarks'));
        $externalKey = hash('sha256', implode('|', [
            $shipment?->id ?: '',
            $awbCode ?: $shipment?->awb_code ?: '',
            $eventCode ?: '',
            $statusId ?: '',
            $statusLabel,
            $location ?: '',
            $eventTime->format('Y-m-d H:i:s'),
        ]));

        $event = ShipmentTrackingEvent::firstOrCreate(
            ['external_event_key' => $externalKey],
            [
                'shipment_id' => $shipment?->id,
                'order_id' => $shipment?->order_id,
                'awb_code' => $awbCode ?: $shipment?->awb_code,
                'event_code' => $eventCode,
                'shiprocket_status_id' => $statusId,
                'status' => $normalizedStatus->value,
                'status_label' => $statusLabel,
                'location' => $location,
                'courier_remark' => $remark,
                'event_time' => $eventTime,
                'raw_payload' => data_get($payload, 'source_payload', $payload),
                'source' => 'shiprocket',
            ]
        );

        if ($shipment && $this->shouldAdvance($shipment, $normalizedStatus, $eventTime)) {
            $shipment->forceFill([
                'current_status' => $normalizedStatus,
                'current_shipping_status' => $statusLabel,
                'shiprocket_status_id' => $statusId ?: $shipment->shiprocket_status_id,
                'current_status_at' => $eventTime,
                'delivered_date' => $normalizedStatus === ShipmentStatus::Delivered ? $eventTime->toDateString() : $shipment->delivered_date,
                'rto_date' => in_array($normalizedStatus, [ShipmentStatus::Rto, ShipmentStatus::RtoInTransit, ShipmentStatus::RtoDelivered], true) ? $eventTime->toDateString() : $shipment->rto_date,
            ])->save();

            $orderStatus = $this->mapOrderStatus($normalizedStatus);
            $order = $shipment->order;

            if ($orderStatus && $order) {
                app(OrderWorkflowService::class)->transition($order, $orderStatus, 'Shiprocket tracking update.', [
                    'shiprocket_status_id' => $statusId,
                    'shiprocket_status' => $statusLabel,
                    'awb' => $shipment->awb_code,
                ]);
            }
        }

        if ($shipment && in_array($normalizedStatus, [ShipmentStatus::Ndr, ShipmentStatus::Undelivered, ShipmentStatus::PickupException, ShipmentStatus::Rto, ShipmentStatus::RtoInTransit, ShipmentStatus::Exception], true)) {
            ShipmentException::firstOrCreate(
                [
                    'shipment_id' => $shipment->id,
                    'type' => in_array($normalizedStatus, [ShipmentStatus::Ndr, ShipmentStatus::Undelivered], true) ? 'ndr' : $normalizedStatus->value,
                    'status' => 'open',
                ],
                ['order_id' => $shipment->order_id, 'reason' => $remark ?: $statusLabel]
            );
        }

        return $event;
    }

    private function normalizeStatus(string $status, ?int $statusId): ShipmentStatus
    {
        $byId = match ($statusId) {
            1, 2, 5, 52 => ShipmentStatus::AwbAssigned,
            11, 60, 61, 62, 63, 72 => ShipmentStatus::Created,
            3, 4, 15, 67, 69, 70 => ShipmentStatus::PickupScheduled,
            12 => ShipmentStatus::PickupException,
            6, 19, 42 => ShipmentStatus::PickedUp,
            17 => ShipmentStatus::OutForDelivery,
            7 => ShipmentStatus::Delivered,
            9, 14, 40, 41, 46, 75, 78, 79, 80 => ShipmentStatus::RtoInTransit,
            10 => ShipmentStatus::RtoDelivered,
            8, 16, 45, 68 => ShipmentStatus::Cancelled,
            13, 20, 21, 22, 39, 47, 71, 76, 77, 81, 82, 83 => ShipmentStatus::Ndr,
            24, 25 => ShipmentStatus::Exception,
            18, 38, 48, 49, 50, 51, 54, 55, 56, 57 => ShipmentStatus::InTransit,
            default => null,
        };

        if ($byId) {
            return $byId;
        }

        $key = Str::of($status)->lower()->replace([' ', '-'], '_')->toString();

        return match (true) {
            str_contains($key, 'rto_delivered'), str_contains($key, 'return_delivered') => ShipmentStatus::RtoDelivered,
            str_contains($key, 'rto_in_transit'), str_contains($key, 'return_in_transit') => ShipmentStatus::RtoInTransit,
            str_contains($key, 'rto'), str_contains($key, 'return_to_origin'), str_contains($key, 'return_initiated') => ShipmentStatus::Rto,
            str_contains($key, 'out_for_delivery') => ShipmentStatus::OutForDelivery,
            str_contains($key, 'destination_hub'), str_contains($key, 'reached_destination') => ShipmentStatus::ReachedDestinationHub,
            str_contains($key, 'delivered') => ShipmentStatus::Delivered,
            str_contains($key, 'undeliver'), str_contains($key, 'ndr') => ShipmentStatus::Ndr,
            str_contains($key, 'pickup_exception'), str_contains($key, 'pickup_error'), str_contains($key, 'no_pickup') => ShipmentStatus::PickupException,
            str_contains($key, 'manifest') => ShipmentStatus::ManifestGenerated,
            str_contains($key, 'label') => ShipmentStatus::LabelGenerated,
            str_contains($key, 'pickup_queued') => ShipmentStatus::PickupQueued,
            str_contains($key, 'pickup_scheduled'), str_contains($key, 'pickup_generated') => ShipmentStatus::PickupScheduled,
            str_contains($key, 'pickup'), str_contains($key, 'picked'), str_contains($key, 'shipped') => ShipmentStatus::PickedUp,
            str_contains($key, 'cancel') => ShipmentStatus::Cancelled,
            str_contains($key, 'lost'), str_contains($key, 'damaged'), str_contains($key, 'destroyed') => ShipmentStatus::Exception,
            str_contains($key, 'ready_to_ship'), str_contains($key, 'ready_to_pick'), str_contains($key, 'awb') => ShipmentStatus::AwbAssigned,
            str_contains($key, 'created'), str_contains($key, 'new') => ShipmentStatus::Created,
            default => ShipmentStatus::InTransit,
        };
    }

    private function mapOrderStatus(ShipmentStatus $status): ?OrderStatus
    {
        return match ($status) {
            ShipmentStatus::AwbAssigned, ShipmentStatus::LabelGenerated => OrderStatus::AwbAssigned,
            ShipmentStatus::ManifestGenerated, ShipmentStatus::PickupQueued, ShipmentStatus::PickupScheduled, ShipmentStatus::PickupException => OrderStatus::PickupScheduled,
            ShipmentStatus::PickedUp => OrderStatus::PickedUp,
            ShipmentStatus::InTransit, ShipmentStatus::ReachedDestinationHub => OrderStatus::InTransit,
            ShipmentStatus::OutForDelivery => OrderStatus::OutForDelivery,
            ShipmentStatus::Delivered => OrderStatus::Delivered,
            ShipmentStatus::Ndr, ShipmentStatus::Undelivered, ShipmentStatus::Exception => OrderStatus::Ndr,
            ShipmentStatus::Rto, ShipmentStatus::RtoInTransit => OrderStatus::RtoInitiated,
            ShipmentStatus::RtoDelivered => OrderStatus::RtoReceived,
            ShipmentStatus::Cancelled => OrderStatus::Cancelled,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findShipment(array $payload, bool $enforceSourceGate = false): ?Shipment
    {
        $awb = $this->stringValue(data_get($payload, 'awb') ?: data_get($payload, 'awb_code'));
        $shipmentId = $this->stringValue(data_get($payload, 'shipment_id'));
        $shiprocketOrderId = $this->stringValue(data_get($payload, 'sr_order_id'));

        if ($awb === '' && $shipmentId === '' && $shiprocketOrderId === '') {
            return null;
        }

        $shipment = Shipment::query()
            ->with('order')
            ->where(function ($query) use ($awb, $shipmentId, $shiprocketOrderId): void {
                if ($awb !== '') {
                    $query->orWhere('awb_code', $awb);
                }
                if ($shipmentId !== '') {
                    $query->orWhere('shipment_id', $shipmentId);
                }
                if ($shiprocketOrderId !== '') {
                    $query->orWhere('shiprocket_order_id', $shiprocketOrderId);
                }
            })
            ->first();

        if (! $shipment instanceof Shipment) {
            return null;
        }

        return ! $enforceSourceGate || $this->trackingWebhookAllowedForShipment($shipment) ? $shipment : null;
    }

    private function trackingWebhookAllowedForShipment(Shipment $shipment): bool
    {
        $source = (string) $shipment->order?->source;

        if ($source === 'ivr') {
            return app(IntegrationSettingsService::class)->enabled('shiprocket', 'tracking_webhooks_ivr_orders_enabled', true);
        }

        if (in_array($source, ['shopify', 'shopify_abandoned_checkout'], true)) {
            return app(IntegrationSettingsService::class)->enabled('shiprocket', 'tracking_webhooks_shopify_orders_enabled', false);
        }

        return true;
    }

    private function shouldAdvance(Shipment $shipment, ShipmentStatus $status, Carbon $eventTime): bool
    {
        if (! $shipment->current_status_at || $eventTime->greaterThan($shipment->current_status_at)) {
            return true;
        }

        if (! $eventTime->equalTo($shipment->current_status_at)) {
            return false;
        }

        $current = $shipment->current_status instanceof ShipmentStatus
            ? $shipment->current_status
            : ShipmentStatus::tryFrom((string) $shipment->current_status);

        return $this->priority($status) >= $this->priority($current);
    }

    private function priority(?ShipmentStatus $status): int
    {
        return match ($status) {
            ShipmentStatus::Pending => 0,
            ShipmentStatus::Created, ShipmentStatus::New => 10,
            ShipmentStatus::AwbAssigned, ShipmentStatus::LabelGenerated => 20,
            ShipmentStatus::ManifestGenerated, ShipmentStatus::PickupQueued, ShipmentStatus::PickupScheduled, ShipmentStatus::PickupException => 30,
            ShipmentStatus::PickedUp => 40,
            ShipmentStatus::InTransit, ShipmentStatus::ReachedDestinationHub => 50,
            ShipmentStatus::OutForDelivery => 60,
            ShipmentStatus::Undelivered, ShipmentStatus::Ndr, ShipmentStatus::Exception => 70,
            ShipmentStatus::Rto, ShipmentStatus::RtoInTransit => 80,
            ShipmentStatus::Delivered, ShipmentStatus::RtoDelivered, ShipmentStatus::Cancelled => 100,
            default => -1,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventTime(array $payload): Carbon
    {
        $value = data_get($payload, 'event_time') ?: data_get($payload, 'current_timestamp') ?: data_get($payload, 'scan_time') ?: data_get($payload, 'date');

        if (! is_scalar($value) || trim((string) $value) === '') {
            return now();
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return now();
        }
    }

    private function dateValue(mixed $value): ?string
    {
        if (! is_scalar($value) || in_array(trim((string) $value), ['', 'NA', '0000-00-00 00:00:00'], true)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function integerValue(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value !== '' ? $value : null;
    }
}
