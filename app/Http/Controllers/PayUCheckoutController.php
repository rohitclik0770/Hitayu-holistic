<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Services\PaymentSettlementService;
use App\Services\PayUService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $isExpired = $paymentLink->isExpired();

        if ($isExpired) {
            $paymentLink->update(['status' => 'expired']);
            $paymentLink = $paymentLink->fresh() ?: $paymentLink;
        }
        $existingPayment = $paymentLink->successfulPayment();
        $orderPaymentStatus = $order->payment_status instanceof PaymentStatus
            ? $order->payment_status->value
            : (string) $order->payment_status;
        $orderAlreadyPaid = $orderPaymentStatus === PaymentStatus::Paid->value;
        $canOpenForPayment = $paymentLink->canOpenForPayment() && ! $orderAlreadyPaid;

        return view('payments.payu-checkout', [
            'order' => $order->load('customer'),
            'paymentLink' => $paymentLink,
            'payment' => $existingPayment,
            'payuUrl' => (string) config('services.payu.base_url'),
            'payload' => $canOpenForPayment ? $payUService->checkoutPayload($order, $paymentLink) : [],
            'isConfigured' => $canOpenForPayment && filled(config('services.payu.key')) && filled(config('services.payu.salt')),
            'isExpired' => $isExpired,
            'canOpenForPayment' => $canOpenForPayment,
            'orderAlreadyPaid' => $orderAlreadyPaid,
        ]);
    }

    public function response(Request $request, PayUService $payUService, PaymentSettlementService $paymentSettlementService): View
    {
        $payload = $request->all();
        $txnid = (string) ($payload['txnid'] ?? '');

        /** @var array{order: Order|null, paymentLink: PaymentLink|null, payment: Payment|null, isPaid: bool, isExpired: bool, isAlreadyUsed: bool, shouldSettle: bool, resultMessage: string} $result */
        $result = DB::transaction(fn (): array => $this->processPayUResponse($payload, $payUService, $txnid));

        if ($result['shouldSettle'] && $result['order'] instanceof Order && $result['payment'] instanceof Payment) {
            $paymentSettlementService->settleSuccessfulPayment($result['order'], $result['payment']);
        }

        return view('payments.payu-result', [
            'order' => $result['order'],
            'paymentLink' => $result['paymentLink'],
            'payment' => $result['payment'],
            'isPaid' => $result['isPaid'],
            'isExpired' => $result['isExpired'],
            'isAlreadyUsed' => $result['isAlreadyUsed'],
            'resultMessage' => $result['resultMessage'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{order: Order|null, paymentLink: PaymentLink|null, payment: Payment|null, isPaid: bool, isExpired: bool, isAlreadyUsed: bool, shouldSettle: bool, resultMessage: string}
     */
    private function processPayUResponse(array $payload, PayUService $payUService, string $txnid): array
    {
        [$paymentLink, $order] = $this->lockedPaymentContext($txnid);

        if (! $paymentLink instanceof PaymentLink || ! $order instanceof Order) {
            return $this->paymentResult($order, $paymentLink, message: 'Payment could not be verified.');
        }

        $payment = $this->successfulPaymentForLink($paymentLink, true);

        if ($payment instanceof Payment || (string) $paymentLink->status === 'paid') {
            return $this->paymentResult(
                $order,
                $paymentLink,
                $payment ?: $this->successfulPaymentForLink($paymentLink, true),
                isPaid: true,
                isAlreadyUsed: true,
                message: 'This payment link has already been used successfully.',
            );
        }

        if ($paymentLink->isExpired()) {
            $paymentLink->update(['status' => 'expired', 'raw_response' => $payload]);

            return $this->paymentResult(
                $order,
                $paymentLink,
                isExpired: true,
                message: 'This payment link has expired. Please request a new payment link.',
            );
        }

        if ($this->orderIsPaid($order)) {
            return $this->paymentResult(
                $order,
                $paymentLink,
                isPaid: true,
                isAlreadyUsed: true,
                message: 'This order is already marked as paid. Duplicate payment processing has been stopped.',
            );
        }

        $providerPaymentId = (string) ($payload['mihpayid'] ?? $txnid);
        $status = strtolower((string) ($payload['status'] ?? 'failed'));

        if ($status !== 'success' || ! $payUService->responseIsAuthentic($payload, $paymentLink)) {
            return $this->recordFailedPayUResponse($payload, $order, $paymentLink, $txnid, $providerPaymentId);
        }

        return $this->recordSuccessfulPayUResponse($payload, $order, $paymentLink, $txnid, $providerPaymentId);
    }

    /**
     * @return array{PaymentLink|null, Order|null}
     */
    private function lockedPaymentContext(string $txnid): array
    {
        $paymentLink = $txnid === ''
            ? null
            : PaymentLink::query()->where('link_id', $txnid)->lockForUpdate()->first();
        $order = $paymentLink instanceof PaymentLink
            ? $paymentLink->order()->lockForUpdate()->first()
            : null;

        return [$paymentLink, $order];
    }

    private function orderIsPaid(Order $order): bool
    {
        $status = $order->payment_status instanceof PaymentStatus
            ? $order->payment_status->value
            : (string) $order->payment_status;

        return $status === PaymentStatus::Paid->value;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{order: Order|null, paymentLink: PaymentLink|null, payment: Payment|null, isPaid: bool, isExpired: bool, isAlreadyUsed: bool, shouldSettle: bool, resultMessage: string}
     */
    private function recordFailedPayUResponse(array $payload, Order $order, PaymentLink $paymentLink, string $txnid, string $providerPaymentId): array
    {
        $payment = Payment::updateOrCreate(
            ['provider' => 'payu', 'provider_payment_id' => $providerPaymentId],
            $this->paymentPayload($payload, $order, $paymentLink, $txnid, PaymentStatus::Failed),
        );
        $paymentLink->update(['status' => 'failed', 'raw_response' => $payload]);

        return $this->paymentResult($order, $paymentLink, $payment, message: 'Payment failed or could not be verified.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{order: Order|null, paymentLink: PaymentLink|null, payment: Payment|null, isPaid: bool, isExpired: bool, isAlreadyUsed: bool, shouldSettle: bool, resultMessage: string}
     */
    private function recordSuccessfulPayUResponse(array $payload, Order $order, PaymentLink $paymentLink, string $txnid, string $providerPaymentId): array
    {
        $payment = Payment::updateOrCreate(
            ['provider' => 'payu', 'provider_payment_id' => $providerPaymentId],
            $this->paymentPayload($payload, $order, $paymentLink, $txnid, PaymentStatus::Paid),
        );
        $paymentLink->update(['status' => 'paid', 'paid_at' => $payment->paid_at ?: now(), 'raw_response' => $payload]);

        return $this->paymentResult($order, $paymentLink, $payment, isPaid: true, shouldSettle: true, message: 'Payment successful.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function paymentPayload(array $payload, Order $order, PaymentLink $paymentLink, string $txnid, PaymentStatus $status): array
    {
        return [
            'order_id' => $order->id,
            'provider_order_id' => $txnid,
            'status' => $status,
            'amount' => (float) ($payload['amount'] ?? $paymentLink->amount),
            'currency' => 'INR',
            'raw_payload' => $payload,
            'paid_at' => $status === PaymentStatus::Paid ? now() : null,
        ];
    }

    /**
     * @return array{order: Order|null, paymentLink: PaymentLink|null, payment: Payment|null, isPaid: bool, isExpired: bool, isAlreadyUsed: bool, shouldSettle: bool, resultMessage: string}
     */
    private function paymentResult(
        ?Order $order,
        ?PaymentLink $paymentLink,
        ?Payment $payment = null,
        bool $isPaid = false,
        bool $isExpired = false,
        bool $isAlreadyUsed = false,
        bool $shouldSettle = false,
        string $message = 'Payment could not be verified.',
    ): array {
        return [
            'order' => $order,
            'paymentLink' => $paymentLink,
            'payment' => $payment,
            'isPaid' => $isPaid,
            'isExpired' => $isExpired,
            'isAlreadyUsed' => $isAlreadyUsed,
            'shouldSettle' => $shouldSettle,
            'resultMessage' => $message,
        ];
    }

    private function successfulPaymentForLink(PaymentLink $paymentLink, bool $lock = false): ?Payment
    {
        $linkId = (string) $paymentLink->link_id;

        if ($linkId === '') {
            return null;
        }

        $query = Payment::query()
            ->where('provider', (string) $paymentLink->provider)
            ->where('provider_order_id', $linkId)
            ->where('status', PaymentStatus::Paid->value)
            ->latest('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }
}
