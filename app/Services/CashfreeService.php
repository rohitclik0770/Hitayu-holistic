<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentLink;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class CashfreeService
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function generatePaymentLink(Order $order, ?float $amount = null): PaymentLink
    {
        $paymentLink = $this->paymentService->createPaymentLink(
            $order,
            'cashfree',
            url('/cashfree/checkout/'.$order->id),
            $amount,
        );

        $providerOrderId = $this->providerOrderId($paymentLink);
        $paymentLink->update(['link_id' => $providerOrderId]);

        if (! $this->isConfigured()) {
            return $paymentLink->fresh();
        }

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->asJson()
                ->withHeaders($this->headers())
                ->post($this->baseUrl().'/orders', $this->orderPayload($order->loadMissing('customer'), $paymentLink, $providerOrderId))
                ->throw()
                ->json();
        } catch (RequestException $exception) {
            $paymentLink->update([
                'status' => 'failed',
                'raw_response' => [
                    'message' => 'Cashfree order creation failed.',
                    'status' => $exception->response->status(),
                ],
            ]);

            throw new RuntimeException('Cashfree order creation failed. Please verify credentials and try again.', previous: $exception);
        }

        $paymentLink->update([
            'url' => (string) data_get($response, 'payment_link', $paymentLink->url),
            'raw_response' => $response,
        ]);

        return $paymentLink->fresh();
    }

    public function isConfigured(): bool
    {
        return filled(config('services.cashfree.app_id')) && filled(config('services.cashfree.secret_key'));
    }

    public function checkoutSessionId(PaymentLink $paymentLink): ?string
    {
        $sessionId = data_get($paymentLink->raw_response, 'payment_session_id');

        return is_scalar($sessionId) ? (string) $sessionId : null;
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature, ?string $timestamp): bool
    {
        $secret = (string) config('services.cashfree.secret_key');

        if ($secret === '' || ! is_string($signature) || ! is_string($timestamp) || $signature === '' || $timestamp === '') {
            return false;
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $timestamp.$rawBody, $secret, true));

        return hash_equals($expected, $signature);
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'x-client-id' => (string) config('services.cashfree.app_id'),
            'x-client-secret' => (string) config('services.cashfree.secret_key'),
            'x-api-version' => (string) config('services.cashfree.api_version', '2023-08-01'),
        ];
    }

    private function baseUrl(): string
    {
        $environment = strtolower((string) config('services.cashfree.environment', 'sandbox'));

        return rtrim((string) config($environment === 'production' ? 'services.cashfree.production_url' : 'services.cashfree.sandbox_url'), '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(Order $order, PaymentLink $paymentLink, string $providerOrderId): array
    {
        $customer = $order->customer;
        $customerId = 'customer_'.$order->id;
        $customerPhone = preg_replace('/\D+/', '', (string) ($customer?->phone ?: '9999999999'));

        return [
            'order_id' => $providerOrderId,
            'order_amount' => number_format((float) $paymentLink->amount, 2, '.', ''),
            'order_currency' => 'INR',
            'customer_details' => [
                'customer_id' => $customerId,
                'customer_name' => $customer?->name ?: 'Customer',
                'customer_email' => $customer?->email ?: $customerId.'@example.com',
                'customer_phone' => $customerPhone ?: '9999999999',
            ],
            'order_meta' => [
                'return_url' => route('cashfree.return', ['order' => $order->id]).'?order_id={order_id}',
                'notify_url' => route('api.webhooks.payment.cashfree'),
            ],
        ];
    }

    private function providerOrderId(PaymentLink $paymentLink): string
    {
        return $paymentLink->link_id ?: 'cf_'.$paymentLink->id.'_'.Str::lower(Str::random(12));
    }
}
