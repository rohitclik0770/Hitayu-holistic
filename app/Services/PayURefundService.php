<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PayURefundService
{
    public function __construct(private readonly PayUService $payUService) {}

    public function expectedConfirmation(float $amount): string
    {
        return 'REFUND '.number_format($amount, 2, '.', '');
    }

    public function refundDue(Order $order): float
    {
        return round(max(0, (float) data_get($order->raw_payload, 'refund_due_amount', 0)), 2);
    }

    public function availablePayURefundAmount(Order $order): float
    {
        return round($this->payUPayments($order)->sum(function (Payment $payment): float {
            return max(0, (float) $payment->amount - $this->reservedRefundAmount($payment));
        }), 2);
    }

    public function createRefund(Order $order, float $amount, string $confirmation, string $reason): PaymentRefund
    {
        $amount = round($amount, 2);
        $refundDue = $this->refundDue($order);
        $expectedConfirmation = $this->expectedConfirmation($amount);

        if (! hash_equals($expectedConfirmation, $confirmation)) {
            throw new InvalidArgumentException('Type exactly "'.$expectedConfirmation.'" to confirm this PayU refund.');
        }

        if ($refundDue <= 0) {
            throw new InvalidArgumentException('This order does not have any refund due amount.');
        }

        if ($amount <= 0 || $amount > $refundDue) {
            throw new InvalidArgumentException('Refund amount must be greater than zero and cannot exceed the recorded refund due amount.');
        }

        if (! filled(config('services.payu.key')) || ! filled(config('services.payu.salt'))) {
            throw new InvalidArgumentException('PayU merchant key and salt are required before issuing refunds.');
        }

        $refund = DB::transaction(function () use ($order, $amount, $confirmation, $reason): PaymentRefund {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $payment = $this->paymentForAmount($lockedOrder, $amount);
            $refund = PaymentRefund::create([
                'order_id' => $lockedOrder->id,
                'payment_id' => $payment->id,
                'requested_by' => auth()->id(),
                'provider' => 'payu',
                'refund_token' => $this->uniqueRefundToken($lockedOrder),
                'provider_payment_id' => $payment->mihpayid(),
                'status' => 'created',
                'amount' => $amount,
                'currency' => $payment->currency ?: ($lockedOrder->currency ?: 'INR'),
                'reason' => $reason,
                'confirmation_text' => $confirmation,
                'requested_at' => now(),
            ]);

            $requestPayload = $this->payUService->refundRequestPayload(
                $payment,
                $amount,
                $refund->refund_token,
                route('api.webhooks.payment.payu'),
            );

            $refund->forceFill([
                'request_payload' => $this->redactedRequestPayload($requestPayload),
                'status' => 'requested',
            ])->save();

            return $refund->refresh();
        });

        $requestPayload = $this->requestPayloadForRefund($refund);
        $requestPayload['hash'] = hash(
            'sha512',
            $requestPayload['key'].'|'.$requestPayload['command'].'|'.$requestPayload['var1'].'|'.(string) config('services.payu.salt'),
        );

        try {
            $response = $this->payUService->refundTransaction($requestPayload);
        } catch (\Throwable $exception) {
            $refund->forceFill([
                'status' => 'failed',
                'error_message' => str($exception->getMessage())->limit(1000),
            ])->save();

            throw new InvalidArgumentException('PayU refund request failed: '.$exception->getMessage(), previous: $exception);
        }

        $accepted = $this->payUService->refundResponseIsAccepted($response);
        $refund->forceFill([
            'status' => $accepted ? 'queued' : 'failed',
            'provider_refund_id' => $this->providerRefundId($response),
            'provider_payment_id' => (string) (data_get($response, 'mihpayid') ?: $refund->provider_payment_id),
            'response_payload' => $response,
            'error_message' => $accepted ? null : (string) (data_get($response, 'msg') ?: 'PayU rejected the refund request.'),
        ])->save();

        if (! $accepted) {
            throw new InvalidArgumentException($refund->error_message ?: 'PayU rejected the refund request.');
        }

        DB::transaction(function () use ($refund): void {
            $lockedOrder = Order::query()
                ->whereKey($refund->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->markOrderRefundQueued($lockedOrder, $refund->refresh());
        });

        return $refund->refresh();
    }

    private function paymentForAmount(Order $order, float $amount): Payment
    {
        $payment = $this->payUPayments($order)
            ->first(fn (Payment $payment): bool => $payment->mihpayid() !== '' && ((float) $payment->amount - $this->reservedRefundAmount($payment)) + 0.01 >= $amount);

        if (! $payment instanceof Payment) {
            throw new InvalidArgumentException('No PayU payment with enough refundable balance was found for this order.');
        }

        return $payment;
    }

    /**
     * @return Collection<int, Payment>
     */
    private function payUPayments(Order $order)
    {
        return $order->payments()
            ->where('provider', 'payu')
            ->where('status', PaymentStatus::Paid->value)
            ->latest('id')
            ->get()
            ->filter(fn (Payment $payment): bool => $payment->mihpayid() !== '');
    }

    private function reservedRefundAmount(Payment $payment): float
    {
        return round((float) PaymentRefund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', ['requested', 'queued', 'processing', 'success'])
            ->sum('amount'), 2);
    }

    private function uniqueRefundToken(Order $order): string
    {
        do {
            $token = 'rf'.$order->id.Str::lower(Str::random(10));
            $token = substr($token, 0, 23);
        } while (PaymentRefund::query()->where('refund_token', $token)->exists());

        return $token;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function redactedRequestPayload(array $payload): array
    {
        $payload['hash'] = '[redacted]';

        return $payload;
    }

    /**
     * @return array<string, string>
     */
    private function requestPayloadForRefund(PaymentRefund $refund): array
    {
        $payload = $refund->getAttribute('request_payload');

        if (! is_array($payload)) {
            $payload = [];
        }

        return [
            'key' => (string) ($payload['key'] ?? ''),
            'command' => (string) ($payload['command'] ?? ''),
            'var1' => (string) ($payload['var1'] ?? ''),
            'var2' => (string) ($payload['var2'] ?? ''),
            'var3' => (string) ($payload['var3'] ?? ''),
            'var5' => (string) ($payload['var5'] ?? ''),
            'hash' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function providerRefundId(array $response): ?string
    {
        $value = data_get($response, 'request_id') ?: data_get($response, 'txn_update_id');

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function markOrderRefundQueued(Order $order, PaymentRefund $refund): void
    {
        $remainingRefundDue = round(max(0, $this->refundDue($order) - (float) $refund->amount), 2);
        $rawPayload = (array) $order->raw_payload;
        $rawPayload['last_refund_request_id'] = $refund->provider_refund_id;
        $rawPayload['last_refund_token'] = $refund->refund_token;
        $rawPayload['last_refund_amount'] = (float) $refund->amount;
        $rawPayload['last_refund_requested_at'] = now()->toDateTimeString();

        if ($remainingRefundDue <= 0) {
            unset($rawPayload['refund_due_amount'], $rawPayload['refund_due_reason'], $rawPayload['refund_due_recorded_at']);
            $tags = array_values(array_filter((array) $order->tags, fn (mixed $tag): bool => (string) $tag !== 'refund_due'));
        } else {
            $rawPayload['refund_due_amount'] = $remainingRefundDue;
            $tags = (array) $order->tags;
        }

        $order->forceFill([
            'tags' => array_values(array_unique(array_filter([...(array) $tags, 'refund_requested']))),
            'notes' => trim(implode("\n", array_filter([
                $order->notes,
                now()->format('d M Y H:i').' - PayU refund queued for Rs. '.number_format((float) $refund->amount, 2).'. Token: '.$refund->refund_token.'.',
            ]))),
            'raw_payload' => $rawPayload,
        ])->save();
    }
}
