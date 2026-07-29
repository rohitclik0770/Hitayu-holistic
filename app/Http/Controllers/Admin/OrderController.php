<?php

namespace App\Http\Controllers\Admin;

use App\DTOs\OrderFilterData;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignOrderRequest;
use App\Http\Requests\OrderPartialPaymentRequest;
use App\Http\Requests\OrderRemarksRequest;
use App\Http\Requests\PayURefundRequest;
use App\Models\Order;
use App\Services\OrderActionService;
use App\Services\OrderDataTableService;
use App\Services\OrderReadService;
use App\Services\PayURefundService;
use App\Services\StaffDataScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function index(Request $request, OrderReadService $orderReadService, OrderDataTableService $orderDataTableService): View|JsonResponse
    {
        $this->authorize('viewAny', Order::class);
        $filters = OrderFilterData::fromRequest($request);

        if ($request->ajax()) {
            return $orderDataTableService->response($filters);
        }

        return view('crm.orders.index', $orderReadService->indexData($filters));
    }

    public function segment(Request $request, string $segment, OrderReadService $orderReadService, OrderDataTableService $orderDataTableService): View|JsonResponse
    {
        $this->authorize('viewAny', Order::class);
        $filters = OrderFilterData::fromRequest($request, $segment);

        if ($request->ajax()) {
            return $orderDataTableService->response($filters);
        }

        return view('crm.orders.index', $orderReadService->indexData($filters));
    }

    public function show(Order $order, OrderReadService $orderReadService): View
    {
        $this->authorize('view', $order);

        return view('crm.orders.show', [
            'order' => $orderReadService->detail($order),
        ]);
    }

    public function convert(Order $order, OrderRemarksRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.verify'), 403);
        $orderActionService->convert($order, $request->remarks('Customer confirmed checkout/order.'));

        return back()->with('success', 'Order converted successfully.');
    }

    public function payNow(Order $order, OrderRemarksRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.verify'), 403);

        try {
            $paymentLink = $orderActionService->payNow($order, $request->remarks('Pay Now requested by staff.'));
        } catch (InvalidArgumentException $exception) {
            return back()->with('warning', $exception->getMessage());
        }

        return back()->with('success', 'Pay Now link is ready: '.$paymentLink->url);
    }

    public function payLater(Order $order, OrderRemarksRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.verify'), 403);
        $orderActionService->payLater($order, $request->remarks('Customer confirmed order and will pay later.'));

        return back()->with('success', 'Order converted as Pay Later.');
    }

    public function payPartial(Order $order, OrderPartialPaymentRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.verify'), 403);

        try {
            $transaction = $orderActionService->payPartial($order, $request->amount(), $request->remarks('Customer confirmed order with partial payment.'));
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Partial payment recorded: '.($transaction->currency ?: 'INR').' '.number_format((float) $transaction->amount, 2).'. Shipment handoff created.');
    }

    public function reject(Order $order, OrderRemarksRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.verify'), 403);
        $orderActionService->reject($order, $request->remarks('Rejected by customer.'));

        return back()->with('success', 'Order rejected with customer remarks.');
    }

    public function callCustomer(Order $order, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.verify'), 403);

        try {
            $call = $orderActionService->queueIvrCall($order);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'IVR call assigned to '.$call->assignee?->name.'.');
    }

    public function pushShiprocket(Order $order, OrderRemarksRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('shipments.manage'), 403);

        $updated = $orderActionService->pushToShiprocket($order, $request->remarks('Order reviewed and pushed to Shiprocket.'));
        $shipment = $updated->shipment ?: $updated->loadMissing('shipment')->shipment;

        if ($shipment?->shiprocket_order_id || $shipment?->shipment_id) {
            return back()->with('success', 'Order pushed to Shiprocket successfully.');
        }

        if ($shipment?->sync_error) {
            return back()->with('warning', 'Shiprocket handoff was saved but API push failed: '.$shipment->sync_error);
        }

        return back()->with('warning', 'Shipment placeholder created. Enable Shiprocket order creation settings and credentials to push it live.');
    }

    public function refundPayu(Order $order, PayURefundRequest $request, PayURefundService $refundService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('payments.refund'), 403);

        try {
            $refund = $refundService->createRefund(
                $order,
                $request->amount(),
                $request->confirmation(),
                $request->remarks('Refund due after order revision.'),
            );
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage())->withInput();
        }

        $providerReference = $refund->provider_refund_id ? ' PayU request: '.$refund->provider_refund_id.'.' : '';

        return back()->with('success', 'PayU refund queued for INR '.number_format((float) $refund->amount, 2).'.'.$providerReference);
    }

    public function assign(Order $order, AssignOrderRequest $request, OrderActionService $orderActionService, StaffDataScopeService $staffDataScope): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can(['orders.assign', 'orders.verify']), 403);
        abort_unless($staffDataScope->visibleUserIds($request->user())->contains($request->assignedTo()), 403);

        try {
            $assignee = $orderActionService->assign($order, $request->assignedTo(), $request->remarks());
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Order assigned to '.$assignee->name.'.');
    }
}
