<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Jobs\ProcessPaymentWebhookJob;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\PaymentWebhookEvent;
use App\Services\CashfreeService;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashfree_payment_link_creates_provider_order(): void
    {
        config([
            'services.cashfree.app_id' => 'test-app',
            'services.cashfree.secret_key' => 'test-secret',
            'services.cashfree.environment' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'order_id' => 'cf_1_abcdefgh1234',
                'payment_session_id' => 'session_123',
                'payment_link' => 'https://payments.cashfree.com/order/abc',
            ]),
        ]);

        $order = Order::factory()->create(['grand_total' => 499.00]);
        $paymentLink = app(CashfreeService::class)->generatePaymentLink($order);

        $this->assertSame('cashfree', $paymentLink->provider);
        $this->assertSame('https://payments.cashfree.com/order/abc', $paymentLink->url);
        $this->assertSame('session_123', data_get($paymentLink->raw_response, 'payment_session_id'));

        Http::assertSent(fn ($request): bool => $request->hasHeader('x-client-id', 'test-app')
            && $request['order_amount'] === '499.00'
            && $request['order_currency'] === 'INR');
    }

    public function test_cashfree_webhook_requires_valid_signature(): void
    {
        Queue::fake();
        config(['services.cashfree.secret_key' => 'webhook-secret']);

        $payload = $this->cashfreeWebhookPayload();

        $this->postJson('/api/webhooks/payment/cashfree', $payload, [
            'x-webhook-signature' => 'invalid',
            'x-webhook-timestamp' => (string) time(),
        ])->assertUnauthorized();

        $this->assertDatabaseCount('payment_webhook_events', 0);
        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
    }

    public function test_cashfree_webhook_is_queued_when_signature_is_valid(): void
    {
        Queue::fake();
        config(['services.cashfree.secret_key' => 'webhook-secret']);

        $payload = $this->cashfreeWebhookPayload();
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$body, 'webhook-secret', true));

        $this->call('POST', '/api/webhooks/payment/cashfree', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
        ], $body)->assertOk()->assertJson(['status' => 'queued']);

        $this->assertDatabaseHas('payment_webhook_events', [
            'provider' => 'cashfree',
            'provider_event_id' => '987654321',
        ]);
        Queue::assertPushed(ProcessPaymentWebhookJob::class);
    }

    public function test_cashfree_webhook_processing_marks_matching_order_paid(): void
    {
        $order = Order::factory()->create([
            'grand_total' => 499.00,
            'payment_status' => PaymentStatus::Pending,
        ]);
        PaymentLink::create([
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'link_id' => 'cf_order_1',
            'url' => 'https://example.test/cashfree',
            'amount' => 499.00,
            'status' => 'created',
        ]);
        $event = PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => '987654321',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $this->cashfreeWebhookPayload(),
        ]);

        app(PaymentGatewayService::class)->process($event);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'provider_payment_id' => '987654321',
            'provider_order_id' => 'cf_order_1',
            'status' => 'paid',
            'amount' => 499.00,
        ]);
        $this->assertSame(PaymentStatus::Paid, $order->refresh()->payment_status);
    }

    public function test_payu_response_does_not_mark_paid_when_amount_is_tampered(): void
    {
        config([
            'services.payu.key' => 'payu-key',
            'services.payu.salt' => 'payu-salt',
        ]);

        $order = Order::factory()->create(['grand_total' => 499.00]);
        $paymentLink = PaymentLink::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'link_id' => 'payu-order-1',
            'url' => 'https://example.test/payu',
            'amount' => 499.00,
            'status' => 'created',
        ]);
        $payload = [
            'key' => 'payu-key',
            'txnid' => $paymentLink->link_id,
            'amount' => '1.00',
            'productinfo' => 'Order '.$order->order_number,
            'firstname' => 'Customer',
            'email' => 'customer@example.com',
            'status' => 'success',
            'mihpayid' => 'mih-1',
        ];
        $payload['hash'] = hash('sha512', implode('|', [
            'payu-salt',
            'success',
            '', '', '', '', '', '', '', '', '', '',
            'customer@example.com',
            'Customer',
            'Order '.$order->order_number,
            '1.00',
            $paymentLink->link_id,
            'payu-key',
        ]));

        $this->post(route('payu.response'), $payload)->assertOk();

        $this->assertDatabaseHas('payment_links', [
            'id' => $paymentLink->id,
            'status' => 'failed',
        ]);
        $this->assertSame(PaymentStatus::Pending, $order->refresh()->payment_status);
    }

    /**
     * @return array<string, mixed>
     */
    private function cashfreeWebhookPayload(): array
    {
        return [
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'data' => [
                'order' => [
                    'order_id' => 'cf_order_1',
                    'order_amount' => 499.00,
                    'order_currency' => 'INR',
                ],
                'payment' => [
                    'cf_payment_id' => '987654321',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 499.00,
                    'payment_currency' => 'INR',
                ],
            ],
        ];
    }
}
