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
            'stats' => $this->stats(),
            'pageTitle' => $segmentMeta['title'],
            'pageSubtitle' => $segmentMeta['subtitle'],
            'segment' => $filters->segment,
            'filters' => [
                'search' => $filters->search ?? '',
                'status' => $filters->status ?? '',
                'payment_status' => $filters->paymentStatus ?? '',
                'recovery_type' => $filters->recoveryType ?? '',
            ],
            'statusOptions' => $this->statusOptions(),
            'paymentStatusOptions' => $this->paymentStatusOptions(),
            'assigneeOptions' => $this->orderAssignmentService->orderStaffUsers(),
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
    private function stats(): array
    {
        return [
            'total_orders' => Order::count(),
            'paid_orders' => Order::where('payment_status', PaymentStatus::Paid->value)->count(),
            'pending_payment' => Order::where('payment_status', PaymentStatus::Pending->value)->count(),
            'verification_pending' => Order::where('status', OrderStatus::VerificationPending->value)->count(),
            'recovery_orders' => $this->recoveryOrdersQuery()->count(),
        ];
    }

    /**
     * @return Builder<Order>
     */
    private function recoveryOrdersQuery(): Builder
    {
        return Order::where('payment_status', PaymentStatus::Pending->value)
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value])
            ->where(function (Builder $query): void {
                $query
                    ->where('source', 'shopify_abandoned_checkout')
                    ->orWhere(fn (Builder $query): Builder => $this->codOrderScope($query));
            });
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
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
                'subtitle' => 'Paid customer orders ready for verification and fulfillment.',
            ],
            'abandoned-orders' => [
                'title' => 'Abandoned Orders',
                'subtitle' => 'Unpaid COD orders and Shopify abandoned checkout data ready for recovery follow-up.',
            ],
            'customer-rejected' => [
                'title' => 'Rejected By Customer',
                'subtitle' => 'Cancelled orders where customer rejection or refusal was captured.',
            ],
            'cancelled-with-remarks' => [
                'title' => 'Cancelled With Remarks',
                'subtitle' => 'Cancelled orders with team remarks for audit and recovery review.',
            ],
            default => [
                'title' => 'Orders',
                'subtitle' => 'Filterable Shopify order intake and fulfillment queue.',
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
