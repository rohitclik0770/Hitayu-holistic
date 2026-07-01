<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Carbon;

class ShiprocketService
{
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
        $canSetAwbAssigned = $trackingNumber !== '' && in_array($currentStatus, ['', 'pending', 'created'], true);

        $shipment->fill([
            'channel_id' => $order->channel_id ?: $shipment->channel_id,
            'current_status' => $canSetAwbAssigned ? 'awb_assigned' : ($shipment->current_status ?: 'created'),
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

    private function dateValue(mixed $value): ?Carbon
    {
        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
