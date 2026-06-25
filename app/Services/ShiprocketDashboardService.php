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
    public function metrics(): array
    {
        return [
            'today_orders' => Order::query()->whereDate('ordered_at', today())->count(),
            'yesterday_orders' => Order::query()->whereDate('ordered_at', today()->subDay())->count(),
            'today_revenue' => (float) Order::query()->whereDate('ordered_at', today())->sum('grand_total'),
            'yesterday_revenue' => (float) Order::query()->whereDate('ordered_at', today()->subDay())->sum('grand_total'),
            'total_shipments' => Shipment::query()->count(),
            'pickup_pending' => Shipment::query()->whereIn('current_status', [
                ShipmentStatus::AwbAssigned->value,
                ShipmentStatus::PickupScheduled->value,
            ])->count(),
            'in_transit' => Shipment::query()->whereIn('current_status', [
                ShipmentStatus::PickedUp->value,
                ShipmentStatus::InTransit->value,
                ShipmentStatus::OutForDelivery->value,
            ])->count(),
            'delivered' => Shipment::query()->where('current_status', ShipmentStatus::Delivered->value)->count(),
            'ndr_pending' => ShipmentException::query()->where('type', 'ndr')->where('status', 'open')->count(),
            'rto' => Shipment::query()->whereIn('current_status', [
                ShipmentStatus::Rto->value,
                ShipmentStatus::RtoDelivered->value,
            ])->count(),
            'total_ndr' => ShipmentException::query()->where('type', 'ndr')->count(),
            'ndr_delivered' => Shipment::query()
                ->where('current_status', ShipmentStatus::Delivered->value)
                ->whereHas('exceptions', fn (Builder $query) => $query->where('type', 'ndr'))
                ->count(),
            'cod_total' => (float) $this->codOrders()->where('ordered_at', '>=', now()->subDays(30))->sum('grand_total'),
            'cod_available' => (float) $this->codOrders()->where('status', 'DELIVERED')->sum('grand_total'),
            'cod_pending' => (float) $this->codOrders()
                ->where('ordered_at', '<', now()->subDays(8))
                ->whereNotIn('status', ['DELIVERED', 'CANCELLED', 'REFUNDED'])
                ->sum('grand_total'),
            'average_shipping_cost' => (float) Order::query()
                ->where('ordered_at', '>=', now()->subDays(30))
                ->where('shipping_total', '>', 0)
                ->avg('shipping_total'),
        ];
    }

    /**
     * @return Builder<Order>
     */
    private function codOrders(): Builder
    {
        return Order::query()->where(function (Builder $query): void {
            $query->where('raw_payload->gateway', 'like', '%cod%')
                ->orWhere('raw_payload->gateway', 'like', '%cash on delivery%')
                ->orWhere('raw_payload->payment_gateway_names', 'like', '%cod%')
                ->orWhere('raw_payload->payment_gateway_names', 'like', '%cash on delivery%');
        });
    }
}
