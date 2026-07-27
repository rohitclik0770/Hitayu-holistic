<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordIvrCallActionRequest;
use App\Http\Requests\StoreIvrAgentRequest;
use App\Http\Requests\StoreManualIvrCallRequest;
use App\Http\Requests\UpdateIvrAvailabilityRequest;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\User;
use App\Services\IvrCallPageOptionsService;
use App\Services\IvrCallQueueFilterService;
use App\Services\IvrCallSearchSuggestionService;
use App\Services\IvrCallService;
use App\Services\ManualIvrCallService;
use App\Services\PayUPaymentVerificationService;
use App\Services\StaffDataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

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
            $queueSnapshot = $queueFilter->queueSnapshot($filters, $staffDataScope);
            $ongoingSnapshot = $queueFilter->ongoingSnapshot($filters, $staffDataScope);

            return response()->json([
                'summary' => $summary,
                'summary_html' => view('admin.ivr.partials.queue-summary-cards', ['summary' => $summary])->render(),
                'queue_snapshot' => $queueSnapshot,
                'ongoing_snapshot' => $ongoingSnapshot,
                'refresh_snapshot' => $queueFilter->refreshSnapshot($summary, $queueSnapshot, $ongoingSnapshot),
            ]);
        }

        // Fetch only the latest call per customer number so we don't list multiple rows
        // for the same phone number. Latest is based on call time, falling back to
        // created_at when the IVR provider did not send started_at.
        $baseQuery = $queueFilter->filteredCallsQuery($filters, $staffDataScope);

        $callsQuery = $baseQuery->with([
            'customer.orders.items.product',
            'customer.orders.items.productVariant',
            'customer.orders.payments',
            'customer.orders.paymentLinks',
            'customer.orders.assignee',
            'customer.orders.actions.user',
            'customer.orders.actions.paymentLink',
            'customer.addresses',
            'order.items.product',
            'order.items.productVariant',
            'order.shippingAddress',
            'order.paymentLinks',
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
        $workspaceSummary = $summary;
        $queueSnapshot = $queueFilter->queueSnapshot($filters, $staffDataScope);
        $ongoingSnapshot = $queueFilter->ongoingSnapshot($filters, $staffDataScope);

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
            'refreshSnapshot' => $queueFilter->refreshSnapshot($summary, $queueSnapshot, $ongoingSnapshot),
            'productCatalog' => $pageOptions->productCatalog(),
            'customerOptions' => $pageOptions->customerOptions(),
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

    public function storeManualCall(StoreManualIvrCallRequest $request, ManualIvrCallService $manualIvrCallService): RedirectResponse
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $call = $manualIvrCallService->create(Auth::user(), $request->validated());

        return redirect()
            ->route('ecommerce.calling-queue', ['status' => 'all'])
            ->with('success', 'Manual call created. Open Handle Call to create order, follow-up, payment link, COD, or shipment.')
            ->with('manual_call_id', $call->id);
    }

    public function recordAction(RecordIvrCallActionRequest $request, IvrCall $ivrCall, IvrCallService $ivrCallService, StaffDataScopeService $staffDataScope): RedirectResponse|JsonResponse
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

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
        } catch (InvalidArgumentException|RuntimeException $exception) {
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => ['amount' => [$exception->getMessage()]],
                ], 422);
            }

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

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function verifyPayuPayments(Request $request, PayUPaymentVerificationService $verificationService): RedirectResponse
    {
        abort_unless(user_can('orders.verify'), 403);

        $limit = is_numeric($request->input('limit')) ? (int) $request->input('limit') : null;
        $summary = $verificationService->verifyAll($limit);

        return back()->with($this->payuFlashType($summary), $this->payuSummaryMessage($summary));
    }

    public function verifyPayuPayment(Order $order, Request $request, PayUPaymentVerificationService $verificationService): RedirectResponse
    {
        abort_unless(user_can('orders.verify'), 403);

        $linkId = $request->input('link_id');
        $summary = $verificationService->verifyOrder($order, is_scalar($linkId) ? (string) $linkId : null);

        if ($summary['verified'] === 0) {
            return back()->with('warning', 'No PayU payment link with link_id was found for this order.');
        }

        return back()->with($this->payuFlashType($summary), $this->payuSummaryMessage($summary));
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

    public function callDetail(Request $request, IvrCall $ivrCall)
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $call = IvrCall::query()
            ->with([
                'customer.orders.items.product',
                'customer.orders.items.productVariant',
                'customer.orders.payments',
                'customer.orders.paymentLinks',
                'customer.orders.shippingAddress',
                'customer.orders.shipment.trackingEvents',
                'order.items.product',
                'order.items.productVariant',
                'order.payments',
                'order.paymentLinks',
                'assignee',
                'fallbackFrom',
                'actions.user',
                'actions.paymentLink',
                'order.shipment.trackingEvents',
            ])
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

    /**
     * @param  array<string, int>  $summary
     */
    private function payuFlashType(array $summary): string
    {
        if (($summary['paid'] ?? 0) > 0 || ($summary['already_settled'] ?? 0) > 0) {
            return 'success';
        }

        if (($summary['errors'] ?? 0) > 0 || ($summary['amount_mismatch'] ?? 0) > 0) {
            return 'error';
        }

        return 'warning';
    }

    /**
     * @param  array<string, int>  $summary
     */
    private function payuSummaryMessage(array $summary): string
    {
        return "PayU verification complete: {$summary['verified']} checked, {$summary['success']} success, {$summary['paid']} payment(s) settled, "
            ."{$summary['shiprocket_created']} Shiprocket handoff(s), {$summary['already_settled']} already settled, "
            ."{$summary['failed_or_pending']} failed/pending/not found, {$summary['amount_mismatch']} amount mismatch, {$summary['errors']} error(s).";
    }

    public function searchSuggestions(Request $request, IvrCallSearchSuggestionService $searchSuggestionService): JsonResponse
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        return response()->json(['results' => $searchSuggestionService->suggestions($request)]);
    }
}
