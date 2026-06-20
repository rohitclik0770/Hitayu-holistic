<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\ProcessPaymentWebhookJob;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\WebhookLog;
use Illuminate\Http\Request;

class PaymentGatewayService
{
    public function receive(Request $request, string $provider): PaymentWebhookEvent
    {
        $payload = $this->requestPayload($request);
        $eventId = $this->stringValue(data_get($payload, 'id') ?: data_get($payload, 'event_id'))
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

        if ($event->wasRecentlyCreated) {
            ProcessPaymentWebhookJob::dispatch($event->id);
        }

        return $event;
    }

    public function process(PaymentWebhookEvent $event): void
    {
        $payload = is_array($event->payload) ? $this->stringKeyArray($event->payload) : [];
        $paymentPayload = data_get($payload, 'payload.payment.entity', data_get($payload, 'payment', $payload));
        $paymentData = is_array($paymentPayload) ? $this->stringKeyArray($paymentPayload) : [];
        $status = $this->statusFromEvent($this->stringValue($event->event_type), $this->stringValue(data_get($paymentData, 'status'), 'pending'));

        $payment = Payment::updateOrCreate(
            [
                'provider' => $event->provider,
                'provider_payment_id' => $this->stringValue(data_get($paymentData, 'id')),
            ],
            [
                'provider_order_id' => $this->nullableString(data_get($paymentData, 'order_id')),
                'status' => $status,
                'amount' => $this->floatValue(data_get($paymentData, 'amount')) / 100,
                'currency' => $this->stringValue(data_get($paymentData, 'currency'), 'INR'),
                'raw_payload' => $payload,
                'paid_at' => $status === PaymentStatus::Paid ? now() : null,
            ]
        );

        if ($payment->order && $status === PaymentStatus::Paid) {
            $payment->order->update(['payment_status' => PaymentStatus::Paid]);
            app(OrderWorkflowService::class)->transition($payment->order, OrderStatus::VerificationPending, 'Payment captured.');
        }

        $event->update(['processed_at' => now()]);
    }

    private function statusFromEvent(string $eventType, string $providerStatus): PaymentStatus
    {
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
