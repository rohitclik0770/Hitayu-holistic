<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Services\PaymentSettlementService;
use App\Services\PayUService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PayUCheckoutController extends Controller
{
    public function checkout(Order $order, PayUService $payUService): View
    {
        $paymentLink = PaymentLink::query()
            ->where('order_id', $order->id)
            ->where('provider', 'payu')
            ->latest('id')
            ->firstOrFail();

        return view('payments.payu-checkout', [
            'order' => $order->load('customer'),
            'paymentLink' => $paymentLink,
            'payuUrl' => (string) config('services.payu.base_url'),
            'payload' => $payUService->checkoutPayload($order, $paymentLink),
            'isConfigured' => filled(config('services.payu.key')) && filled(config('services.payu.salt')),
        ]);
    }

    public function response(Request $request, PayUService $payUService, PaymentSettlementService $paymentSettlementService): View
    {
        $payload = $request->all();
        $paymentLink = PaymentLink::query()->where('link_id', $payload['txnid'] ?? null)->first();
        $order = $paymentLink?->order;
        $status = strtolower((string) ($payload['status'] ?? 'failed'));
        $isPaid = $paymentLink !== null
            && $status === 'success'
            && $payUService->responseIsAuthentic($payload, $paymentLink);

        if ($order) {
            $payment = Payment::updateOrCreate(
                ['provider' => 'payu', 'provider_payment_id' => (string) ($payload['mihpayid'] ?? $payload['txnid'])],
                [
                    'order_id' => $order->id,
                    'provider_order_id' => $payload['txnid'] ?? null,
                    'status' => $isPaid ? PaymentStatus::Paid : PaymentStatus::Failed,
                    'amount' => (float) ($payload['amount'] ?? $paymentLink->amount),
                    'currency' => 'INR',
                    'raw_payload' => $payload,
                    'paid_at' => $isPaid ? now() : null,
                ],
            );

            if ($isPaid || $paymentLink->status !== 'paid') {
                $paymentLink->update([
                    'status' => $isPaid ? 'paid' : 'failed',
                    'paid_at' => $isPaid ? now() : null,
                    'raw_response' => $payload,
                ]);
            }

            if ($isPaid) {
                $paymentSettlementService->settleSuccessfulPayment($order, $payment);
            }
        }

        return view('payments.payu-result', [
            'order' => $order,
            'paymentLink' => $paymentLink,
            'isPaid' => $isPaid,
        ]);
    }
}
