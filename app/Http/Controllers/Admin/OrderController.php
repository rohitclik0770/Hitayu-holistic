<?php

namespace App\Http\Controllers\Admin;

use App\DTOs\OrderFilterData;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignOrderRequest;
use App\Http\Requests\OrderPartialPaymentRequest;
use App\Http\Requests\OrderRemarksRequest;
use App\Models\Order;
use App\Services\OrderActionService;
use App\Services\OrderDataTableService;
use App\Services\OrderReadService;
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
        $orderActionService->convert($order, $request->remarks('Customer confirmed checkout/order.'));

        return back()->with('success', 'Order converted successfully.');
    }

    public function payNow(Order $order, OrderRemarksRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);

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
        $orderActionService->payLater($order, $request->remarks('Customer confirmed order and will pay later.'));

        return back()->with('success', 'Order converted as Pay Later.');
    }

    public function payPartial(Order $order, OrderPartialPaymentRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);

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
        $orderActionService->reject($order, $request->remarks('Rejected by customer.'));

        return back()->with('success', 'Order rejected with customer remarks.');
    }

    public function callCustomer(Order $order, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);

        try {
            $call = $orderActionService->queueIvrCall($order);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'IVR call queued for '.$call->assignee?->name.'.');
    }

    public function assign(Order $order, AssignOrderRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);

        try {
            $assignee = $orderActionService->assign($order, $request->assignedTo(), $request->remarks());
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Order assigned to '.$assignee->name.'.');
    }
}
