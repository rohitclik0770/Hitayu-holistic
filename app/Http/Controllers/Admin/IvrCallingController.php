<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordIvrCallActionRequest;
use App\Http\Requests\StoreIvrAgentRequest;
use App\Http\Requests\UpdateIvrAvailabilityRequest;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\User;
use App\Services\IvrCallPageOptionsService;
use App\Services\IvrCallQueueFilterService;
use App\Services\IvrCallService;
use App\Services\StaffDataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;

class IvrCallingController extends Controller
{
    public function index(Request $request, StaffDataScopeService $staffDataScope, IvrCallPageOptionsService $pageOptions, IvrCallQueueFilterService $queueFilter): View|JsonResponse
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $executiveUsers = $this->ivrStaffUsers($staffDataScope);
        $filters = $queueFilter->filters($request);

        // Polling for live updates only needs the summary counts, not the full
        // (relation-heavy) call list, so short-circuit here to keep each poll cheap.
        if ($request->ajax()) {
            $summary = $queueFilter->queueSummary($filters, $staffDataScope, $executiveUsers->pluck('id'));
            $queueSnapshot = $this->queueSnapshot($queueFilter, $filters, $staffDataScope);

            return response()->json([
                'summary' => $summary,
                'summary_html' => view('admin.ivr.partials.queue-summary-cards', ['summary' => $summary])->render(),
                'queue_snapshot' => $queueSnapshot,
                'refresh_snapshot' => $this->refreshSnapshot($summary, $queueSnapshot),
            ]);
        }

        // Fetch only the latest call per customer number so we don't list multiple rows
        // for the same phone number. Latest is based on call time, falling back to
        // created_at when the IVR provider did not send started_at.
        $baseQuery = $queueFilter->filteredCallsQuery($filters, $staffDataScope);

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
            $latestIds = (clone $baseQuery)
                ->orderByRaw('COALESCE(started_at, created_at) DESC')
                ->orderByDesc('id')
                ->get(['id', 'customer_number'])
                ->unique(function (IvrCall $call): string {
                    $normalized = preg_replace('/\D/', '', (string) $call->customer_number) ?? '';
                    $last10 = substr($normalized, -10);

                    return $last10 !== '' ? $last10 : 'call-'.$call->id;
                })
                ->pluck('id')
                ->all();

            $callsQuery->whereIn('id', $latestIds ?: ['0']);
        }

        $calls = $callsQuery
            ->orderByRaw('COALESCE(started_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $summary = $queueFilter->queueSummary($filters, $staffDataScope, $executiveUsers->pluck('id'));
        $workspaceSummary = $queueFilter->queueSummary($this->withoutDateFilters($filters), $staffDataScope, $executiveUsers->pluck('id'));
        if ($filters['status'] === 'follow_up' && ($filters['date_from'] !== '' || $filters['date_to'] !== '')) {
            $workspaceSummary['follow_up'] = $summary['follow_up'] ?? 0;
        }
        $queueSnapshot = $this->queueSnapshot($queueFilter, $filters, $staffDataScope);

        return view('admin.ivr.index', [
            'calls' => $calls,
            'agents' => IvrAgentProfile::query()
                ->with('user')
                ->whereIn('user_id', $executiveUsers->pluck('id'))
                ->orderBy('priority')
                ->get(),
            'users' => $executiveUsers,
            'summary' => $summary,
            'workspaceSummary' => $workspaceSummary,
            'refreshSnapshot' => $this->refreshSnapshot($summary, $queueSnapshot),
            'productCatalog' => $pageOptions->productCatalog(),
            'customerOptions' => $pageOptions->customerOptions($staffDataScope),
            'filters' => $filters,
        ]);
    }

    public function storeAgent(StoreIvrAgentRequest $request): RedirectResponse
    {
        abort_unless(user_can(['ivr.agents.manage', 'users.permissions']), 403);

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

    public function toggleAvailability(UpdateIvrAvailabilityRequest $request, IvrCallService $ivrCallService): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        $profile = $ivrCallService->setAgentAvailability(Auth::user(), (bool) $data['is_available'], $data['executive_number'] ?? null);

        if ($request->wantsJson()) {
            return response()->json([
                'is_available' => $profile->is_available,
                'executive_number' => $profile->executive_number,
            ]);
        }

        return back()->with('success', 'Your IVR availability has been updated.');
    }

    public function recordAction(RecordIvrCallActionRequest $request, IvrCall $ivrCall, IvrCallService $ivrCallService, StaffDataScopeService $staffDataScope): RedirectResponse
    {
        abort_unless($staffDataScope->canViewAll(Auth::user()) || $staffDataScope->visibleUserIds(Auth::user())->contains((int) $ivrCall->assigned_to), 403);

        $data = $request->validated();
        $permission = match ($data['action']) {
            'pay_now', 'partial_payment', 'pay_later' => 'orders.verify',
            'follow_up', 'cancel_follow_up' => 'leads.followups.manage',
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
            'follow_up_cancelled' => 'Follow-up cancelled successfully.',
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

    private function withoutDateFilters(array $filters): array
    {
        return array_merge($filters, [
            'date_from' => '',
            'date_to' => '',
        ]);
    }

    private function queueSnapshot(IvrCallQueueFilterService $queueFilter, array $filters, StaffDataScopeService $staffDataScope): array
    {
        $state = (clone $queueFilter->filteredCallsQuery($filters, $staffDataScope))
            ->selectRaw('COUNT(*) as total_calls')
            ->selectRaw('MAX(id) as latest_id')
            ->selectRaw('MAX(COALESCE(started_at, created_at)) as latest_call_at')
            ->selectRaw('MAX(COALESCE(updated_at, created_at)) as latest_updated_at')
            ->first();

        return [
            'total_calls' => (int) ($state?->total_calls ?? 0),
            'latest_id' => (int) ($state?->latest_id ?? 0),
            'latest_call_at' => (string) ($state?->latest_call_at ?? ''),
            'latest_updated_at' => (string) ($state?->latest_updated_at ?? ''),
        ];
    }

    private function refreshSnapshot(array $summary, array $queueSnapshot): string
    {
        return md5(json_encode([
            'summary' => $summary,
            'queue' => $queueSnapshot,
        ], JSON_THROW_ON_ERROR));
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

    public function searchSuggestions(Request $request, StaffDataScopeService $staffDataScope, IvrCallQueueFilterService $queueFilter): JsonResponse
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $filters = $queueFilter->filters($request);
        unset($filters['search']);

        $calls = $queueFilter->filteredCallsQuery(['status' => ''] + $filters, $staffDataScope)
            ->with('customer', 'order')
            ->tap(fn (Builder $query): Builder => $queueFilter->applySearchFilter($query, $term))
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
