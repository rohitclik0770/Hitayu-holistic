<?php

namespace App\Services;

use App\DTOs\OrderFilterData;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class OrderReadService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderAssignmentService $orderAssignmentService,
        private readonly EcommerceChannelService $channelService,
        private readonly StaffDataScopeService $staffDataScope,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    public function paginated(OrderFilterData $filters): LengthAwarePaginator
    {
        return $this->orderRepository->paginated($filters);
    }

    /**
     * @return array<string, mixed>
     */
    public function indexData(OrderFilterData $filters): array
    {
        $segmentMeta = $this->segmentMeta($filters->segment);

        return [
            'stats' => $this->stats($filters->channelId),
            'pageTitle' => $segmentMeta['title'],
            'pageSubtitle' => $segmentMeta['subtitle'],
            'segment' => $filters->segment,
            'filters' => [
                'search' => $filters->search ?? '',
                'status' => $filters->status ?? '',
                'payment_status' => $filters->paymentStatus ?? '',
                'recovery_type' => $filters->recoveryType ?? '',
                'shiprocket_push_status' => $filters->shiprocketPushStatus ?? '',
                'channel_id' => $filters->channelId ?? '',
            ],
            'channelOptions' => $this->channelService->activeOptions(),
            'statusOptions' => $this->statusOptions(),
            'paymentStatusOptions' => $this->paymentStatusOptions(),
            'assigneeOptions' => $this->orderAssignmentService->orderStaffUsers(respectScope: true),
            'dataTableUrl' => request()->fullUrl(),
        ];
    }

    public function detail(Order $order): Order
    {
        return $this->orderRepository->findForDetail($order);
    }

    /**
     * @return array<string, mixed>
     */
    private function stats(?int $channelId = null): array
    {
        $orders = Order::query()
            ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId));

        return [
            'total_orders' => (clone $orders)->count(),
            'paid_orders' => (clone $orders)->where('payment_status', PaymentStatus::Paid->value)->count(),
            'pending_payment' => (clone $orders)->where('payment_status', PaymentStatus::Pending->value)->count(),
            'verification_pending' => (clone $orders)->where('status', OrderStatus::VerificationPending->value)->count(),
            'recovery_orders' => $this->recoveryOrdersQuery($channelId)->count(),
        ];
    }

    /**
     * @return Builder<Order>
     */
    private function recoveryOrdersQuery(?int $channelId = null): Builder
    {
        return Order::query()
            ->where('payment_status', PaymentStatus::Pending->value)
            ->when(true, fn (Builder $query): Builder => $this->staffDataScope->applyAssignedScope($query, 'orders', createdColumn: null))
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value])
            ->where(function (Builder $query): void {
                $query
                    ->where('source', SrCheckoutAbandonedCheckoutService::SOURCE)
                    ->orWhere(function (Builder $query): void {
                        $this->codOrderScope($query);
                    });
            })
            ->hasContactInfo();
    }

    private function codOrderScope(Builder $query): Builder
    {
        return $query
            ->where('source', 'shopify')
            ->where(function (Builder $query): void {
                $query
                    ->whereJsonContains('raw_payload->payment_gateway_names', 'Cash on Delivery (COD)')
                    ->orWhereJsonContains('raw_payload->payment_gateway_names', 'Cash on Delivery')
                    ->orWhereJsonContains('raw_payload->payment_gateway_names', 'COD')
                    ->orWhere('raw_payload->gateway', 'like', '%cod%')
                    ->orWhere('raw_payload->gateway', 'like', '%Cash on Delivery%');
            });
    }

    /**
     * @return array{title: string, subtitle: string}
     */
    private function segmentMeta(?string $segment): array
    {
        return match ($segment) {
            'confirmed-orders' => [
                'title' => 'Confirmed Orders',
                'subtitle' => '',
            ],
            'abandoned-orders' => [
                'title' => 'Abandoned & COD Orders',
                'subtitle' => '',
            ],
            'abandoned-only' => [
                'title' => 'Abandoned Orders',
                'subtitle' => '',
            ],
            'cod-orders' => [
                'title' => 'COD Orders',
                'subtitle' => '',
            ],
            'customer-rejected' => [
                'title' => 'Rejected By Customer',
                'subtitle' => '',
            ],
            'cancelled-with-remarks' => [
                'title' => 'Cancelled With Remarks',
                'subtitle' => '',
            ],
            default => [
                'title' => 'Orders',
                'subtitle' => '',
            ],
        };
    }

    /**
     * @return Collection<int, array{value: string, label: string}>
     */
    private function statusOptions(): Collection
    {
        return collect(OrderStatus::cases())->map(fn (OrderStatus $status): array => [
            'value' => $status->value,
            'label' => str($status->value)->replace('_', ' ')->title()->toString(),
        ]);
    }

    /**
     * @return Collection<int, array{value: string, label: string}>
     */
    private function paymentStatusOptions(): Collection
    {
        return collect(PaymentStatus::cases())->map(fn (PaymentStatus $status): array => [
            'value' => $status->value,
            'label' => str($status->value)->replace('_', ' ')->title()->toString(),
        ]);
    }
}
