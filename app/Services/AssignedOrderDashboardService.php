<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderFollowup;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AssignedOrderDashboardService
{
    private const FILTER_KEY = 'assigned_orders_dashboard_filters';

    /**
     * @return array<string, mixed>
     */
    public function pageData(Request $request): array
    {
        $filters = $this->filters($request);

        return [
            'stats' => $this->stats(),
            'filters' => $filters,
            'staffOptions' => $this->staffOptions(),
            'orderStatusOptions' => $this->orderStatusOptions(),
            'paymentStatusOptions' => $this->paymentStatusOptions(),
            'followupStatusOptions' => $this->followupStatusOptions(),
            'priorityOptions' => $this->priorityOptions(),
            'pageSizeOptions' => [10, 25, 50, 100],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function gridData(Request $request): array
    {
        $filters = $this->filters($request);
        $orders = $this->query($filters)
            ->orderBy($this->sortColumn($filters['sort']), $filters['direction'] === 'asc' ? 'asc' : 'desc')
            ->paginate((int) $filters['per_page'])
            ->withQueryString();

        return [
            'rows' => $orders->getCollection()->map(fn (Order $order): array => $this->row($order))->values()->all(),
            'pagination' => $this->pagination($orders),
            'filters' => $filters,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function filters(Request $request): array
    {
        $defaults = [
            'search' => '',
            'order_status' => '',
            'payment_status' => '',
            'followup_status' => '',
            'assigned_to' => '',
            'priority' => '',
            'date_from' => '',
            'date_to' => '',
            'per_page' => '25',
            'sort' => 'date',
            'direction' => 'desc',
            'page' => '1',
        ];

        $sessionFilters = session(self::FILTER_KEY, []);
        $filters = array_merge($defaults, is_array($sessionFilters) ? $sessionFilters : []);
        $keys = array_keys($defaults);
        $hasFilterInput = collect($keys)->contains(fn (string $key): bool => $request->has($key));

        if ($hasFilterInput) {
            foreach ($keys as $key) {
                if ($request->has($key)) {
                    $filters[$key] = (string) $request->query($key, '');
                }
            }

            $filters['per_page'] = (string) $this->validPerPage($filters['per_page']);
            $filters['direction'] = in_array($filters['direction'], ['asc', 'desc'], true) ? $filters['direction'] : 'desc';
            $filters['sort'] = array_key_exists($filters['sort'], $this->sortableColumns()) ? $filters['sort'] : 'date';

            session([self::FILTER_KEY => collect($filters)->except('page')->all()]);
        }

        return $filters;
    }

    /**
     * @return array<string, int>
     */
    private function stats(): array
    {
        $assigned = Order::query()->whereNotNull('assigned_to');

        return [
            'assigned_orders' => (clone $assigned)->count(),
            'pending_followups' => (clone $assigned)->whereHas('followups', fn (Builder $query): Builder => $query->where('is_completed', false))->count(),
            'payment_pending' => (clone $assigned)->where('payment_status', PaymentStatus::Pending->value)->where('status', '<>', OrderStatus::Cancelled->value)->count(),
            'converted_orders' => (clone $assigned)->where('payment_status', PaymentStatus::Paid->value)->count(),
            'cancelled_orders' => (clone $assigned)->where('status', OrderStatus::Cancelled->value)->count(),
            'today_followups' => (clone $assigned)->whereHas('followups', fn (Builder $query): Builder => $query->whereDate('followup_at', today()))->count(),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Order>
     */
    private function query(array $filters): Builder
    {
        return Order::query()
            ->with(['customer', 'assignee', 'followups' => fn ($query) => $query->latest('followup_at')])
            ->whereNotNull('assigned_to')
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('order_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters['order_status'] !== '', fn (Builder $query): Builder => $this->applyOrderStatus($query, $filters['order_status']))
            ->when($filters['payment_status'] !== '', fn (Builder $query): Builder => $query->where('payment_status', $filters['payment_status']))
            ->when($filters['followup_status'] !== '', fn (Builder $query): Builder => $this->applyFollowupStatus($query, $filters['followup_status']))
            ->when($filters['assigned_to'] !== '', fn (Builder $query): Builder => $query->where('assigned_to', (int) $filters['assigned_to']))
            ->when($filters['priority'] !== '', fn (Builder $query): Builder => $this->applyPriority($query, $filters['priority']))
            ->when($filters['date_from'] !== '', fn (Builder $query): Builder => $query->whereDate('ordered_at', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query): Builder => $query->whereDate('ordered_at', '<=', $filters['date_to']));
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applyOrderStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'confirmed' => $query->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Refunded->value]),
            'new' => $query->whereIn('status', [OrderStatus::ShopifyReceived->value, OrderStatus::OrderCreated->value, OrderStatus::VerificationPending->value]),
            'cancelled' => $query->where('status', OrderStatus::Cancelled->value),
            default => $query,
        };
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applyFollowupStatus(Builder $query, string $status): Builder
    {
        if ($status === 'new') {
            return $query->doesntHave('followups');
        }

        return $query->whereHas('followups', fn (Builder $query): Builder => $query->where('outcome', $status));
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applyPriority(Builder $query, string $priority): Builder
    {
        return match ($priority) {
            'high' => $query->where(function (Builder $query): void {
                $query
                    ->where('payment_status', PaymentStatus::Pending->value)
                    ->orWhereHas('followups', fn (Builder $followupQuery): Builder => $followupQuery->where('is_completed', false)->where('followup_at', '<', now()));
            }),
            'medium' => $query->where('payment_status', PaymentStatus::Authorized->value),
            'low' => $query->where('payment_status', PaymentStatus::Paid->value),
            default => $query,
        };
    }

    /**
     * @return Collection<int, array{id: int, name: string}>
     */
    private function staffOptions(): Collection
    {
        return User::query()
            ->where(function (Builder $query): void {
                $query
                    ->whereHas('roles', function (Builder $roleQuery): void {
                        $roleQuery
                            ->where('name', 'like', '%sales%')
                            ->orWhere('label', 'like', '%sales%')
                            ->orWhere('name', 'like', '%admin%');
                    })
                    ->orWhereHas('roles.permissions', fn (Builder $permissionQuery): Builder => $permissionQuery->whereIn('name', ['orders.view', 'orders.verify']));
            })
            ->orWhereHas('assignments')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['id' => (int) $user->id, 'name' => $user->name])
            ->values();
    }

    /**
     * @return array<string, string>
     */
    private function orderStatusOptions(): array
    {
        return ['' => 'All', 'confirmed' => 'Confirmed', 'new' => 'New', 'cancelled' => 'Cancelled'];
    }

    /**
     * @return array<string, string>
     */
    private function paymentStatusOptions(): array
    {
        return ['' => 'All', PaymentStatus::Paid->value => 'Paid', PaymentStatus::Pending->value => 'Unpaid'];
    }

    /**
     * @return array<string, string>
     */
    private function followupStatusOptions(): array
    {
        return [
            '' => 'All',
            'new' => 'New',
            'first_followup' => 'First Follow-up',
            'second_followup' => 'Second Follow-up',
            'callback_requested' => 'Callback Requested',
            'payment_pending' => 'Payment Pending',
            'payment_received' => 'Payment Received',
            'converted' => 'Converted',
            'cancelled' => 'Cancelled',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function priorityOptions(): array
    {
        return ['' => 'All', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];
    }

    /**
     * @return array<string, string>
     */
    private function sortableColumns(): array
    {
        return [
            'order_number' => 'order_number',
            'customer' => 'customer_id',
            'amount' => 'grand_total',
            'assigned_staff' => 'assigned_to',
            'payment_status' => 'payment_status',
            'date' => 'ordered_at',
        ];
    }

    private function sortColumn(string $sort): string
    {
        return $this->sortableColumns()[$sort] ?? 'ordered_at';
    }

    private function validPerPage(string $perPage): int
    {
        $value = is_numeric($perPage) ? (int) $perPage : 25;

        return in_array($value, [10, 25, 50, 100], true) ? $value : 25;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Order $order): array
    {
        $followups = $order->followups;
        $latestFollowup = $this->latestFollowup($followups);
        $nextFollowup = $this->nextFollowup($followups);
        $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : (string) $order->payment_status;
        $status = $order->status instanceof \BackedEnum ? $order->status->value : (string) $order->status;
        $priority = $this->priority($order, $nextFollowup?->followup_at instanceof Carbon ? $nextFollowup->followup_at : null);
        $customer = $order->customer;
        $assignee = $order->assignee;

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'order_url' => route('orders.show', $order),
            'customer_name' => optional($customer)->name ?: 'Guest',
            'mobile' => optional($customer)->phone ?: '-',
            'order_value' => ($order->currency ?: 'INR').' '.number_format((float) $order->grand_total, 2),
            'payment_status' => str($payment)->replace('_', ' ')->title()->toString(),
            'payment_class' => $payment === PaymentStatus::Paid->value ? 'success' : 'warning',
            'order_status' => str($status)->replace('_', ' ')->title()->toString(),
            'order_class' => $status === OrderStatus::Cancelled->value ? 'danger' : 'primary',
            'followup_status' => $this->followupLabel($latestFollowup?->outcome),
            'assigned_staff' => optional($assignee)->name ?: '-',
            'last_followup_date' => $this->formatFollowupDate($latestFollowup),
            'next_followup_date' => $this->formatFollowupDate($nextFollowup),
            'priority' => str($priority)->title()->toString(),
            'priority_class' => match ($priority) {
                'high' => 'danger',
                'medium' => 'warning',
                default => 'success',
            },
            'payment_link_url' => route('payu.checkout', $order),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $followups
     */
    private function latestFollowup(Collection $followups): ?OrderFollowup
    {
        foreach ($followups as $followup) {
            if ($followup instanceof OrderFollowup) {
                return $followup;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, mixed>  $followups
     */
    private function nextFollowup(Collection $followups): ?OrderFollowup
    {
        $next = null;

        foreach ($followups as $followup) {
            if (! $followup instanceof OrderFollowup || $followup->is_completed || ! $followup->followup_at instanceof Carbon) {
                continue;
            }

            if (! $next instanceof OrderFollowup || $followup->followup_at->lessThan($next->followup_at)) {
                $next = $followup;
            }
        }

        return $next;
    }

    private function followupLabel(?string $outcome): string
    {
        return $outcome ? str($outcome)->replace('_', ' ')->title()->toString() : 'New';
    }

    private function formatFollowupDate(?OrderFollowup $followup): string
    {
        if (! $followup instanceof OrderFollowup) {
            return '-';
        }

        $followupAt = $followup->getAttribute('followup_at');

        if ($followupAt instanceof Carbon) {
            return $followupAt->format('d M Y, h:i A');
        }

        if (is_scalar($followupAt) && (string) $followupAt !== '') {
            return Carbon::parse((string) $followupAt)->format('d M Y, h:i A');
        }

        return '-';
    }

    private function priority(Order $order, ?Carbon $nextFollowupAt): string
    {
        $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : (string) $order->payment_status;

        if ($payment === PaymentStatus::Pending->value || ($nextFollowupAt instanceof Carbon && $nextFollowupAt->isPast())) {
            return 'high';
        }

        if ($payment === PaymentStatus::Authorized->value) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * @param  LengthAwarePaginator<int, Order>  $orders
     * @return array<string, mixed>
     */
    private function pagination(LengthAwarePaginator $orders): array
    {
        return [
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'per_page' => $orders->perPage(),
            'total' => $orders->total(),
            'from' => $orders->firstItem(),
            'to' => $orders->lastItem(),
            'links' => $this->paginationLinks($orders),
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, Order>  $orders
     * @return list<array{url: string|null, label: string, active: bool}>
     */
    private function paginationLinks(LengthAwarePaginator $orders): array
    {
        $links = [[
            'url' => $orders->currentPage() > 1 ? request()->fullUrlWithQuery(['page' => $orders->currentPage() - 1]) : null,
            'label' => '&laquo; Previous',
            'active' => false,
        ]];

        for ($page = 1; $page <= $orders->lastPage(); $page++) {
            $links[] = [
                'url' => request()->fullUrlWithQuery(['page' => $page]),
                'label' => (string) $page,
                'active' => $page === $orders->currentPage(),
            ];
        }

        $links[] = [
            'url' => $orders->currentPage() < $orders->lastPage() ? request()->fullUrlWithQuery(['page' => $orders->currentPage() + 1]) : null,
            'label' => 'Next &raquo;',
            'active' => false,
        ];

        return $links;
    }
}
