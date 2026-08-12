<?php

namespace App\Repositories\Eloquent;

use App\DTOs\OrderFilterData;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Services\SrCheckoutAbandonedCheckoutService;
use App\Services\StaffDataScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentOrderRepository implements OrderRepositoryInterface
{
    public function __construct(private readonly StaffDataScopeService $staffDataScope) {}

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
            'editHistories.user',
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
                'channel',
                'shippingAddress',
                'shipment',
                'assignee',
                'paymentLinks' => fn ($query) => $query->latest('id'),
                'ivrCalls' => fn ($query) => $query->with('assignee')->latest('id'),
            ])
            ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
            ->when($filters->customerId, fn (Builder $query, int $customerId): Builder => $query->where('customer_id', $customerId))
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
            ->when($filters->channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->when($filters->segment, fn (Builder $query, string $segment): Builder => $this->applySegment($query, $segment))
            ->when($this->supportsShiprocketPushFilter($filters->segment) && $filters->shiprocketPushStatus, fn (Builder $query): Builder => $this->applyShiprocketPushStatus($query, (string) $filters->shiprocketPushStatus))
            ->when($filters->segment === 'abandoned-orders' && $filters->recoveryType, fn (Builder $query): Builder => $this->applyRecoveryType($query, (string) $filters->recoveryType));
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applySegment(Builder $query, string $segment): Builder
    {
        return match ($segment) {
            'confirmed-orders' => $query
                ->where(function (Builder $query): void {
                    $query
                        ->where('payment_status', PaymentStatus::Paid->value)
                        ->orWhereJsonContains('tags', 'converted_to_order')
                        ->orWhere(fn (Builder $query): Builder => $this->fastrrPaymentLinkScope($query));
                })
                ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value]),
            'abandoned-orders' => $query
                ->where('payment_status', PaymentStatus::Pending->value)
                ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value])
                ->where(fn (Builder $query): Builder => $this->fastrrRecoveryScope($query))
                ->hasContactInfo(),
            'abandoned-only' => $query
                ->where('payment_status', PaymentStatus::Pending->value)
                ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value])
                ->where(fn (Builder $query): Builder => $this->fastrrRecoveryScope($query))
                ->hasContactInfo(),
            'cod-orders' => $this->codOrderScope($query
                ->where('payment_status', PaymentStatus::Pending->value)
                ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value])),
            'customer-rejected' => $query
                ->where('status', OrderStatus::Cancelled->value)
                ->where(function (Builder $query): void {
                    $query
                        ->where('notes', 'like', '%reject%')
                        ->orWhere('notes', 'like', '%customer%');
                }),
            'cancelled-with-remarks' => $query
                ->where('status', OrderStatus::Cancelled->value)
                ->whereNotNull('notes')
                ->where('notes', '<>', ''),
            default => $query,
        };
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applyRecoveryType(Builder $query, string $recoveryType): Builder
    {
        return match ($recoveryType) {
            'abandoned' => $query->where(fn (Builder $query): Builder => $this->fastrrRecoveryScope($query)),
            'cod' => $this->codOrderScope($query),
            default => $query,
        };
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function codOrderScope(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query
                ->where(function (Builder $query): void {
                    $query->where('source', 'shopify')
                        ->where(function (Builder $query): void {
                            $query
                                ->whereJsonContains('raw_payload->payment_gateway_names', 'Cash on Delivery (COD)')
                                ->orWhereJsonContains('raw_payload->payment_gateway_names', 'Cash on Delivery')
                                ->orWhereJsonContains('raw_payload->payment_gateway_names', 'COD')
                                ->orWhere('raw_payload->gateway', 'like', '%cod%')
                                ->orWhere('raw_payload->gateway', 'like', '%Cash on Delivery%');
                        });
                })
                ->orWhere(fn (Builder $query): Builder => $this->fastrrCodScope($query));
        });
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function fastrrRecoveryScope(Builder $query): Builder
    {
        return $query
            ->where('source', SrCheckoutAbandonedCheckoutService::SOURCE)
            ->whereNotIn('status', [OrderStatus::ShipmentCreated->value])
            ->where(function (Builder $query): void {
                $query->whereNull('raw_payload->payment_option')
                    ->orWhereNotIn('raw_payload->payment_option', ['cod', 'pay_later', 'pay_now', 'partial_payment']);
            });
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function fastrrCodScope(Builder $query): Builder
    {
        return $query
            ->where('source', SrCheckoutAbandonedCheckoutService::SOURCE)
            ->where(function (Builder $query): void {
                $query
                    ->whereIn('raw_payload->payment_option', ['cod', 'pay_later'])
                    ->orWhere('raw_payload->payment_mode', 'cod')
                    ->orWhere('status', OrderStatus::ShipmentCreated->value);
            });
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function fastrrPaymentLinkScope(Builder $query): Builder
    {
        return $query
            ->where('source', SrCheckoutAbandonedCheckoutService::SOURCE)
            ->whereIn('raw_payload->payment_option', ['pay_now', 'partial_payment']);
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applyShiprocketPushStatus(Builder $query, string $pushStatus): Builder
    {
        return match ($pushStatus) {
            'pushed' => $query->where(function (Builder $query): void {
                $query
                    ->whereJsonContains('tags', 'shiprocket_pushed')
                    ->orWhereHas('statusHistories', fn (Builder $history): Builder => $history->where('meta->action', 'manual_shiprocket_push'));
            }),
            'not_pushed' => $query
                ->where(function (Builder $query): void {
                    $query->whereNull('tags')
                        ->orWhereJsonDoesntContain('tags', 'shiprocket_pushed');
                })
                ->whereDoesntHave('statusHistories', fn (Builder $history): Builder => $history->where('meta->action', 'manual_shiprocket_push')),
            default => $query,
        };
    }

    private function supportsShiprocketPushFilter(?string $segment): bool
    {
        return in_array($segment, ['confirmed-orders', 'abandoned-orders', 'cod-orders'], true);
    }
}
