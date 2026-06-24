<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentLink;
use App\Services\CashfreeService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashfreeCheckoutController extends Controller
{
    public function checkout(Order $order, CashfreeService $cashfreeService): View
    {
        $paymentLink = PaymentLink::query()
            ->where('order_id', $order->id)
            ->where('provider', 'cashfree')
            ->latest('id')
            ->firstOrFail();

        return view('payments.cashfree-checkout', [
            'order' => $order->load('customer'),
            'paymentLink' => $paymentLink,
            'sessionId' => $cashfreeService->checkoutSessionId($paymentLink),
            'isConfigured' => $cashfreeService->isConfigured(),
            'environment' => strtolower((string) config('services.cashfree.environment', 'sandbox')) === 'production' ? 'production' : 'sandbox',
        ]);
    }

    public function returned(Request $request, Order $order): View
    {
        $paymentLink = PaymentLink::query()
            ->where('order_id', $order->id)
            ->where('provider', 'cashfree')
            ->when($request->filled('order_id'), fn ($query) => $query->where('link_id', $request->string('order_id')->toString()))
            ->latest('id')
            ->first();

        return view('payments.payu-result', [
            'order' => $order,
            'paymentLink' => $paymentLink,
            'isPaid' => false,
        ]);
    }
}
