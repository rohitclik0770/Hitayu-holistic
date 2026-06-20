<?php

namespace App\Repositories\Eloquent;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ShipmentException;
use App\Models\WebhookLog;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use Illuminate\Support\Collection;

class EloquentDashboardRepository implements DashboardRepositoryInterface
{
    public function metrics(): array
    {
        return [
            'orders_today' => Order::whereDate('ordered_at', today())->count(),
            'pending_verification' => Order::where('status', OrderStatus::VerificationPending->value)->count(),
            'ready_to_ship' => Order::whereIn('status', [OrderStatus::Verified->value, OrderStatus::Packed->value])->count(),
            'delivered' => Order::where('status', OrderStatus::Delivered->value)->count(),
            'revenue' => Order::where('payment_status', 'paid')->sum('grand_total'),
            'failed_webhooks' => WebhookLog::whereIn('status', ['failed', 'rejected'])->count(),
            'shiprocket_exceptions' => ShipmentException::where('status', 'open')->count(),
            'payment_failures' => Order::where('payment_status', 'failed')->count(),
        ];
    }

    public function recentOrders(int $limit): Collection
    {
        return Order::with(['customer', 'shipment'])
            ->latest()
            ->limit($limit)
            ->get()
            ->toBase();
    }

    public function failedWebhooks(int $limit): Collection
    {
        return WebhookLog::whereIn('status', ['failed', 'rejected'])
            ->latest()
            ->limit($limit)
            ->get()
            ->toBase();
    }

    public function openShipmentExceptions(int $limit): Collection
    {
        return ShipmentException::with('shipment')
            ->latest()
            ->limit($limit)
            ->get()
            ->toBase();
    }
}
