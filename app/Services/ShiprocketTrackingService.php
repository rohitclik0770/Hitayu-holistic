<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\ShipmentTrackingEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ShiprocketTrackingService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordMovement(array $payload): ShipmentTrackingEvent
    {
        $awbCode = $this->stringValue(data_get($payload, 'awb') ?: data_get($payload, 'awb_code') ?: data_get($payload, 'awb_code_number'));
        $shipment = Shipment::query()
            ->where('awb_code', $awbCode)
            ->orWhere('shipment_id', $this->stringValue(data_get($payload, 'shipment_id')))
            ->first();

        $eventTime = data_get($payload, 'event_time') ?: data_get($payload, 'current_timestamp') ?: data_get($payload, 'scan_time');
        $eventTime = is_scalar($eventTime) ? Carbon::parse((string) $eventTime) : now();
        $normalizedStatus = $this->normalizeStatus($this->stringValue(data_get($payload, 'current_status') ?: data_get($payload, 'status'), 'in_transit'));

        $event = ShipmentTrackingEvent::create([
            'shipment_id' => $shipment?->id,
            'order_id' => $shipment?->order_id,
            'awb_code' => $awbCode ?: $shipment?->awb_code,
            'event_code' => $this->nullableString(data_get($payload, 'event_code')),
            'status' => $normalizedStatus->value,
            'status_label' => $this->nullableString(data_get($payload, 'status') ?: data_get($payload, 'current_status')),
            'location' => $this->nullableString(data_get($payload, 'location')),
            'courier_remark' => $this->nullableString(data_get($payload, 'courier_remark') ?: data_get($payload, 'remarks')),
            'event_time' => $eventTime,
            'raw_payload' => $payload,
            'source' => 'shiprocket',
        ]);

        if ($shipment && (! $shipment->current_status_at || $eventTime->greaterThanOrEqualTo($shipment->current_status_at))) {
            $shipment->update([
                'current_status' => $normalizedStatus,
                'current_status_at' => $event->event_time ?: now(),
            ]);

            $orderStatus = $this->mapOrderStatus($normalizedStatus);
            $order = $shipment->order;
            if ($orderStatus && $order) {
                app(OrderWorkflowService::class)->transition($order, $orderStatus, 'Shiprocket tracking update.');
            }
        }

        if (in_array($normalizedStatus, [ShipmentStatus::Ndr, ShipmentStatus::Rto], true)) {
            ShipmentException::create([
                'shipment_id' => $shipment?->id,
                'order_id' => $shipment?->order_id,
                'type' => $normalizedStatus->value,
                'reason' => $this->nullableString(data_get($payload, 'remarks') ?: data_get($payload, 'courier_remark')),
            ]);
        }

        return $event;
    }

    private function normalizeStatus(string $status): ShipmentStatus
    {
        $key = Str::of($status)->lower()->replace([' ', '-'], '_')->toString();

        return match (true) {
            str_contains($key, 'deliver') && str_contains($key, 'out') => ShipmentStatus::OutForDelivery,
            str_contains($key, 'delivered') => ShipmentStatus::Delivered,
            str_contains($key, 'pickup') || str_contains($key, 'picked') => ShipmentStatus::PickedUp,
            str_contains($key, 'awb') => ShipmentStatus::AwbAssigned,
            str_contains($key, 'ndr') => ShipmentStatus::Ndr,
            str_contains($key, 'rto') => ShipmentStatus::Rto,
            str_contains($key, 'created') => ShipmentStatus::Created,
            default => ShipmentStatus::InTransit,
        };
    }

    private function mapOrderStatus(ShipmentStatus $status): ?OrderStatus
    {
        return match ($status) {
            ShipmentStatus::AwbAssigned => OrderStatus::AwbAssigned,
            ShipmentStatus::PickedUp => OrderStatus::PickedUp,
            ShipmentStatus::InTransit => OrderStatus::InTransit,
            ShipmentStatus::OutForDelivery => OrderStatus::OutForDelivery,
            ShipmentStatus::Delivered => OrderStatus::Delivered,
            ShipmentStatus::Ndr => OrderStatus::Ndr,
            ShipmentStatus::Rto => OrderStatus::RtoInitiated,
            default => null,
        };
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        if (is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
