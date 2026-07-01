<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentException;
use Illuminate\Database\Eloquent\Builder;

class ShiprocketDashboardService
{
    /**
     * @return array<string, int|float>
     */
    public function metrics(?int $channelId = null): array
    {
        $orders = Order::query()
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId));
        $shipments = Shipment::query()
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId));
        $exceptions = ShipmentException::query()
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->whereHas('shipment', fn (Builder $shipment) => $shipment->where('channel_id', $channelId)));

        return [
            'today_orders' => (clone $orders)->whereDate('ordered_at', today())->count(),
            'yesterday_orders' => (clone $orders)->whereDate('ordered_at', today()->subDay())->count(),
            'today_revenue' => (float) (clone $orders)->whereDate('ordered_at', today())->sum('grand_total'),
            'yesterday_revenue' => (float) (clone $orders)->whereDate('ordered_at', today()->subDay())->sum('grand_total'),
            'total_shipments' => (clone $shipments)->count(),
            'pickup_pending' => (clone $shipments)->whereIn('current_status', [
                ShipmentStatus::AwbAssigned->value,
                ShipmentStatus::PickupScheduled->value,
            ])->count(),
            'in_transit' => (clone $shipments)->whereIn('current_status', [
                ShipmentStatus::PickedUp->value,
                ShipmentStatus::InTransit->value,
                ShipmentStatus::OutForDelivery->value,
            ])->count(),
            'delivered' => (clone $shipments)->where('current_status', ShipmentStatus::Delivered->value)->count(),
            'ndr_pending' => (clone $exceptions)->where('type', 'ndr')->where('status', 'open')->count(),
            'rto' => (clone $shipments)->whereIn('current_status', [
                ShipmentStatus::Rto->value,
                ShipmentStatus::RtoDelivered->value,
            ])->count(),
            'total_ndr' => (clone $exceptions)->where('type', 'ndr')->count(),
            'ndr_delivered' => (clone $shipments)
                ->where('current_status', ShipmentStatus::Delivered->value)
                ->whereHas('exceptions', fn (Builder $query) => $query->where('type', 'ndr'))
                ->count(),
            'cod_total' => (float) $this->codOrders($channelId)->where('ordered_at', '>=', now()->subDays(30))->sum('grand_total'),
            'cod_available' => (float) $this->codOrders($channelId)->where('status', 'DELIVERED')->sum('grand_total'),
            'cod_pending' => (float) $this->codOrders($channelId)
                ->where('ordered_at', '<', now()->subDays(8))
                ->whereNotIn('status', ['DELIVERED', 'CANCELLED', 'REFUNDED'])
                ->sum('grand_total'),
            'average_shipping_cost' => (float) (clone $orders)
                ->where('ordered_at', '>=', now()->subDays(30))
                ->where('shipping_total', '>', 0)
                ->avg('shipping_total'),
        ];
    }

    /**
     * @return Builder<Order>
     */
    private function codOrders(?int $channelId = null): Builder
    {
        return Order::query()
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->where(function (Builder $query): void {
                $query->where('raw_payload->gateway', 'like', '%cod%')
                    ->orWhere('raw_payload->gateway', 'like', '%cash on delivery%')
                    ->orWhere('raw_payload->payment_gateway_names', 'like', '%cod%')
                    ->orWhere('raw_payload->payment_gateway_names', 'like', '%cash on delivery%');
            });
    }
}
