<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\ProcessPaymentWebhookJob;
use App\Jobs\SendNotificationJob;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\IvrCall;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentLink;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CashfreeService;
use App\Services\IvrCallService;
use App\Services\NotificationService;
use App\Services\OrderActionService;
use App\Services\PaymentGatewayService;
use App\Services\PaymentService;
use App\Services\ShiprocketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_links_expire_after_three_hours(): void
    {
        $this->travelTo('2026-07-27 10:00:00');

        $order = Order::factory()->create(['grand_total' => 499.00]);

        $paymentLink = app(PaymentService::class)->createPaymentLink($order, 'payu', route('payu.checkout', $order));

        $this->assertSame('2026-07-27 13:00:00', Carbon::parse((string) $paymentLink->expires_at)->toDateTimeString());
    }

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

    public function test_pay_now_sends_payment_link_notifications_directly_for_customer(): void
    {
        Queue::fake();
        config([
            'services.payment_provider' => 'payu',
            'services.notifications.payment_links_enabled' => true,
            'services.smswala.url' => '',
            'services.smswala.key' => '',
            'services.smswala.campaign' => '',
            'services.smswala.routeid' => '',
            'services.smswala.sender' => '',
            'services.smswala.pe_id' => '',
        ]);

        $customer = Customer::create([
            'name' => 'Riya Customer',
            'email' => 'riya@example.com',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'grand_total' => 499.00,
            'currency' => 'INR',
        ]);

        $paymentLink = app(OrderActionService::class)->payNow($order, 'Customer requested payment link.');

        $this->assertSame('sent', $paymentLink->refresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'event' => 'payment_link',
            'recipient' => '+919810244068',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'sms',
            'event' => 'payment_link',
            'recipient' => '+919810244068',
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'email',
            'event' => 'payment_link',
            'recipient' => 'riya@example.com',
            'status' => 'sent',
        ]);
        $whatsappLog = NotificationLog::query()
            ->where('order_id', $order->id)
            ->where('channel', 'whatsapp')
            ->firstOrFail();
        $this->assertStringContainsString(
            'Hi Riya Customer, your order for your order has been placed successfully. To complete it, please make the payment.',
            urldecode((string) data_get($whatsappLog->provider_response, 'fallback_url')),
        );
        $this->assertStringContainsString('Ref No: '.$order->order_number, urldecode((string) data_get($whatsappLog->provider_response, 'fallback_url')));
        $this->assertStringContainsString('Amount: Rs.499.00', urldecode((string) data_get($whatsappLog->provider_response, 'fallback_url')));
        $this->assertStringContainsString('Pay Now: '.preg_replace('#^https?://#', '', $paymentLink->url), urldecode((string) data_get($whatsappLog->provider_response, 'fallback_url')));
        Queue::assertNotPushed(SendNotificationJob::class);

        app(OrderActionService::class)->payNow($order->refresh(), 'Customer requested payment link again.');

        $this->assertDatabaseCount('notification_logs', 3);
        Queue::assertNotPushed(SendNotificationJob::class);
    }

    public function test_payment_link_notifications_are_disabled_by_default(): void
    {
        Queue::fake();
        config([
            'services.payment_provider' => 'payu',
            'services.notifications.payment_links_enabled' => false,
        ]);

        $customer = Customer::create([
            'name' => 'Silent Customer',
            'email' => 'silent@example.com',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'grand_total' => 499.00,
            'currency' => 'INR',
        ]);

        $paymentLink = app(OrderActionService::class)->payNow($order, 'Customer requested payment link.');

        $this->assertSame('created', $paymentLink->refresh()->status);
        $this->assertDatabaseCount('notification_logs', 0);
        Queue::assertNotPushed(SendNotificationJob::class);
    }

    public function test_pay_now_can_queue_payment_link_notifications_when_configured(): void
    {
        Queue::fake();
        config([
            'services.payment_provider' => 'payu',
            'services.notifications.payment_links_enabled' => true,
            'services.notifications.payment_links_delivery_mode' => 'queue',
        ]);

        $customer = Customer::create([
            'name' => 'Queue Customer',
            'email' => 'queue@example.com',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'grand_total' => 499.00,
            'currency' => 'INR',
        ]);

        $paymentLink = app(OrderActionService::class)->payNow($order, 'Customer requested queued payment link.');

        $this->assertSame('sent', $paymentLink->refresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'status' => 'queued',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'sms',
            'status' => 'queued',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'email',
            'status' => 'queued',
        ]);
        Queue::assertPushed(SendNotificationJob::class, 3);
    }

    public function test_ivr_partial_payment_uses_configured_provider_and_requested_amount_before_sending(): void
    {
        Queue::fake();
        config([
            'services.payment_provider' => 'cashfree',
            'services.notifications.payment_links_enabled' => true,
            'services.cashfree.app_id' => '',
            'services.cashfree.secret_key' => '',
            'services.smswala.url' => '',
            'services.smswala.key' => '',
            'services.smswala.campaign' => '',
            'services.smswala.routeid' => '',
            'services.smswala.sender' => '',
            'services.smswala.pe_id' => '',
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 25252525,
                'shipment_id' => 26262626,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $customer = Customer::create([
            'name' => 'IVR Customer',
            'email' => 'ivr@example.com',
            'phone' => '+919810244068',
        ]);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => 'IVR Customer',
            'phone' => '+919810244068',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'grand_total' => 999.00,
            'currency' => 'INR',
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'provider' => 'exotel',
            'call_reference' => 'CALL-PARTIAL-1',
            'direction' => 'inbound',
            'customer_number' => $customer->phone,
            'status' => 'answered',
            'started_at' => now(),
        ]);
        $user = User::factory()->create();

        $action = app(IvrCallService::class)->recordAction($call, $user, [
            'action' => 'partial_payment',
            'amount' => 300.00,
            'remarks' => 'Customer will pay partial now.',
        ]);

        $paymentLink = $action->paymentLink;
        $this->assertSame('cashfree', $paymentLink->provider);
        $this->assertSame(300.00, (float) $paymentLink->amount);
        $this->assertSame('sent', $paymentLink->status);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'recipient' => '+919810244068',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'sms',
            'recipient' => '+919810244068',
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'email',
            'recipient' => 'ivr@example.com',
            'status' => 'sent',
        ]);
        $whatsappLog = NotificationLog::query()
            ->where('order_id', $order->id)
            ->where('channel', 'whatsapp')
            ->firstOrFail();
        $message = urldecode((string) data_get($whatsappLog->provider_response, 'fallback_url'));
        $this->assertStringContainsString(
            'Hi IVR Customer, your order for your order has been placed successfully. To complete it, please make the payment.',
            $message,
        );
        $this->assertStringContainsString('Ref No: '.$order->order_number, $message);
        $this->assertStringContainsString('Amount: Rs.300.00', $message);
        $this->assertStringContainsString('Pay Now: '.preg_replace('#^https?://#', '', $paymentLink->url), $message);
        $this->assertStringContainsString('Hitayu Holistic Healthcare', $message);
        Queue::assertNotPushed(SendNotificationJob::class);
    }

    public function test_ivr_pay_now_waits_for_successful_payment_before_shiprocket_handoff(): void
    {
        Queue::fake();
        config([
            'services.payment_provider' => 'cashfree',
            'services.notifications.payment_links_enabled' => false,
            'services.cashfree.app_id' => '',
            'services.cashfree.secret_key' => '',
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 25252525,
                'shipment_id' => 26262626,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $customer = Customer::create([
            'name' => 'IVR Paid Customer',
            'email' => 'paid-ivr@example.com',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'grand_total' => 999.00,
            'currency' => 'INR',
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'provider' => 'exotel',
            'call_reference' => 'CALL-PAY-NOW-SHIPROCKET-DELAY',
            'direction' => 'inbound',
            'customer_number' => $customer->phone,
            'status' => 'answered',
            'started_at' => now(),
        ]);

        $action = app(IvrCallService::class)->recordAction($call, User::factory()->create(), [
            'action' => 'pay_now',
            'amount' => 999.00,
            'remarks' => 'Customer will pay now.',
        ]);

        $paymentLink = $action->paymentLink;

        $this->assertDatabaseMissing('shipments', [
            'order_id' => $order->id,
        ]);
        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc');

        $event = PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => 'paid-shiprocket-after-payment',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $this->cashfreeWebhookPayload(999.00, $paymentLink->link_id),
        ]);

        app(PaymentGatewayService::class)->process($event);

        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'shiprocket_order_id' => '25252525',
            'shipment_id' => '26262626',
        ]);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && $request['payment_method'] === 'Prepaid');
    }

    public function test_ivr_partial_payment_waits_for_successful_payment_before_shiprocket_handoff(): void
    {
        Queue::fake();
        config([
            'services.payment_provider' => 'cashfree',
            'services.notifications.payment_links_enabled' => false,
            'services.cashfree.app_id' => '',
            'services.cashfree.secret_key' => '',
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 35353535,
                'shipment_id' => 36363636,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $customer = Customer::create([
            'name' => 'IVR Partial Customer',
            'email' => 'partial-ivr@example.com',
            'phone' => '+919810244068',
        ]);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => 'IVR Partial Customer',
            'phone' => '+919810244068',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'grand_total' => 999.00,
            'currency' => 'INR',
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'provider' => 'exotel',
            'call_reference' => 'CALL-PARTIAL-SHIPROCKET-DELAY',
            'direction' => 'inbound',
            'customer_number' => $customer->phone,
            'status' => 'answered',
            'started_at' => now(),
        ]);

        $action = app(IvrCallService::class)->recordAction($call, User::factory()->create(), [
            'action' => 'partial_payment',
            'amount' => 300.00,
            'remarks' => 'Customer will pay partial now.',
        ]);

        $paymentLink = $action->paymentLink;

        $this->assertDatabaseMissing('shipments', [
            'order_id' => $order->id,
        ]);
        $this->assertSame(PaymentStatus::Pending, $order->refresh()->payment_status);
        $this->assertSame(OrderStatus::PaymentPending, $order->status);
        $this->assertSame(300.00, (float) data_get($order->raw_payload, 'partial_payment_requested_amount'));
        $this->assertNull(data_get($order->raw_payload, 'partial_paid_amount'));
        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc');

        $event = PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => 'partial-shiprocket-after-payment',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $this->cashfreeWebhookPayload(300.00, $paymentLink->link_id),
        ]);

        app(PaymentGatewayService::class)->process($event);

        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'shiprocket_order_id' => '35353535',
            'shipment_id' => '36363636',
        ]);
        $this->assertSame(PaymentStatus::Authorized, $order->refresh()->payment_status);
        $this->assertSame(OrderStatus::ShipmentCreated, $order->status);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && $request['payment_method'] === 'COD'
            && (float) $request['sub_total'] === 699.00
            && (float) $request['total_discount'] === 0.0
            && str_contains((string) $request['comment'], 'Advance paid: Rs.300')
            && str_contains((string) $request['comment'], 'Balance to collect (COD): Rs.699')
            && ! isset($request['cod_amount']));
    }

    public function test_ivr_partial_payment_is_blocked_without_a_shipping_address(): void
    {
        Queue::fake();
        config([
            'services.payment_provider' => 'cashfree',
            'services.notifications.payment_links_enabled' => false,
            'services.cashfree.app_id' => '',
            'services.cashfree.secret_key' => '',
        ]);

        $customer = Customer::create([
            'name' => 'No Address Customer',
            'email' => 'no-address@example.com',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'grand_total' => 999.00,
            'currency' => 'INR',
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'provider' => 'exotel',
            'call_reference' => 'CALL-PARTIAL-NO-ADDRESS',
            'direction' => 'inbound',
            'customer_number' => $customer->phone,
            'status' => 'answered',
            'started_at' => now(),
        ]);

        $user = User::factory()->create();

        try {
            app(IvrCallService::class)->recordAction($call, $user, [
                'action' => 'partial_payment',
                'amount' => 300.00,
                'remarks' => 'Customer will pay partial now.',
            ]);
            $this->fail('Expected an InvalidArgumentException for a missing shipping address.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('Add a shipping address for this order before generating a partial payment link', $exception->getMessage());
        }

        $this->assertSame(PaymentStatus::Pending, $order->refresh()->payment_status);
        $this->assertDatabaseMissing('shipments', ['order_id' => $order->id]);
    }

    public function test_shiprocket_payload_makes_repeated_order_item_skus_unique(): void
    {
        config([
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 45454545,
                'shipment_id' => 46464646,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $customer = Customer::create([
            'name' => 'Duplicate SKU Customer',
            'email' => 'duplicate-sku@example.com',
            'phone' => '+919810244068',
        ]);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => 'Duplicate SKU Customer',
            'phone' => '+919810244068',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'order_number' => 'DUP-SKU-ORDER',
            'subtotal' => 200,
            'grand_total' => 200,
            'currency' => 'INR',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'sku' => 'DUP-SKU',
            'name' => 'Duplicate SKU A',
            'quantity' => 1,
            'unit_price' => 100,
            'line_total' => 100,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'sku' => 'DUP-SKU',
            'name' => 'Duplicate SKU B',
            'quantity' => 1,
            'unit_price' => 100,
            'line_total' => 100,
        ]);

        app(ShiprocketService::class)->createShipmentHandoff($order);

        Http::assertSent(function ($request): bool {
            if ($request->url() !== 'https://shiprocket.test/v1/external/orders/create/adhoc') {
                return false;
            }

            $skus = collect($request['order_items'])->pluck('sku');

            return $skus->count() === 2 && $skus->unique()->count() === 2 && $skus->contains('DUP-SKU');
        });
    }

    public function test_shiprocket_payload_uses_gst_inclusive_price_and_discount(): void
    {
        config([
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 47474747,
                'shipment_id' => 48484848,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $customer = Customer::create([
            'name' => 'GST Customer',
            'email' => 'gst-customer@example.com',
            'phone' => '+917889452229',
        ]);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => 'GST Customer',
            'phone' => '+917889452229',
            'address1' => 'Sector 7',
            'city' => 'Panchkula',
            'state' => 'Punjab',
            'country' => 'India',
            'pincode' => '160071',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'order_number' => 'GST-INCLUSIVE-SHIPROCKET',
            'subtotal' => 399.00,
            'tax_total' => 19.95,
            'grand_total' => 418.95,
            'currency' => 'INR',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'sku' => 'CLEARGUT',
            'name' => 'Clear Gut',
            'quantity' => 1,
            'unit_price' => 399.00,
            'tax_total' => 19.95,
            'line_total' => 399.00,
            'raw_payload' => [
                'tax_percentage' => 5,
                'tax_included' => false,
            ],
        ]);

        app(ShiprocketService::class)->createShipmentHandoff($order);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && (float) $request['sub_total'] === 418.95
            && (float) data_get($request['order_items'], '0.selling_price') === 418.95
            && (float) data_get($request['order_items'], '0.discount') === 0.0
            && (float) data_get($request['order_items'], '0.tax') === 5.0);
    }

    public function test_shiprocket_payload_keeps_price_when_gst_is_already_included(): void
    {
        config([
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 49494949,
                'shipment_id' => 50505050,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $customer = Customer::create(['name' => 'Included GST Customer', 'phone' => '+917889452229']);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => 'Included GST Customer',
            'phone' => '+917889452229',
            'address1' => 'Sector 7',
            'city' => 'Panchkula',
            'state' => 'Punjab',
            'country' => 'India',
            'pincode' => '160071',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'order_number' => 'GST-ALREADY-INCLUDED',
            'subtotal' => 900.00,
            'discount_total' => 10.00,
            'tax_total' => 42.38,
            'grand_total' => 890.00,
            'currency' => 'INR',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'sku' => 'GST-INCL',
            'name' => 'GST Included Item',
            'quantity' => 1,
            'unit_price' => 900.00,
            'tax_total' => 42.38,
            'line_total' => 900.00,
            'raw_payload' => [
                'tax_percentage' => 5,
                'tax_included' => true,
                'total_discount' => 10.00,
            ],
        ]);

        app(ShiprocketService::class)->createShipmentHandoff($order);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && (float) $request['sub_total'] === 890.00
            && (float) data_get($request['order_items'], '0.selling_price') === 900.00
            && (float) data_get($request['order_items'], '0.discount') === 10.00
            && (float) data_get($request['order_items'], '0.tax') === 5.0);
    }

    public function test_shiprocket_payload_uses_current_variant_tax_mode_over_stale_payload(): void
    {
        config([
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 51515151,
                'shipment_id' => 52525252,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $customer = Customer::create(['name' => 'Current GST Customer', 'phone' => '+917889452229']);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => 'Current GST Customer',
            'phone' => '+917889452229',
            'address1' => 'Sector 7',
            'city' => 'Panchkula',
            'state' => 'Punjab',
            'country' => 'India',
            'pincode' => '160071',
        ]);
        $product = Product::create(['name' => 'Current GST Product', 'sku' => 'CUR-GST', 'status' => 'active']);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'CUR-GST-1',
            'name' => 'Default',
            'price' => 2798.00,
            'gst_rate' => 5,
            'tax_included' => true,
            'total_stock' => 5,
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'order_number' => 'GST-VARIANT-WINS',
            'subtotal' => 2798.00,
            'tax_total' => 133.24,
            'grand_total' => 2798.00,
            'currency' => 'INR',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'sku' => 'CUR-GST-1',
            'name' => 'Current GST Product',
            'quantity' => 1,
            'unit_price' => 2798.00,
            'tax_total' => 133.24,
            'line_total' => 2798.00,
            'raw_payload' => [
                'tax_percentage' => 5,
                'tax_included' => false,
            ],
        ]);

        app(ShiprocketService::class)->createShipmentHandoff($order);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && (float) $request['sub_total'] === 2798.00
            && (float) data_get($request['order_items'], '0.selling_price') === 2798.00
            && (float) data_get($request['order_items'], '0.tax') === 5.0);
    }

    public function test_notification_job_sends_payment_link_email_with_laravel_mailer(): void
    {
        config(['mail.default' => 'array']);

        $customer = Customer::create([
            'name' => 'Email Customer',
            'email' => 'email@example.com',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => '#EMAIL-1',
            'grand_total' => 499.00,
            'currency' => 'INR',
        ]);
        $log = NotificationLog::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'email',
            'event' => 'payment_link',
            'recipient' => 'email@example.com',
            'status' => 'queued',
            'payload' => [
                'order_number' => '#EMAIL-1',
                'amount' => 499.00,
                'currency' => 'INR',
                'payment_link' => 'https://example.test/pay',
            ],
        ]);

        app(SendNotificationJob::class, ['notificationLogId' => $log->id])->handle(app(NotificationService::class));

        $this->assertDatabaseHas('notification_logs', [
            'id' => $log->id,
            'status' => 'sent',
        ]);
        $this->assertSame('laravel_mail', data_get($log->refresh()->provider_response, 'provider'));
    }

    public function test_notification_job_sends_whatsapp_when_configured(): void
    {
        config([
            'services.whatsapp.access_token' => 'wa-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v20.0',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);
        Http::fake([
            'https://graph.facebook.com/v20.0/123456/messages' => Http::response([
                'messages' => [['id' => 'wamid.test']],
            ]),
        ]);

        $customer = Customer::create(['name' => 'WhatsApp Customer', 'phone' => '+919810244068']);
        $order = Order::factory()->create(['customer_id' => $customer->id, 'order_number' => '#WA-1']);
        $log = NotificationLog::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'whatsapp',
            'event' => 'payment_link',
            'recipient' => '+919810244068',
            'status' => 'queued',
            'payload' => [
                'order_number' => '#WA-1',
                'amount' => 299.00,
                'currency' => 'INR',
                'payment_link' => 'https://example.test/pay',
            ],
        ]);

        app(SendNotificationJob::class, ['notificationLogId' => $log->id])->handle(app(NotificationService::class));

        $this->assertDatabaseHas('notification_logs', [
            'id' => $log->id,
            'status' => 'sent',
        ]);
        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer wa-token')
            && $request['messaging_product'] === 'whatsapp'
            && $request['to'] === '919810244068'
            && str_contains($request['text']['body'], 'example.test/pay'));
    }

    public function test_sms_payment_link_notification_truncates_long_product_name(): void
    {
        config([
            'services.smswala.url' => 'https://sms.test/send',
            'services.smswala.key' => 'sms-key',
            'services.smswala.campaign' => 'campaign',
            'services.smswala.routeid' => '1',
            'services.smswala.sender' => 'HITAYU',
            'services.smswala.pe_id' => 'pe-1',
            'services.smswala.templates.payment_link' => 'template',
        ]);

        Http::fake([
            'https://sms.test/send*' => Http::response('SUCCESS', 200),
        ]);

        $customer = Customer::create([
            'name' => 'SMS Customer',
            'phone' => '+919810244068',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => '#SMS-1',
            'grand_total' => 499.00,
            'currency' => 'INR',
        ]);
        $productName = str_repeat('A', 51);
        $log = NotificationLog::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => 'sms',
            'event' => 'payment_link',
            'recipient' => '+919810244068',
            'status' => 'queued',
            'payload' => [
                'customer_name' => 'SMS Customer',
                'product_name' => $productName,
                'reference_number' => '#SMS-1',
                'amount' => 499.00,
                'payment_link' => 'https://example.test/pay',
            ],
        ]);

        app(SendNotificationJob::class, ['notificationLogId' => $log->id])->handle(app(NotificationService::class));

        $this->assertDatabaseHas('notification_logs', [
            'id' => $log->id,
            'status' => 'sent',
        ]);
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://sms.test/send')
            && str_contains($request['msg'], Str::limit($productName, 30, '...')));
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

    public function test_payu_webhook_requires_valid_hash(): void
    {
        Queue::fake();
        config([
            'services.payu.key' => 'payu-key',
            'services.payu.salt' => 'payu-salt',
        ]);

        $payload = $this->payuWebhookPayload(
            txnid: 'payu-order-1',
            amount: 499.00,
            mihpayid: 'mih-1',
            hash: 'invalid'
        );

        $this->postJson('/api/webhooks/payment/payu', $payload)->assertUnauthorized();

        $this->assertDatabaseCount('payment_webhook_events', 0);
        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
    }

    public function test_payu_webhook_is_processed_immediately_when_hash_is_valid(): void
    {
        Queue::fake();
        config([
            'services.payu.key' => 'payu-key',
            'services.payu.salt' => 'payu-salt',
        ]);

        $order = Order::factory()->create([
            'grand_total' => 499.00,
            'payment_status' => PaymentStatus::Pending,
        ]);
        PaymentLink::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'link_id' => 'payu-order-1',
            'url' => 'https://example.test/payu',
            'amount' => 499.00,
            'status' => 'sent',
        ]);
        $payload = $this->payuWebhookPayload('payu-order-1', 499.00, 'mih-1');

        $this->postJson('/api/webhooks/payment/payu', $payload)
            ->assertOk()
            ->assertJson(['status' => 'processed']);

        $this->assertDatabaseHas('payment_webhook_events', [
            'provider' => 'payu',
            'provider_event_id' => 'mih-1',
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'provider' => 'payu',
            'provider_payment_id' => 'mih-1',
            'provider_order_id' => 'payu-order-1',
            'status' => 'paid',
            'amount' => 499.00,
        ]);
        $this->assertNotNull(PaymentWebhookEvent::query()->where('provider_event_id', 'mih-1')->value('processed_at'));
        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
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

    public function test_payu_webhook_processing_marks_matching_order_paid(): void
    {
        config([
            'services.payu.key' => 'payu-key',
            'services.payu.salt' => 'payu-salt',
        ]);

        $order = Order::factory()->create([
            'grand_total' => 499.00,
            'payment_status' => PaymentStatus::Pending,
        ]);
        $paymentLink = PaymentLink::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'link_id' => 'payu-order-1',
            'url' => 'https://example.test/payu',
            'amount' => 499.00,
            'status' => 'sent',
        ]);
        $event = PaymentWebhookEvent::create([
            'provider' => 'payu',
            'provider_event_id' => 'mih-1',
            'event_type' => 'payment.received',
            'payload' => $this->payuWebhookPayload($paymentLink->link_id, 499.00, 'mih-1'),
        ]);

        app(PaymentGatewayService::class)->process($event);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'provider' => 'payu',
            'provider_payment_id' => 'mih-1',
            'provider_order_id' => 'payu-order-1',
            'status' => 'paid',
            'amount' => 499.00,
        ]);
        $this->assertDatabaseHas('payment_links', [
            'id' => $paymentLink->id,
            'status' => 'paid',
        ]);
        $this->assertSame(PaymentStatus::Paid, $order->refresh()->payment_status);
    }

    public function test_payu_webhook_processing_rejects_amount_mismatch(): void
    {
        config([
            'services.payu.key' => 'payu-key',
            'services.payu.salt' => 'payu-salt',
        ]);

        $order = Order::factory()->create([
            'grand_total' => 499.00,
            'payment_status' => PaymentStatus::Pending,
        ]);
        $paymentLink = PaymentLink::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'link_id' => 'payu-order-1',
            'url' => 'https://example.test/payu',
            'amount' => 499.00,
            'status' => 'sent',
        ]);
        $event = PaymentWebhookEvent::create([
            'provider' => 'payu',
            'provider_event_id' => 'mih-1',
            'event_type' => 'payment.received',
            'payload' => $this->payuWebhookPayload($paymentLink->link_id, 1.00, 'mih-1'),
        ]);

        app(PaymentGatewayService::class)->process($event);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'provider' => 'payu',
            'provider_payment_id' => 'mih-1',
            'status' => 'failed',
            'amount' => 1.00,
        ]);
        $this->assertDatabaseHas('payment_links', [
            'id' => $paymentLink->id,
            'status' => 'failed',
        ]);
        $this->assertSame(PaymentStatus::Pending, $order->refresh()->payment_status);
    }

    public function test_partial_gateway_payment_creates_cod_shiprocket_handoff_without_marking_order_paid(): void
    {
        config([
            'services.shiprocket.base_url' => 'https://shiprocket.test/v1/external',
            'services.shiprocket.email' => 'api@example.com',
            'services.shiprocket.password' => 'secret',
            'services.shiprocket.pickup_location' => 'Home',
            'services.shiprocket.create_orders_enabled' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 53535353,
                'shipment_id' => 54545454,
                'status' => 'NEW',
                'status_code' => 1,
            ]),
        ]);

        $order = Order::factory()->create([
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
        $event = PaymentWebhookEvent::create([
            'provider' => 'cashfree',
            'provider_event_id' => 'partial-987654321',
            'event_type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'payload' => $this->cashfreeWebhookPayload(299.00),
        ]);

        app(PaymentGatewayService::class)->process($event);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'provider_payment_id' => '987654321',
            'provider_order_id' => 'cf_order_1',
            'status' => 'paid',
            'amount' => 299.00,
        ]);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
        ]);
        $this->assertSame(PaymentStatus::Authorized, $order->refresh()->payment_status);
        $this->assertSame(OrderStatus::ShipmentCreated, $order->status);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && $request['payment_method'] === 'COD'
            && (float) $request['sub_total'] === 700.00
            && str_contains((string) $request['comment'], 'Advance paid: Rs.299')
            && str_contains((string) $request['comment'], 'Balance to collect (COD): Rs.700'));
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
                    'cf_payment_id' => '987654321',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => $amount,
                    'payment_currency' => 'INR',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payuWebhookPayload(string $txnid, float $amount, string $mihpayid, ?string $hash = null): array
    {
        $payload = [
            'key' => 'payu-key',
            'txnid' => $txnid,
            'amount' => number_format($amount, 2, '.', ''),
            'productinfo' => 'Order #PAYU',
            'firstname' => 'Customer',
            'email' => 'customer@example.com',
            'status' => 'success',
            'mihpayid' => $mihpayid,
            'bank_ref_num' => 'UPI123456',
        ];

        $payload['hash'] = $hash ?? hash('sha512', implode('|', [
            'payu-salt',
            'success',
            '', '', '', '', '', '', '', '', '', '',
            'customer@example.com',
            'Customer',
            'Order #PAYU',
            number_format($amount, 2, '.', ''),
            $txnid,
            'payu-key',
        ]));

        return $payload;
    }
}
