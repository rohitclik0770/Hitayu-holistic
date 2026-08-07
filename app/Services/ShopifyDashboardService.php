<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\WebhookLog;
use Illuminate\Database\Eloquent\Builder;

class ShopifyDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function __construct(
        private readonly EcommerceChannelService $channelService,
        private readonly StaffDataScopeService $staffDataScope,
    ) {}

    public function data(?int $channelId = null): array
    {
        $orders = Order::query()
            ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->whereIn('source', ['shopify', 'shopify_abandoned_checkout']);
        $shopifyOrders = Order::query()
            ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->where('source', 'shopify');

        return [
            'channelOptions' => $this->channelService->activeOptions(),
            'selectedChannelId' => $channelId,
            'metrics' => [
                'today_orders' => (clone $shopifyOrders)->whereDate('ordered_at', today())->count(),
                'today_revenue' => (float) (clone $shopifyOrders)->whereDate('ordered_at', today())->sum('grand_total'),
                'total_orders' => (clone $shopifyOrders)->count(),
                'total_revenue' => (float) (clone $shopifyOrders)->sum('grand_total'),
                'paid_orders' => (clone $shopifyOrders)->where('payment_status', PaymentStatus::Paid->value)->count(),
                'payment_pending' => (clone $shopifyOrders)->where('payment_status', PaymentStatus::Pending->value)->count(),
                'fulfilled' => (clone $shopifyOrders)->whereNotNull('fulfillment_status')->count(),
                'abandoned' => Order::query()
                    ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
                    ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
                    ->where('source', 'shopify_abandoned_checkout')
                    ->hasContactInfo()
                    ->count(),
                'cancelled' => (clone $orders)->where('status', OrderStatus::Cancelled->value)->count(),
                'customers' => Customer::query()
                    ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
                    ->when(! $this->staffDataScope->canViewAll(), fn (Builder $query): Builder => $query->whereHas('orders', fn (Builder $order): Builder => $this->staffDataScope->applyAssignedScope($order, 'orders', createdColumn: null)))
                    ->whereNotNull('shopify_customer_id')
                    ->count(),
                'products' => Product::query()
                    ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
                    ->whereNotNull('shopify_product_id')
                    ->count(),
                'average_order_value' => (float) (clone $shopifyOrders)->avg('grand_total'),
                'webhook_failures' => WebhookLog::query()
                    ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
                    ->where('provider', 'shopify')
                    ->where('status', 'failed')
                    ->count(),
            ],
            'recentOrders' => (clone $shopifyOrders)
                ->with(['channel', 'customer'])
                ->latest('ordered_at')
                ->limit(8)
                ->get(),
        ];
    }
}
