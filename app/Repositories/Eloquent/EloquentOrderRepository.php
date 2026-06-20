<?php

namespace App\Repositories\Eloquent;

use App\DTOs\OrderFilterData;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentOrderRepository implements OrderRepositoryInterface
{
    public function paginated(OrderFilterData $filters): LengthAwarePaginator
    {
        return $this->query($filters)
            ->latest()
            ->paginate($filters->perPage)
            ->withQueryString();
    }

    /**
     * @return Collection<int, Order>
     */
    public function listing(OrderFilterData $filters): Collection
    {
        return $this->query($filters)
            ->latest('ordered_at')
            ->latest('id')
            ->get();
    }

    public function findForDetail(Order $order): Order
    {
        return $order->load([
            'customer',
            'shippingAddress',
            'items',
            'payments',
            'shipment.trackingEvents',
            'shipment.exceptions',
            'statusHistories',
        ]);
    }

    /**
     * @return Builder<Order>
     */
    public function query(OrderFilterData $filters): Builder
    {
        return Order::query()
            ->with([
                'customer',
                'shipment',
                'assignee',
                'paymentLinks' => fn ($query) => $query->latest('id'),
                'ivrCalls' => fn ($query) => $query->with('assignee')->latest('id'),
            ])
            ->when($filters->search, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('order_number', 'like', "%{$search}%")
                        ->orWhere('shopify_order_id', 'like', "%{$search}%")
                        ->orWhereHas('customer', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters->status, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($filters->paymentStatus, fn (Builder $query, string $paymentStatus): Builder => $query->where('payment_status', $paymentStatus))
            ->when($filters->segment, fn (Builder $query, string $segment): Builder => $this->applySegment($query, $segment));
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applySegment(Builder $query, string $segment): Builder
    {
        return match ($segment) {
            'confirmed-orders' => $query
                ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value]),
            'abandoned-orders' => $query
                ->where('source', 'shopify_abandoned_checkout')
                ->where('payment_status', PaymentStatus::Pending->value)
                ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value]),
            'customer-rejected' => $query
                ->where('status', OrderStatus::Cancelled->value)
                ->where(function (Builder $query): void {
                    $query
                        ->where('notes', 'like', '%reject%')
                        ->orWhere('notes', 'like', '%customer%');
                }),
            'cancelled-with-remarks' => $query
                ->where('status', OrderStatus::Cancelled->value)
                ->whereNotNull('notes'),
            default => $query,
        };
    }
}
