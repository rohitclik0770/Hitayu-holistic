<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\PaymentWebhookEvent;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderReceivedNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_payment_sends_order_received_confirmation_with_zero_balance(): void
    {
        $this->fakeNotificationGateways();

        $customer = Customer::create([
            'name' => 'Riya Customer',
            'email' => 'riya@example.com',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => '#ORD-FULL-1',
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

        app(PaymentGatewayService::class)->process(PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => 'full-1',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $this->cashfreeWebhookPayload(499.00),
        ]));

        $this->assertSame(PaymentStatus::Paid, $order->refresh()->payment_status);

        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'sms',
            'event' => 'order_received',
            'recipient' => '+919810244068',
            'status' => 'sent',
        ]);

        $log = NotificationLog::where('order_id', $order->id)->where('channel', 'sms')->where('event', 'order_received')->firstOrFail();
        $this->assertSame(499.0, (float) data_get($log->payload, 'advance_paid'));
        $this->assertSame(0.0, (float) data_get($log->payload, 'balance_due'));

        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://sms.test/send')
            && $request['template_id'] === 'order-received-template'
            && str_contains($request['msg'], 'your order has been received successfully'));
    }

    public function test_partial_payment_sends_order_received_confirmation_with_balance_due(): void
    {
        $this->fakeNotificationGateways();

        $customer = Customer::create([
            'name' => 'Partial Customer',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => '#ORD-PARTIAL-1',
            'grand_total' => 999.00,
            'payment_status' => PaymentStatus::Pending,
        ]);
        PaymentLink::create([
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'link_id' => 'cf_order_1',
            'url' => 'https://example.test/cashfree',
            'amount' => 299.00,
            'status' => 'sent',
        ]);

        app(PaymentGatewayService::class)->process(PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => 'partial-1',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $this->cashfreeWebhookPayload(299.00),
        ]));

        $this->assertSame(PaymentStatus::Authorized, $order->refresh()->payment_status);

        $log = NotificationLog::where('order_id', $order->id)->where('channel', 'sms')->where('event', 'order_received')->firstOrFail();
        $this->assertSame(299.0, (float) data_get($log->payload, 'advance_paid'));
        $this->assertSame(700.0, (float) data_get($log->payload, 'balance_due'));
        $this->assertSame('sent', $log->status);
    }

    public function test_order_received_confirmation_is_not_duplicated_on_repeated_settlement(): void
    {
        $this->fakeNotificationGateways();

        $customer = Customer::create([
            'name' => 'Repeat Customer',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => '#ORD-REPEAT-1',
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

        $payload = $this->cashfreeWebhookPayload(499.00);

        app(PaymentGatewayService::class)->process(PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => 'repeat-1',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $payload,
        ]));

        // Simulate the provider re-delivering the same webhook (a distinct
        // PaymentWebhookEvent row, matching how the queued webhook job dedupes
        // by provider_event_id at a different layer) settling the same order again.
        app(PaymentGatewayService::class)->process(PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => 'repeat-2',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $payload,
        ]));

        $this->assertSame(
            1,
            NotificationLog::where('order_id', $order->id)->where('channel', 'sms')->where('event', 'order_received')->count(),
        );
    }

    private function fakeNotificationGateways(): void
    {
        config([
            'services.notifications.order_received_enabled' => true,
            'services.smswala.url' => 'https://sms.test/send',
            'services.smswala.key' => 'sms-key',
            'services.smswala.campaign' => 'campaign',
            'services.smswala.routeid' => '1',
            'services.smswala.sender' => 'HTYUHC',
            'services.smswala.pe_id' => 'pe-1',
            'services.smswala.templates.order_received' => 'order-received-template',
            'services.whatsapp.access_token' => 'wa-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v20.0',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);

        Http::fake([
            'https://sms.test/send*' => Http::response('SUCCESS', 200),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function cashfreeWebhookPayload(float $amount = 499.00, string $orderId = 'cf_order_1'): array
    {
        return [
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'data' => [
                'order' => [
                    'order_id' => $orderId,
                    'order_amount' => $amount,
                    'order_currency' => 'INR',
                ],
                'payment' => [
                    'cf_payment_id' => (string) random_int(100000000, 999999999),
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => $amount,
                    'payment_currency' => 'INR',
                ],
            ],
        ];
    }
}
