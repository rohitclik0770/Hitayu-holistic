<?php

namespace App\Http\Controllers\Admin;

use App\DTOs\OrderFilterData;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignOrderRequest;
use App\Http\Requests\OrderPartialPaymentRequest;
use App\Http\Requests\OrderRemarksRequest;
use App\Http\Requests\PayURefundRequest;
use App\Http\Requests\UpdateOrderRequest;
use App\Models\Order;
use App\Models\Product;
use App\Services\IntegrationSettingsService;
use App\Services\OrderActionService;
use App\Services\OrderCommercialRulesService;
use App\Services\OrderDataTableService;
use App\Services\OrderEditService;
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

    public function edit(Order $order): View
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.edit'), 403);

        return view('crm.orders.edit', [
            'order' => $order->load(['customer', 'shippingAddress', 'items.product', 'items.productVariant', 'shipment', 'paymentLinks' => fn ($query) => $query->latest('id')]),
            'products' => Product::query()
                ->with('variants')
                ->where('status', 'active')
                ->orderBy('name')
                ->get(),
            'commercialRules' => [
                'partialFullPaymentThreshold' => OrderCommercialRulesService::PARTIAL_PAYMENT_FULL_PAYMENT_THRESHOLD,
                'partialMinimumBelow4000Percent' => (float) app(IntegrationSettingsService::class)->value('order_commercials', 'partial_payment_minimum_below_4000_percent', '0'),
                'discountBelow4000Percent' => (float) app(IntegrationSettingsService::class)->value('order_commercials', 'discount_below_4000_percent', '0'),
                'discountAbove4000Percent' => (float) app(IntegrationSettingsService::class)->value('order_commercials', 'discount_above_4000_percent', '0'),
            ],
            'shopifyOrderEditSyncEnabled' => app(IntegrationSettingsService::class)->enabled(
                'shopify',
                'order_edit_sync_enabled',
                (bool) config('services.shopify.order_edit_sync_enabled', false),
            ),
        ]);
    }

    public function update(Order $order, UpdateOrderRequest $request, OrderEditService $orderEditService): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.edit'), 403);

        try {
            $updated = $orderEditService->update($order, $request->orderData());
        } catch (InvalidArgumentException $exception) {
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => ['payment_amount' => [$exception->getMessage()]],
                ], 422);
            }

            return back()->with('error', $exception->getMessage())->withInput();
        }

        $paymentAction = (string) $request->input('payment_action', 'save_only');
        $message = match ($paymentAction) {
            'pay_now' => 'Order updated and full payment link generated.',
            'partial_payment' => 'Order updated and partial payment link generated.',
            'pay_later' => 'Order updated as COD / Pay Later.',
            default => 'Order updated successfully.',
        };

        if ($request->wantsJson()) {
            $latestPaymentLink = $updated->paymentLinks()->latest('id')->first();

            return response()->json([
                'success' => true,
                'message' => $message,
                'paymentLink' => $latestPaymentLink ? [
                    'reference' => $latestPaymentLink->providerReference(),
                    'amount' => (float) $latestPaymentLink->amount,
                    'currency' => $updated->currency ?: 'INR',
                    'statusLabel' => $latestPaymentLink->statusLabel(),
                    'statusClass' => $latestPaymentLink->statusClass(),
                    'statusText' => str($latestPaymentLink->effectiveStatus())->title()->toString(),
                    'url' => $latestPaymentLink->url,
                    'canOpen' => $latestPaymentLink->canOpenForPayment(),
                    'generatedAt' => $latestPaymentLink->created_at?->format('d M Y h:i A'),
                ] : null,
            ]);
        }

        return redirect()->route('orders.show', $updated)->with('success', $message);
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
            $paymentLink = $orderActionService->payPartial($order, $request->amount(), $request->remarks('Customer requested partial payment link.'));
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Partial payment link sent: '.($order->currency ?: 'INR').' '.number_format((float) $paymentLink->amount, 2).'.');
    }

    public function resendPaymentLink(Order $order, Request $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.verify'), 403);

        try {
            $paymentLink = $orderActionService->resendPaymentLink(
                $order,
                $request->filled('payment_link_id') && is_numeric($request->input('payment_link_id')) ? (int) $request->input('payment_link_id') : null,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Payment link resent: '.($order->currency ?: 'INR').' '.number_format((float) $paymentLink->amount, 2).'.');
    }

    public function reject(Order $order, OrderRemarksRequest $request, OrderActionService $orderActionService): RedirectResponse
    {
        $this->authorize('view', $order);
        abort_unless(user_can('orders.delete'), 403);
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
