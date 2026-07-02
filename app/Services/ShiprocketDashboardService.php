<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentException;
use Illuminate\Database\Eloquent\Builder;

class ShiprocketDashboardService
{
    public function __construct(private readonly StaffDataScopeService $staffDataScope) {}

    /**
     * @return array<string, int|float>
     */
    public function metrics(?int $channelId = null): array
    {
        $orders = Order::query()
            ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId));
        $shipments = Shipment::query()
            ->whereHas('order', fn (Builder $order): Builder => $this->staffDataScope->applyAssignedScope($order, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId));
        $exceptions = ShipmentException::query()
            ->whereHas('shipment.order', fn (Builder $order): Builder => $this->staffDataScope->applyAssignedScope($order, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->whereHas('shipment', fn (Builder $shipment) => $shipment->where('channel_id', $channelId)));

        return [
            'today_orders' => (clone $orders)->whereDate('ordered_at', today())->count(),
            'yesterday_orders' => (clone $orders)->whereDate('ordered_at', today()->subDay())->count(),
            'today_revenue' => (float) (clone $orders)->whereDate('ordered_at', today())->sum('grand_total'),
            'yesterday_revenue' => (float) (clone $orders)->whereDate('ordered_at', today()->subDay())->sum('grand_total'),
            'total_shipments' => (clone $shipments)->count(),
            'pickup_pending' => (clone $shipments)
                ->whereIn('current_status', array_merge(
                    ShipmentStatus::valuesForShiprocketStage('ready-to-ship'),
                    ShipmentStatus::valuesForShiprocketStage('pickups-manifests')
                ))
                ->count(),
            'in_transit' => (clone $shipments)
                ->whereIn('current_status', ShipmentStatus::valuesForShiprocketStage('in-transit'))
                ->count(),
            'delivered' => (clone $shipments)->where('current_status', ShipmentStatus::Delivered->value)->count(),
            'ndr_pending' => (clone $exceptions)->where('type', 'ndr')->where('status', 'open')->count(),
            'rto' => (clone $shipments)->whereIn('current_status', ShipmentStatus::valuesForShiprocketStage('rto'))->count(),
            'total_ndr' => (clone $exceptions)->where('type', 'ndr')->count(),
            'ndr_delivered' => (clone $shipments)
                ->where('current_status', ShipmentStatus::Delivered->value)
                ->whereHas('exceptions', fn (Builder $query) => $query->where('type', 'ndr'))
                ->count(),
            'cod_total' => (float) $this->codOrders($channelId)->where('ordered_at', '>=', now()->subDays(30))->sum('grand_total'),
            'cod_available' => (float) $this->codOrders($channelId)
                ->where(function (Builder $query): void {
                    $query
                        ->where('status', OrderStatus::Delivered->value)
                        ->orWhereHas('shipment', fn (Builder $shipment): Builder => $shipment->where('current_status', ShipmentStatus::Delivered->value));
                })
                ->sum('grand_total'),
            'cod_pending' => (float) $this->codOrders($channelId)
                ->where('ordered_at', '<', now()->subDays(8))
                ->whereNotIn('status', [OrderStatus::Delivered->value, OrderStatus::Cancelled->value, OrderStatus::Refunded->value])
                ->whereDoesntHave('shipment', fn (Builder $shipment): Builder => $shipment->where('current_status', ShipmentStatus::Delivered->value))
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
            ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->where(function (Builder $query): void {
                $query
                    ->whereJsonContains('raw_payload->payment_gateway_names', 'Cash on Delivery (COD)')
                    ->orWhereJsonContains('raw_payload->payment_gateway_names', 'Cash on Delivery')
                    ->orWhereJsonContains('raw_payload->payment_gateway_names', 'COD')
                    ->orWhere('raw_payload->gateway', 'like', '%cod%')
                    ->orWhere('raw_payload->gateway', 'like', '%Cash on Delivery%')
                    ->orWhere('raw_payload->gateway', 'like', '%cash on delivery%')
                    ->orWhere('raw_payload->payment_gateway_names', 'like', '%cod%')
                    ->orWhere('raw_payload->payment_gateway_names', 'like', '%cash on delivery%');
            });
    }
}
