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
            'queue_calls',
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

        if ($status === '' && $request->routeIs('ecommerce.calling-queue')) {
            $status = 'queue_calls';
        }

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

        return IvrCall::query()
            ->when(! $staffDataScope->canViewAll(Auth::user()), fn (Builder $query): Builder => $query->whereIn('assigned_to', $visibleUserIds))
            ->when($filters['assigned_to'] !== '' && $visibleUserIds->contains((int) $filters['assigned_to']), fn (Builder $query): Builder => $query->where('assigned_to', (int) $filters['assigned_to']))
            ->when($filters['date_from'] !== '', fn (Builder $query): Builder => $query->whereDate('started_at', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query): Builder => $query->whereDate('started_at', '<=', $filters['date_to']))
            ->when($filters['status'] !== '', fn (Builder $query): Builder => $this->applyCallStatusFilter($query, $filters['status']))
            ->when(($filters['search'] ?? '') !== '', fn (Builder $query): Builder => $this->applySearchFilter($query, $filters['search']));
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
                    ->orWhere('email', 'like', "%{$term}%"))
                ->orWhereHas('order', fn (Builder $o): Builder => $o->where('order_number', 'like', "%{$term}%"));

            if ($digits !== '') {
                $query->orWhere('customer_number', 'like', "%{$digits}%");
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
            // Queue calls: not yet assigned to any executive in the CRM and still live
            // (no end time and no terminal provider status yet). Once a call is picked
            // up by an executive, ends, or reaches a terminal status, it belongs in
            // history instead — never both.
            'queue_calls' => $query->whereNull('assigned_to')
                ->whereNull('handled_at')
                ->whereNull('ended_at')
                ->whereNotIn('status', $this->terminalCallStatuses()),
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
            // History is the complement of queue_calls: every call is either still
            // waiting unassigned in the live queue, or it belongs in history (assigned,
            // handled, ended, or reached a terminal provider status). A call is never in
            // both buckets at once, and reference number keeps repeat webhook events tied
            // to the same row so it moves cleanly from one bucket to the other.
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
        return ['missed', 'no-answer', 'busy', 'failed'];
    }

    /**
     * @return list<string>
     */
    private function answeredCallStatuses(): array
    {
        return ['answered', 'completed', 'connected'];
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
        $actionCount = fn (array|string $actions): int => (clone $calls)
            ->whereHas('actions', fn (Builder $action): Builder => $action->whereIn('action', (array) $actions))
            ->count();

        return [
            'queue_calls' => (clone $calls)->whereNull('assigned_to')->whereNull('handled_at')->whereNull('ended_at')->whereNotIn('status', $this->terminalCallStatuses())->count(),
            'assigned_calls' => (clone $calls)->whereNotNull('assigned_to')->whereNull('handled_at')->count(),
            'missed' => (clone $calls)->whereIn('status', $this->missedCallStatuses())->count(),
            'answered' => (clone $calls)->whereIn('status', $this->answeredCallStatuses())->count(),
            'handled' => (clone $calls)->whereNotNull('handled_at')->count(),
            'not_handled' => (clone $calls)->whereNotNull('assigned_to')->whereNull('handled_at')->count(),
            'payment_pending' => (clone $calls)->whereHas('order', fn (Builder $order): Builder => $order->where('payment_status', PaymentStatus::Pending->value))->count(),
            'pay_later' => $actionCount('pay_later'),
            'paid_partially' => (clone $calls)->whereHas('order', fn (Builder $q): Builder => $q->whereIn('payment_status', [PaymentStatus::Paid->value, PaymentStatus::Authorized->value])
                ->whereRaw('(SELECT IFNULL(SUM(amount), 0) FROM payments WHERE payments.order_id = orders.id) < orders.grand_total')
            )->count(),
            'payment_link_generated' => (clone $calls)->whereHas('actions', fn (Builder $action): Builder => $action->whereIn('action', ['pay_now', 'partial_payment'])->whereNotNull('payment_link_id'))->count(),
            'follow_up' => $actionCount('follow_up'),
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

    private function dateFilterValue(string $value): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        return $value;
    }
}
