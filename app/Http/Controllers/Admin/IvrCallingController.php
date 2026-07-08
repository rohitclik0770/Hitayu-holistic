<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordIvrCallActionRequest;
use App\Http\Requests\StoreIvrAgentRequest;
use App\Http\Requests\UpdateIvrAvailabilityRequest;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\User;
use App\Services\IvrCallPageOptionsService;
use App\Services\IvrCallService;
use App\Services\StaffDataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Stringable;
use Illuminate\View\View;
use InvalidArgumentException;

class IvrCallingController extends Controller
{
    public function index(Request $request, StaffDataScopeService $staffDataScope, IvrCallPageOptionsService $pageOptions): View|JsonResponse
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $executiveUsers = $this->ivrStaffUsers($staffDataScope);
        $filters = $this->filters($request);

        // Polling for live updates only needs the summary counts, not the full
        // (relation-heavy) call list, so short-circuit here to keep each poll cheap.
        if ($request->ajax()) {
            $summary = $this->queueSummary($filters, $staffDataScope, $executiveUsers->pluck('id'));

            return response()->json([
                'summary' => $summary,
                'summary_html' => view('admin.ivr.partials.queue-summary-cards', ['summary' => $summary])->render(),
            ]);
        }

        // Fetch only the latest call per customer number so we don't list multiple rows
        // for the same phone number. We first compute the latest ids per customer_number
        // using the filtered base query, then load those calls with relations.
        $baseQuery = $this->filteredCallsQuery($filters, $staffDataScope);

        $callsQuery = $baseQuery->with([
            'customer.orders.items',
            'customer.orders.assignee',
            'customer.orders.actions.user',
            'customer.orders.actions.paymentLink',
            'customer.addresses',
            'order.items.product',
            'order.items.productVariant',
            'order.shippingAddress',
            'assignee',
            'fallbackFrom',
            'actions.paymentLink',
            'actions.user',
        ]);

        if ($filters['status'] !== 'handled') {
            // Normalize phone formatting by removing +, spaces and dashes, then
            // group by the last 10 digits so different formats of the same number
            // are treated as the same customer number.
            $phoneExpr = "SUBSTR(REPLACE(REPLACE(REPLACE(COALESCE(customer_number, ''), '+', ''), '-', ''), ' ', ''), -10)";

            $latestIds = (clone $baseQuery)
                ->selectRaw('MAX(id) as id')
                ->groupBy(DB::raw($phoneExpr))
                ->pluck('id')
                ->all();

            $callsQuery->whereIn('id', $latestIds ?: ['0']);
        }

        $calls = $callsQuery
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.ivr.index', [
            'calls' => $calls,
            'agents' => IvrAgentProfile::query()
                ->with('user')
                ->whereIn('user_id', $executiveUsers->pluck('id'))
                ->orderBy('priority')
                ->get(),
            'users' => $executiveUsers,
            'summary' => $this->queueSummary($filters, $staffDataScope, $executiveUsers->pluck('id')),
            'productCatalog' => $pageOptions->productCatalog(),
            'customerOptions' => $pageOptions->customerOptions($staffDataScope),
            'filters' => $filters,
        ]);
    }

    /**
     * @return array{status: string, assigned_to: string, date_from: string, date_to: string, search: string}
     */
    private function filters(Request $request): array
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
    private function filteredCallsQuery(array $filters, StaffDataScopeService $staffDataScope): Builder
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
    private function applySearchFilter(Builder $query, string $term): Builder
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
     * @param  Collection<int, int>  $executiveUserIds
     * @return array<string, int>
     */
    private function queueSummary(array $filters, StaffDataScopeService $staffDataScope, Collection $executiveUserIds): array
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

    public function storeAgent(StoreIvrAgentRequest $request): RedirectResponse
    {
        abort_unless(user_can('users.permissions'), 403);

        $data = $request->validated();

        IvrAgentProfile::updateOrCreate(
            ['user_id' => $data['user_id']],
            [
                'executive_number' => $data['executive_number'] ?? null,
                'priority' => $data['priority'],
                'max_open_calls' => $data['max_open_calls'],
                'is_available' => (bool) ($data['is_available'] ?? false),
            ],
        );

        return back()->with('success', 'IVR executive updated successfully.');
    }

    public function toggleAvailability(UpdateIvrAvailabilityRequest $request, IvrCallService $ivrCallService): RedirectResponse
    {
        $data = $request->validated();

        $ivrCallService->setAgentAvailability(Auth::user(), (bool) $data['is_available'], $data['executive_number'] ?? null);

        return back()->with('success', 'Your IVR availability has been updated.');
    }

    public function recordAction(RecordIvrCallActionRequest $request, IvrCall $ivrCall, IvrCallService $ivrCallService, StaffDataScopeService $staffDataScope): RedirectResponse
    {
        abort_unless($staffDataScope->canViewAll(Auth::user()) || $staffDataScope->visibleUserIds(Auth::user())->contains((int) $ivrCall->assigned_to), 403);

        $data = $request->validated();
        $permission = match ($data['action']) {
            'pay_now', 'partial_payment', 'pay_later' => 'orders.verify',
            'follow_up' => 'leads.followups.manage',
            'cancel' => 'leads.cancel',
            default => 'leads.edit',
        };
        abort_unless(user_can($permission), 403);

        try {
            $action = $ivrCallService->recordAction($ivrCall, Auth::user(), $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['amount' => $exception->getMessage()])->withInput();
        }
        $message = match ($action->action) {
            'pay_now' => 'PayU payment link generated for full payment.',
            'partial_payment' => 'PayU partial payment link generated.',
            'pay_later' => 'Order marked as pay later.',
            'follow_up' => 'Follow-up saved successfully.',
            'cancel' => 'Cancellation remarks saved successfully.',
            default => 'Call action saved successfully.',
        };

        return back()->with('success', $message);
    }

    private function ivrStaffUsers(StaffDataScopeService $staffDataScope)
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        return User::query()
            ->whereIn('id', $visibleUserIds)
            ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery->where('name', 'ivr_staff'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    private function dateFilterValue(string $value): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        return $value;
    }

    public function callDetail(Request $request, IvrCall $ivrCall)
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $call = IvrCall::query()
            ->with(['customer', 'order.items.product', 'order.items.productVariant', 'assignee', 'fallbackFrom', 'actions.user', 'order.shipment.trackingEvents'])
            ->findOrFail($ivrCall->id);

        $callHistory = $this->customerCallHistory($call);

        if ($request->ajax() || $request->wantsJson()) {
            $html = view('admin.ivr.partials.call-detail', ['call' => $call, 'callHistory' => $callHistory])->render();

            return response()->json(['html' => $html]);
        }

        return view('admin.ivr.detail', ['call' => $call, 'callHistory' => $callHistory]);
    }

    /**
     * @return Collection<int, IvrCall>
     */
    private function customerCallHistory(IvrCall $call): Collection
    {
        if (! $call->customer_number) {
            return collect();
        }

        // Match calls by the last 10 digits of the customer number so different
        // formats (+91, spaces, dashes) of the same number are treated as one customer.
        $normalized = preg_replace('/\D/', '', $call->customer_number) ?? '';
        $last10 = substr($normalized, -10);

        if ($last10 === '') {
            return collect();
        }

        $phoneExpr = "SUBSTR(REPLACE(REPLACE(REPLACE(COALESCE(customer_number, ''), '+', ''), '-', ''), ' ', ''), -10)";

        return IvrCall::query()
            ->with(['assignee'])
            ->whereRaw("{$phoneExpr} = ?", [$last10])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get();
    }

    public function searchSuggestions(Request $request, StaffDataScopeService $staffDataScope): JsonResponse
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $filters = $this->filters($request);
        unset($filters['search']);

        $calls = $this->filteredCallsQuery(['status' => ''] + $filters, $staffDataScope)
            ->with('customer', 'order')
            ->tap(fn (Builder $query): Builder => $this->applySearchFilter($query, $term))
            ->orderByDesc('started_at')
            ->limit(30)
            ->get();

        $seen = [];
        $results = [];

        foreach ($calls as $call) {
            $key = $call->customer_number ?: 'call-'.$call->id;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $results[] = [
                'name' => $call->customer?->name ?: 'Unknown customer',
                'phone' => $call->customer_number,
                'order' => $call->order?->order_number,
                'reference' => $call->call_reference,
                'value' => $call->customer_number ?: (string) $call->call_reference,
            ];

            if (count($results) >= 8) {
                break;
            }
        }

        return response()->json(['results' => $results]);
    }
}
