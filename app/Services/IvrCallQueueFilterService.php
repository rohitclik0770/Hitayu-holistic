<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Stringable;

class IvrCallQueueFilterService
{
    /**
     * @return array{status: string, assigned_to: string, date_from: string, date_to: string, search: string}
     */
    public function filters(Request $request): array
    {
        $status = $request->query('status', $request->route('status') ?? '');
        if ($status instanceof Stringable) {
            $status = $status->toString();
        }

        $status = (string) $status;
        $allowedStatuses = [
            '',
            'assigned_calls',
            'missed',
            'answered',
            'handled',
            'history',
            'paid_partially',
            'payment_pending',
            'payment_done',
            'pay_later',
            'payment_link_generated',
            'follow_up',
            'cancelled',
        ];

        return [
            'status' => in_array($status, $allowedStatuses, true) ? $status : '',
            'assigned_to' => $request->string('assigned_to')->toString(),
            'date_from' => $this->dateFilterValue($request->string('date_from')->toString()),
            'date_to' => $this->dateFilterValue($request->string('date_to')->toString()),
            'search' => trim($request->string('search')->toString()),
        ];
    }

    /**
     * @param  array{status: string, assigned_to: string, date_from: string, date_to: string, search?: string}  $filters
     * @return Builder<IvrCall>
     */
    public function filteredCallsQuery(array $filters, StaffDataScopeService $staffDataScope): Builder
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());
        $hasSearch = ($filters['search'] ?? '') !== '';

        return IvrCall::query()
            // Calls classified as support interactions belong exclusively in
            // Support Tickets, not in the sales IVR calling queue or its counts.
            ->whereDoesntHave('supportTicket')
            ->when(! $hasSearch && ! $staffDataScope->canViewAll(Auth::user()), fn (Builder $query): Builder => $query->whereIn('assigned_to', $visibleUserIds))
            ->when($filters['assigned_to'] !== '' && $visibleUserIds->contains((int) $filters['assigned_to']), fn (Builder $query): Builder => $query->where('assigned_to', (int) $filters['assigned_to']))
            ->when($filters['status'] === 'follow_up' && ($filters['date_from'] !== '' || $filters['date_to'] !== ''), fn (Builder $query): Builder => $this->applyFollowUpDateFilter($query, $filters))
            ->when($filters['status'] !== 'follow_up' && $filters['date_from'] !== '', fn (Builder $query): Builder => $query->whereDate('started_at', '>=', $filters['date_from']))
            ->when($filters['status'] !== 'follow_up' && $filters['date_to'] !== '', fn (Builder $query): Builder => $query->whereDate('started_at', '<=', $filters['date_to']))
            ->when($filters['status'] !== '', fn (Builder $query): Builder => $this->applyCallStatusFilter($query, $filters['status']))
            ->when(($filters['search'] ?? '') !== '', fn (Builder $query): Builder => $this->applySearchFilter($query, $filters['search']));
    }

    /**
     * @param  Builder<IvrCall>  $query
     * @param  array{status: string, assigned_to: string, date_from: string, date_to: string, search?: string}  $filters
     * @return Builder<IvrCall>
     */
    private function applyFollowUpDateFilter(Builder $query, array $filters): Builder
    {
        return $query->whereHas('actions', function (Builder $action) use ($filters): Builder {
            return $action
                ->where('action', 'follow_up')
                ->when($filters['date_from'] !== '', fn (Builder $query): Builder => $query->whereDate('followup_at', '>=', $filters['date_from']))
                ->when($filters['date_to'] !== '', fn (Builder $query): Builder => $query->whereDate('followup_at', '<=', $filters['date_to']));
        });
    }

    /**
     * @param  Builder<IvrCall>  $query
     * @return Builder<IvrCall>
     */
    public function applySearchFilter(Builder $query, string $term): Builder
    {
        $digits = preg_replace('/\D/', '', $term) ?? '';

        return $query->where(function (Builder $query) use ($term, $digits): Builder {
            $query->where('call_reference', 'like', "%{$term}%")
                ->orWhere('executive_number', 'like', "%{$term}%")
                ->orWhereHas('customer', fn (Builder $c): Builder => $c->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('alternate_phone', 'like', "%{$term}%"))
                ->orWhereHas('order', fn (Builder $o): Builder => $o->where('order_number', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn (Builder $c): Builder => $c->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('alternate_phone', 'like', "%{$term}%")));

            if ($digits !== '') {
                $query
                    ->orWhere('customer_number', 'like', "%{$digits}%")
                    ->orWhereHas('customer', fn (Builder $c): Builder => $c->where('phone', 'like', "%{$digits}%")
                        ->orWhere('alternate_phone', 'like', "%{$digits}%"))
                    ->orWhereHas('order.customer', fn (Builder $c): Builder => $c->where('phone', 'like', "%{$digits}%")
                        ->orWhere('alternate_phone', 'like', "%{$digits}%"));
            }

            return $query;
        });
    }

    /**
     * @param  Builder<IvrCall>  $query
     * @return Builder<IvrCall>
     */
    private function applyCallStatusFilter(Builder $query, string $status): Builder
    {
        return match ($status) {
            'assigned_calls' => $query->whereNotNull('assigned_to')->whereNull('handled_at'),
            'missed' => $query->whereIn('status', $this->missedCallStatuses()),
            'answered' => $query->whereIn('status', $this->answeredCallStatuses()),
            'payment_pending' => $query->whereHas('order', fn (Builder $order): Builder => $order->where('payment_status', PaymentStatus::Pending->value)),
            'payment_done' => $query->whereHas('order', fn (Builder $order): Builder => $order->whereIn('payment_status', [PaymentStatus::Paid->value, PaymentStatus::Authorized->value])),
            'paid_partially' => $query->whereHas('order', function (Builder $q): Builder {
                return $q->whereIn('payment_status', [PaymentStatus::Paid->value, PaymentStatus::Authorized->value])
                    ->whereRaw('(SELECT IFNULL(SUM(amount), 0) FROM payments WHERE payments.order_id = orders.id) < orders.grand_total');
            }),
            'pay_later' => $query->whereHas('actions', fn (Builder $action): Builder => $action->where('action', 'pay_later')),
            'payment_link_generated' => $query->whereHas('actions', fn (Builder $action): Builder => $action->whereIn('action', ['pay_now', 'partial_payment'])->whereNotNull('payment_link_id')),
            'follow_up' => $query->whereHas('actions', fn (Builder $action): Builder => $action->where('action', 'follow_up')),
            'cancelled' => $query->where(function (Builder $query): void {
                $query
                    ->whereHas('actions', fn (Builder $action): Builder => $action->where('action', 'cancel'))
                    ->orWhereHas('order', fn (Builder $order): Builder => $order->where('status', OrderStatus::Cancelled->value));
            }),
            'handled' => $query->whereNotNull('handled_at'),
            'history' => $query->where(function (Builder $query): Builder {
                return $query->whereNotNull('assigned_to')
                    ->orWhereNotNull('handled_at')
                    ->orWhereNotNull('ended_at')
                    ->orWhereIn('status', $this->terminalCallStatuses());
            }),
            default => $query,
        };
    }

    /**
     * @return list<string>
     */
    private function missedCallStatuses(): array
    {
        return IvrCall::missedStatuses();
    }

    /**
     * @return list<string>
     */
    private function answeredCallStatuses(): array
    {
        return IvrCall::answeredStatuses();
    }

    /**
     * @return list<string>
     */
    private function terminalCallStatuses(): array
    {
        return [...$this->missedCallStatuses(), ...$this->answeredCallStatuses()];
    }

    /**
     * @param  array{status: string, assigned_to: string, date_from: string, date_to: string, search?: string}  $filters
     * @param  Collection<int, int>  $executiveUserIds
     * @return array<string, int>
     */
    public function queueSummary(array $filters, StaffDataScopeService $staffDataScope, Collection $executiveUserIds): array
    {
        // Each card represents its own status bucket, so the summary must ignore the
        // currently selected status filter (it would otherwise intersect with every
        // bucket and make most cards read 0) while still respecting executive/date filters.
        $calls = $this->filteredCallsQuery(['status' => ''] + $filters, $staffDataScope);
        $followUpCalls = $this->filteredCallsQuery(array_merge($filters, ['status' => 'follow_up']), $staffDataScope);
        $actionCount = fn (array|string $actions): int => (clone $calls)
            ->whereHas('actions', fn (Builder $action): Builder => $action->whereIn('action', (array) $actions))
            ->count();

        return [
            'assigned_calls' => (clone $calls)->whereNotNull('assigned_to')->whereNull('handled_at')->count(),
            'missed' => (clone $calls)->whereIn('status', $this->missedCallStatuses())->count(),
            'answered' => (clone $calls)->whereIn('status', $this->answeredCallStatuses())->count(),
            'handled' => (clone $calls)->whereNotNull('handled_at')->count(),
            'history' => (clone $calls)->where(function (Builder $query): void {
                $query->whereNotNull('assigned_to')
                    ->orWhereNotNull('handled_at')
                    ->orWhereNotNull('ended_at')
                    ->orWhereIn('status', $this->terminalCallStatuses());
            })->count(),
            'not_handled' => (clone $calls)->whereNotNull('assigned_to')->whereNull('handled_at')->count(),
            'payment_pending' => (clone $calls)->whereHas('order', fn (Builder $order): Builder => $order->where('payment_status', PaymentStatus::Pending->value))->count(),
            'pay_later' => $actionCount('pay_later'),
            'paid_partially' => (clone $calls)->whereHas('order', fn (Builder $q): Builder => $q->whereIn('payment_status', [PaymentStatus::Paid->value, PaymentStatus::Authorized->value])
                ->whereRaw('(SELECT IFNULL(SUM(amount), 0) FROM payments WHERE payments.order_id = orders.id) < orders.grand_total')
            )->count(),
            'payment_link_generated' => (clone $calls)->whereHas('actions', fn (Builder $action): Builder => $action->whereIn('action', ['pay_now', 'partial_payment'])->whereNotNull('payment_link_id'))->count(),
            'follow_up' => (clone $followUpCalls)->count(),
            'cancelled' => (clone $calls)->where(function (Builder $query): void {
                $query
                    ->whereHas('actions', fn (Builder $action): Builder => $action->where('action', 'cancel'))
                    ->orWhereHas('order', fn (Builder $order): Builder => $order->where('status', OrderStatus::Cancelled->value));
            })->count(),
            'available_executives' => IvrAgentProfile::query()
                ->whereIn('user_id', $executiveUserIds)
                ->when($filters['assigned_to'] !== '', fn (Builder $query): Builder => $query->where('user_id', (int) $filters['assigned_to']))
                ->where('is_available', true)
                ->count(),
        ];
    }

    /**
     * @param  array{status: string, assigned_to: string, date_from: string, date_to: string, search?: string}  $filters
     * @return array{status: string, assigned_to: string, date_from: string, date_to: string, search?: string}
     */
    public function withoutDateFilters(array $filters): array
    {
        return array_merge($filters, [
            'date_from' => '',
            'date_to' => '',
        ]);
    }

    /**
     * @param  array{status: string, assigned_to: string, date_from: string, date_to: string, search?: string}  $filters
     * @return array{total_calls: int, latest_id: int, latest_call_at: string, latest_updated_at: string}
     */
    public function queueSnapshot(array $filters, StaffDataScopeService $staffDataScope): array
    {
        /** @var object{total_calls: int|string|null, latest_id: int|string|null, latest_call_at: string|null, latest_updated_at: string|null}|null $state */
        $state = (clone $this->filteredCallsQuery($filters, $staffDataScope))
            ->selectRaw('COUNT(*) as total_calls')
            ->selectRaw('MAX(id) as latest_id')
            ->selectRaw('MAX(COALESCE(started_at, created_at)) as latest_call_at')
            ->selectRaw('MAX(COALESCE(updated_at, created_at)) as latest_updated_at')
            ->toBase()
            ->first();

        return [
            'total_calls' => (int) ($state->total_calls ?? 0),
            'latest_id' => (int) ($state->latest_id ?? 0),
            'latest_call_at' => (string) ($state->latest_call_at ?? ''),
            'latest_updated_at' => (string) ($state->latest_updated_at ?? ''),
        ];
    }

    /**
     * @param  array<string, int>  $summary
     * @param  array{total_calls: int, latest_id: int, latest_call_at: string, latest_updated_at: string}  $queueSnapshot
     * @param  array{ongoing_calls: int, latest_ongoing_id: int, latest_ongoing_updated_at: string}|null  $ongoingSnapshot
     */
    public function refreshSnapshot(array $summary, array $queueSnapshot, ?array $ongoingSnapshot = null): string
    {
        return md5(json_encode([
            'summary' => $summary,
            'queue' => $queueSnapshot,
            'ongoing' => $ongoingSnapshot,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array{status: string, assigned_to: string, date_from: string, date_to: string, search?: string}  $filters
     * @return array{ongoing_calls: int, latest_ongoing_id: int, latest_ongoing_updated_at: string}
     */
    public function ongoingSnapshot(array $filters, StaffDataScopeService $staffDataScope): array
    {
        /** @var object{ongoing_calls: int|string|null, latest_ongoing_id: int|string|null, latest_ongoing_updated_at: string|null}|null $state */
        $state = (clone $this->filteredCallsQuery(['status' => ''] + $filters, $staffDataScope))
            ->whereIn('status', $this->answeredCallStatuses())
            ->whereNull('ended_at')
            ->selectRaw('COUNT(*) as ongoing_calls')
            ->selectRaw('MAX(id) as latest_ongoing_id')
            ->selectRaw('MAX(COALESCE(updated_at, created_at)) as latest_ongoing_updated_at')
            ->toBase()
            ->first();

        return [
            'ongoing_calls' => (int) ($state->ongoing_calls ?? 0),
            'latest_ongoing_id' => (int) ($state->latest_ongoing_id ?? 0),
            'latest_ongoing_updated_at' => (string) ($state->latest_ongoing_updated_at ?? ''),
        ];
    }

    private function dateFilterValue(string $value): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        return $value;
    }
}
