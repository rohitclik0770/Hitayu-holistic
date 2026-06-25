<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\WebhookLog;

class ShopifyDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $orders = Order::query()->whereIn('source', ['shopify', 'shopify_abandoned_checkout']);
        $shopifyOrders = Order::query()->where('source', 'shopify');

        return [
            'metrics' => [
                'today_orders' => (clone $shopifyOrders)->whereDate('ordered_at', today())->count(),
                'today_revenue' => (float) (clone $shopifyOrders)->whereDate('ordered_at', today())->sum('grand_total'),
                'total_orders' => (clone $shopifyOrders)->count(),
                'paid_orders' => (clone $shopifyOrders)->where('payment_status', PaymentStatus::Paid->value)->count(),
                'payment_pending' => (clone $shopifyOrders)->where('payment_status', PaymentStatus::Pending->value)->count(),
                'fulfilled' => (clone $shopifyOrders)->whereNotNull('fulfillment_status')->count(),
                'abandoned' => Order::query()->where('source', 'shopify_abandoned_checkout')->count(),
                'cancelled' => (clone $orders)->where('status', OrderStatus::Cancelled->value)->count(),
                'customers' => Customer::query()->whereNotNull('shopify_customer_id')->count(),
                'products' => Product::query()->whereNotNull('shopify_product_id')->count(),
                'average_order_value' => (float) (clone $shopifyOrders)->avg('grand_total'),
                'webhook_failures' => WebhookLog::query()->where('provider', 'shopify')->where('status', 'failed')->count(),
            ],
            'recentOrders' => (clone $shopifyOrders)
                ->with('customer')
                ->latest('ordered_at')
                ->limit(8)
                ->get(),
        ];
    }
}
