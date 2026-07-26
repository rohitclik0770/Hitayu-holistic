<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Jobs\ProcessPaymentWebhookJob;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\PaymentWebhookEvent;
use App\Models\WebhookLog;
use Illuminate\Http\Request;

class PaymentGatewayService
{
    public function receive(Request $request, string $provider, bool $processImmediately = false): PaymentWebhookEvent
    {
        abort_unless($this->signatureIsValid($request, $provider), 401, 'Invalid payment webhook signature.');

        $payload = $this->requestPayload($request);
        $eventId = $this->stringValue(data_get($payload, 'id') ?: data_get($payload, 'event_id'))
            ?: $this->stringValue(data_get($payload, 'data.payment.cf_payment_id'))
            ?: $this->stringValue(data_get($payload, 'payload.payment.entity.id'))
            ?: $this->stringValue(data_get($payload, 'mihpayid'))
            ?: $this->stringValue(data_get($payload, 'txnid'))
            ?: hash('sha256', $provider.json_encode($payload, JSON_THROW_ON_ERROR));

        WebhookLog::firstOrCreate(
            ['provider' => $provider, 'topic' => 'payment', 'event_id' => $eventId],
            ['headers' => $request->headers->all(), 'payload' => $payload]
        );

        $event = PaymentWebhookEvent::firstOrCreate(
            ['provider_event_id' => $eventId],
            [
                'provider' => $provider,
                'event_type' => $this->stringValue(data_get($payload, 'event'), 'payment.received'),
                'payload' => $payload,
            ]
        );

        if ($processImmediately && ! $event->processed_at) {
            $this->process($event);
        } elseif ($event->wasRecentlyCreated) {
            ProcessPaymentWebhookJob::dispatch($event->id);
        }

        return $event;
    }

    public function process(PaymentWebhookEvent $event): void
    {
        $payload = is_array($event->payload) ? $this->stringKeyArray($event->payload) : [];
        $paymentPayload = $this->paymentPayload($event->provider, $payload);
        $paymentData = is_array($paymentPayload) ? $this->stringKeyArray($paymentPayload) : [];
        $providerOrderId = $this->providerOrderId($event->provider, $payload, $paymentData);
        $paymentLink = $providerOrderId === null ? null : PaymentLink::query()->where('link_id', $providerOrderId)->first();
        $status = $this->statusFromEvent(
            $event->provider,
            $this->stringValue($event->event_type),
            $this->providerStatus($event->provider, $paymentData)
        );

        if ($event->provider === 'payu' && $status === PaymentStatus::Paid) {
            if (! $paymentLink instanceof PaymentLink || ! app(PayUService::class)->responseIsAuthentic($payload, $paymentLink)) {
                $status = PaymentStatus::Failed;
            }
        }

        $payment = Payment::updateOrCreate(
            [
                'provider' => $event->provider,
                'provider_payment_id' => $this->providerPaymentId($event->provider, $paymentData),
            ],
            [
                'order_id' => $paymentLink?->order_id,
                'provider_order_id' => $providerOrderId,
                'status' => $status,
                'amount' => $this->paymentAmount($event->provider, $paymentData),
                'currency' => $this->paymentCurrency($event->provider, $paymentData),
                'raw_payload' => $payload,
                'paid_at' => $status === PaymentStatus::Paid ? now() : null,
            ]
        );

        if ($paymentLink && ($status === PaymentStatus::Paid || $paymentLink->status !== 'paid')) {
            $paymentLink->update([
                'status' => $status === PaymentStatus::Paid
                    ? 'paid'
                    : $status->value,
                'paid_at' => $status === PaymentStatus::Paid
                    ? now()
                    : null,
                'raw_response' => $payload,
            ]);
        }

        if ($payment->order && $status === PaymentStatus::Paid) {
            app(PaymentSettlementService::class)->settleSuccessfulPayment($payment->order, $payment);
        }

        $event->update(['processed_at' => now()]);
    }

    private function statusFromEvent(string $provider, string $eventType, string $providerStatus): PaymentStatus
    {
        $eventType = strtolower($eventType);
        $providerStatus = strtolower($providerStatus);

        if ($provider === 'cashfree') {
            return match ($providerStatus) {
                'success', 'paid' => PaymentStatus::Paid,
                'failed', 'failure', 'cancelled', 'user_dropped' => PaymentStatus::Failed,
                default => PaymentStatus::Pending,
            };
        }

        if ($provider === 'payu') {
            return match ($providerStatus) {
                'success', 'paid', 'captured' => PaymentStatus::Paid,
                'failure', 'failed', 'cancelled', 'cancel', 'dropped' => PaymentStatus::Failed,
                default => PaymentStatus::Pending,
            };
        }

        return match (true) {
            str_contains($eventType, 'captured') || str_contains($eventType, 'paid') || $providerStatus === 'captured' => PaymentStatus::Paid,
            str_contains($eventType, 'authorized') || $providerStatus === 'authorized' => PaymentStatus::Authorized,
            str_contains($eventType, 'failed') || $providerStatus === 'failed' => PaymentStatus::Failed,
            str_contains($eventType, 'refund') => PaymentStatus::Refunded,
            default => PaymentStatus::Pending,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(Request $request): array
    {
        return $this->stringKeyArray($request->all());
    }

    private function signatureIsValid(Request $request, string $provider): bool
    {
        return match ($provider) {
            'cashfree' => app(CashfreeService::class)->verifyWebhookSignature(
                $request->getContent(),
                $request->headers->get('x-webhook-signature'),
                $request->headers->get('x-webhook-timestamp'),
            ),
            'payu' => $this->payuSignatureIsValid($request),
            'razorpay' => $this->razorpaySignatureIsValid($request),
            default => true,
        };
    }

    private function payuSignatureIsValid(Request $request): bool
    {
        return app(PayUService::class)->responseHashIsValid($this->requestPayload($request));
    }

    private function razorpaySignatureIsValid(Request $request): bool
    {
        $secret = (string) config('services.razorpay.webhook_secret');

        if ($secret === '') {
            return true;
        }

        $signature = $request->headers->get('x-razorpay-signature');

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function paymentPayload(string $provider, array $payload): mixed
    {
        if ($provider === 'cashfree') {
            return data_get($payload, 'data.payment', []);
        }

        if ($provider === 'payu') {
            return $payload;
        }

        return data_get($payload, 'payload.payment.entity', data_get($payload, 'payment', $payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $paymentData
     */
    private function providerOrderId(string $provider, array $payload, array $paymentData): ?string
    {
        if ($provider === 'cashfree') {
            return $this->nullableString(data_get($payload, 'data.order.order_id'));
        }

        if ($provider === 'payu') {
            return $this->nullableString(data_get($paymentData, 'txnid'));
        }

        return $this->nullableString(data_get($paymentData, 'order_id'));
    }

    /**
     * @param  array<string, mixed>  $paymentData
     */
    private function providerPaymentId(string $provider, array $paymentData): string
    {
        if ($provider === 'cashfree') {
            return $this->stringValue(data_get($paymentData, 'cf_payment_id'))
                ?: $this->stringValue(data_get($paymentData, 'bank_reference'));
        }

        if ($provider === 'payu') {
            return $this->stringValue(data_get($paymentData, 'mihpayid'))
                ?: $this->stringValue(data_get($paymentData, 'bank_ref_num'))
                ?: $this->stringValue(data_get($paymentData, 'txnid'));
        }

        return $this->stringValue(data_get($paymentData, 'id'));
    }

    /**
     * @param  array<string, mixed>  $paymentData
     */
    private function providerStatus(string $provider, array $paymentData): string
    {
        if ($provider === 'cashfree') {
            return $this->stringValue(data_get($paymentData, 'payment_status'), 'pending');
        }

        return $this->stringValue(data_get($paymentData, 'status'), 'pending');
    }

    /**
     * @param  array<string, mixed>  $paymentData
     */
    private function paymentAmount(string $provider, array $paymentData): float
    {
        $amount = $provider === 'cashfree'
            ? $this->floatValue(data_get($paymentData, 'payment_amount'))
            : ($provider === 'payu'
                ? $this->floatValue(data_get($paymentData, 'amount'))
                : $this->floatValue(data_get($paymentData, 'amount')) / 100);

        return round($amount, 2);
    }

    /**
     * @param  array<string, mixed>  $paymentData
     */
    private function paymentCurrency(string $provider, array $paymentData): string
    {
        if ($provider === 'cashfree') {
            return $this->stringValue(data_get($paymentData, 'payment_currency'), 'INR');
        }

        if ($provider === 'payu') {
            return 'INR';
        }

        return $this->stringValue(data_get($paymentData, 'currency'), 'INR');
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<string, mixed>
     */
    private function stringKeyArray(array $payload): array
    {
        $normalized = [];

        foreach ($payload as $key => $value) {
            $normalized[(string) $key] = $value;
        }

        return $normalized;
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        if (is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private function floatValue(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
