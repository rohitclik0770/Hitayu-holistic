<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\EcommerceChannel;
use App\Models\IntegrationSetting;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\IvrCallService;
use App\Services\IvrOrderMutationService;
use App\Services\OrderEditService;
use App\Services\OrderItemPriceDisplayService;
use App\Services\OrderWorkflowService;
use App\Services\PaymentLinkDeliveryService;
use App\Services\PaymentSettlementService;
use App\Services\ShiprocketService;
use App\Services\ShopifyGraphqlClient;
use App\Services\ShopifyOrderEditSyncService;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderPageArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_order_index_through_policy_and_service_layer(): void
    {
        $user = $this->crmAdminUser();
        $order = Order::factory()->create(['order_number' => '#9001']);

        $this->actingAs($user)
            ->get(route('orders'))
            ->assertOk()
            ->assertSee('table datatable', false)
            ->assertSee('data-yajra-url', false)
            ->assertDontSee('&laquo; Previous', false);

        $this->actingAs($user)
            ->getJson(route('orders', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_cancelled_with_remarks_segment_only_shows_cancelled_orders_with_notes(): void
    {
        $user = $this->crmAdminUser();
        $cancelledWithRemarks = Order::factory()->create([
            'order_number' => '#CANCEL-REMARKS',
            'status' => OrderStatus::Cancelled,
            'notes' => 'Customer cancelled after follow-up call.',
        ]);
        $cancelledWithoutRemarks = Order::factory()->create([
            'order_number' => '#CANCEL-EMPTY',
            'status' => OrderStatus::Cancelled,
            'notes' => '',
        ]);
        $confirmedWithRemarks = Order::factory()->create([
            'order_number' => '#CONFIRMED-REMARKS',
            'status' => OrderStatus::Confirmed,
            'notes' => 'Customer confirmed order.',
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('sales.cancelled-with-remarks', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        $response->assertSee($cancelledWithRemarks->order_number);
        $response->assertDontSee($cancelledWithoutRemarks->order_number);
        $response->assertDontSee($confirmedWithRemarks->order_number);
    }

    public function test_paid_shopify_order_without_payment_records_uses_discounted_total_as_paid_baseline(): void
    {
        $order = Order::factory()->create([
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => 799.00,
            'discount_total' => 79.90,
            'grand_total' => 719.10,
        ]);

        $this->assertSame(719.10, $order->paidBaselineAmount());
    }

    public function test_paid_shopify_order_edit_only_treats_new_items_as_unpaid_balance(): void
    {
        $customer = Customer::create([
            'name' => 'Paid Shopify Buyer',
            'phone' => '+919876543210',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'shopify',
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => 799.00,
            'discount_total' => 79.90,
            'grand_total' => 719.10,
            'raw_payload' => [
                'financial_status' => 'paid',
                'total_price' => '719.10',
                'total_discounts' => '79.90',
                'taxes_included' => true,
            ],
        ]);
        $paidItem = OrderItem::create([
            'order_id' => $order->id,
            'shopify_line_item_id' => 'shopify-line-1',
            'name' => 'Already Paid Product',
            'sku' => 'PAID-1',
            'quantity' => 1,
            'unit_price' => 799.00,
            'line_total' => 799.00,
            'tax_total' => 34.24,
            'raw_payload' => [
                'total_discount' => 79.90,
                'tax_percentage' => 5,
                'tax_included' => true,
            ],
        ]);

        $updated = app(OrderEditService::class)->update($order, [
            'customer_name' => 'Paid Shopify Buyer',
            'customer_phone' => '+919876543210',
            'payment_action' => 'save_only',
            'remarks' => 'Added one new product.',
            'shipping_total' => 0,
            'items' => [
                [
                    'id' => $paidItem->id,
                    'shopify_line_item_id' => 'shopify-line-1',
                    'name' => 'Already Paid Product',
                    'sku' => 'PAID-1',
                    'quantity' => 1,
                    'unit_price' => 799.00,
                    'discount' => 0,
                ],
                [
                    'name' => 'New Added Product',
                    'sku' => 'NEW-1',
                    'quantity' => 1,
                    'unit_price' => 200.00,
                    'discount' => 0,
                ],
            ],
        ]);

        $this->assertSame(919.10, (float) $updated->grand_total);
        $this->assertSame(719.10, $updated->paidBaselineAmount());
        $this->assertSame(200.00, $updated->pendingAmount());
    }

    public function test_paid_shopify_order_uses_imported_paid_total_when_stored_baseline_was_overwritten(): void
    {
        $order = Order::factory()->create([
            'source' => 'shopify',
            'payment_status' => PaymentStatus::Paid,
            'grand_total' => 1678.95,
            'raw_payload' => [
                'financial_status' => 'paid',
                'total_price' => '679.95',
                'paid_baseline_amount' => 1678.95,
            ],
        ]);

        $this->assertSame(679.95, $order->paidBaselineAmount());
        $this->assertSame(999.00, $order->pendingAmount());
    }

    public function test_paid_shopify_order_uses_discounted_current_total_as_paid_baseline_before_line_gross(): void
    {
        $order = Order::factory()->create([
            'source' => 'shopify',
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => 1298.00,
            'discount_total' => 129.80,
            'grand_total' => 1168.20,
            'raw_payload' => [
                'financial_status' => 'paid',
                'current_total_price' => '1168.20',
                'total_price' => '1168.20',
            ],
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'shopify_line_item_id' => 'discounted-shopify-line',
            'name' => '3-in-1 Ayurvedic Hair Oil',
            'sku' => 'HAIROIL-2',
            'quantity' => 1,
            'unit_price' => 1298.00,
            'line_total' => 1298.00,
            'tax_total' => 55.63,
            'raw_payload' => [
                'discount_allocations' => [
                    ['amount' => '129.80'],
                ],
            ],
        ]);

        $this->assertSame(1168.20, $order->paidBaselineAmount());
        $this->assertSame(0.00, $order->pendingAmount());
    }

    public function test_order_edit_partial_payment_defers_shiprocket_update_until_payment_is_captured(): void
    {
        config(['services.notifications.payment_links_enabled' => false]);

        $customer = Customer::create([
            'name' => 'Deferred Shiprocket Buyer',
            'phone' => '+919876543210',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'shopify',
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => 1000.00,
            'grand_total' => 1000.00,
            'raw_payload' => [
                'financial_status' => 'paid',
                'current_total_price' => '1000.00',
                'total_price' => '1000.00',
            ],
        ]);
        $paidItem = OrderItem::create([
            'order_id' => $order->id,
            'shopify_line_item_id' => 'paid-shopify-line',
            'name' => 'Paid Shopify Product',
            'sku' => 'PAID-SKU',
            'quantity' => 1,
            'unit_price' => 1000.00,
            'line_total' => 1000.00,
            'raw_payload' => [
                'tax_included' => true,
            ],
        ]);
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'shiprocket_order_id' => 'SR-EDIT-1001',
            'current_status' => ShipmentStatus::Created,
        ]);
        $newProduct = Product::create([
            'name' => 'New Paid Later Product',
            'sku' => 'NEW-SKU',
            'status' => 'active',
        ]);
        $newVariant = ProductVariant::create([
            'product_id' => $newProduct->id,
            'sku' => 'NEW-SKU',
            'name' => 'Default',
            'price' => 500.00,
            'total_stock' => 10,
        ]);
        $paymentLink = PaymentLink::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'provider' => 'payu',
            'url' => 'https://pay.test/link',
            'amount' => 450.00,
            'status' => 'created',
        ]);

        $this->mock(PaymentLinkDeliveryService::class, function ($mock) use ($paymentLink): void {
            $mock->shouldReceive('create')->once()->andReturn($paymentLink);
            $mock->shouldReceive('send')->zeroOrMoreTimes();
        });
        $shiprocketService = $this->spy(ShiprocketService::class);

        $updated = app(OrderEditService::class)->update($order, [
            'customer_name' => 'Deferred Shiprocket Buyer',
            'customer_phone' => '+919876543210',
            'payment_action' => 'partial_payment',
            'payment_amount' => 450.00,
            'send_payment_link' => false,
            'remarks' => 'Added product, collect advance first.',
            'shipping_total' => 0,
            'items' => [
                [
                    'id' => $paidItem->id,
                    'shopify_line_item_id' => 'paid-shopify-line',
                    'name' => 'Paid Shopify Product',
                    'sku' => 'PAID-SKU',
                    'quantity' => 1,
                    'unit_price' => 1000.00,
                    'discount' => 0,
                ],
                [
                    'product_id' => $newProduct->id,
                    'product_variant_id' => $newVariant->id,
                    'name' => 'New Paid Later Product',
                    'sku' => 'NEW-SKU',
                    'quantity' => 1,
                    'unit_price' => 500.00,
                    'discount' => 0,
                ],
            ],
        ]);

        $shiprocketService->shouldNotHaveReceived('syncShipmentUpdate');
        $this->assertTrue((bool) data_get($updated->raw_payload, 'shiprocket_sync_pending_after_payment'));

        $payment = Payment::create([
            'order_id' => $updated->id,
            'provider' => 'payu',
            'provider_payment_id' => 'PAYU-EDIT-1001',
            'amount' => 450.00,
            'currency' => 'INR',
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        $shiprocketService->shouldReceive('createShipmentHandoff')->andReturn($shipment->refresh());
        $shiprocketService->shouldReceive('syncShipmentUpdate')->andReturn($shipment->refresh());

        app(PaymentSettlementService::class)->settleSuccessfulPayment($updated->refresh(), $payment);

        $settled = $updated->refresh();

        $this->assertFalse((bool) data_get($settled->raw_payload, 'shiprocket_sync_pending_after_payment'));
        $this->assertSame(50.00, (float) data_get($settled->raw_payload, 'balance_amount'));
        $this->assertSame(PaymentStatus::Authorized, $settled->payment_status);
    }

    public function test_deferred_shiprocket_sync_stays_pending_after_payment_when_creation_toggle_is_off(): void
    {
        config([
            'services.notifications.payment_links_enabled' => false,
            'services.shiprocket.create_orders_enabled' => false,
        ]);

        $customer = Customer::create([
            'name' => 'Toggle Off Buyer',
            'phone' => '+919876543210',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'shopify',
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 1500.00,
            'grand_total' => 1500.00,
            'raw_payload' => [
                'shiprocket_sync_pending_after_payment' => true,
            ],
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Toggle Off Product',
            'sku' => 'TOGGLE-OFF',
            'quantity' => 1,
            'unit_price' => 1500.00,
            'line_total' => 1500.00,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'provider_payment_id' => 'PAYU-TOGGLE-OFF',
            'amount' => 1500.00,
            'currency' => 'INR',
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        app(PaymentSettlementService::class)->settleSuccessfulPayment($order, $payment);

        $settled = $order->refresh();
        $shipment = $settled->shipment()->first();

        $this->assertTrue((bool) data_get($settled->raw_payload, 'shiprocket_sync_pending_after_payment'));
        $this->assertInstanceOf(Shipment::class, $shipment);
        $this->assertNull($shipment->shiprocket_order_id);
        $this->assertNull($shipment->shipment_id);
        $this->assertNull($shipment->awb_code);
    }

    public function test_deferred_shiprocket_sync_updates_existing_shiprocket_order_even_when_creation_toggle_is_off(): void
    {
        config([
            'services.notifications.payment_links_enabled' => false,
            'services.shiprocket.create_orders_enabled' => false,
        ]);

        $customer = Customer::create([
            'name' => 'Existing Shiprocket Buyer',
            'phone' => '+919876543210',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'shopify',
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 1500.00,
            'grand_total' => 1500.00,
            'raw_payload' => [
                'shiprocket_sync_pending_after_payment' => true,
            ],
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Existing Shiprocket Product',
            'sku' => 'EXIST-SR',
            'quantity' => 1,
            'unit_price' => 1500.00,
            'line_total' => 1500.00,
        ]);
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'shiprocket_order_id' => 'SR-EXISTING-1001',
            'shipment_id' => 'SHIP-EXISTING-1001',
            'current_status' => ShipmentStatus::Created,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'provider_payment_id' => 'PAYU-EXISTING-SR',
            'amount' => 1500.00,
            'currency' => 'INR',
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        $shiprocketService = $this->mock(ShiprocketService::class);
        $shiprocketService->shouldReceive('syncShipmentUpdate')->andReturn($shipment);
        $shiprocketService->shouldNotReceive('createShipmentHandoff');

        app(PaymentSettlementService::class)->settleSuccessfulPayment($order, $payment);

        $settled = $order->refresh();

        $this->assertFalse((bool) data_get($settled->raw_payload, 'shiprocket_sync_pending_after_payment'));
        $this->assertNotNull(data_get($settled->raw_payload, 'shiprocket_synced_after_payment_at'));
        $this->assertSame('SR-EXISTING-1001', $shipment->refresh()->shiprocket_order_id);
    }

    public function test_order_edit_does_not_sync_shopify_when_toggle_is_off(): void
    {
        $customer = Customer::create(['name' => 'Shopify Toggle Off', 'phone' => '+919876543210']);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'shopify',
            'shopify_order_id' => '8432451387692',
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => 1000,
            'grand_total' => 1000,
            'raw_payload' => [
                'financial_status' => 'paid',
                'current_total_price' => '1000.00',
                'total_price' => '1000.00',
            ],
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'shopify_line_item_id' => '24335590195500',
            'name' => 'Paid Shopify Product',
            'sku' => 'PAID-SHOPIFY',
            'quantity' => 1,
            'unit_price' => 1000,
            'line_total' => 1000,
            'raw_payload' => ['tax_included' => true],
        ]);

        $this->mock(ShopifyOrderEditSyncService::class, function ($mock): void {
            $mock->shouldNotReceive('sync');
        });

        app(OrderEditService::class)->update($order, [
            'customer_name' => 'Shopify Toggle Off',
            'customer_phone' => '+919876543210',
            'payment_action' => 'save_only',
            'sync_shopify' => false,
            'remarks' => 'Local CRM edit only.',
            'shipping_total' => 0,
            'items' => [[
                'id' => $item->id,
                'shopify_line_item_id' => '24335590195500',
                'name' => 'Paid Shopify Product',
                'sku' => 'PAID-SHOPIFY',
                'quantity' => 1,
                'unit_price' => 1000,
                'discount' => 0,
            ]],
        ]);

        $this->assertNull(data_get($order->refresh()->raw_payload, 'shopify_order_edit_sync'));
    }

    public function test_order_edit_syncs_shopify_when_toggle_is_on(): void
    {
        config(['services.shopify.order_edit_sync_enabled' => true]);

        $customer = Customer::create(['name' => 'Shopify Toggle On', 'phone' => '+919876543210']);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'shopify',
            'shopify_order_id' => '8432451387692',
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => 1000,
            'grand_total' => 1000,
            'raw_payload' => [
                'financial_status' => 'paid',
                'current_total_price' => '1000.00',
                'total_price' => '1000.00',
            ],
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'shopify_line_item_id' => '24335590195500',
            'name' => 'Paid Shopify Product',
            'sku' => 'PAID-SHOPIFY',
            'quantity' => 1,
            'unit_price' => 1000,
            'line_total' => 1000,
            'raw_payload' => ['tax_included' => true],
        ]);

        $this->mock(ShopifyOrderEditSyncService::class, function ($mock) use ($order): void {
            $mock->shouldReceive('sync')->once()->andReturn($order->refresh());
        });

        app(OrderEditService::class)->update($order, [
            'customer_name' => 'Shopify Toggle On',
            'customer_phone' => '+919876543210',
            'payment_action' => 'save_only',
            'sync_shopify' => true,
            'remarks' => 'Sync CRM edit to Shopify.',
            'shipping_total' => 0,
            'items' => [[
                'id' => $item->id,
                'shopify_line_item_id' => '24335590195500',
                'name' => 'Paid Shopify Product',
                'sku' => 'PAID-SHOPIFY',
                'quantity' => 1,
                'unit_price' => 1000,
                'discount' => 0,
            ]],
        ]);
    }

    public function test_order_edit_does_not_sync_non_shopify_order_even_when_requested(): void
    {
        config(['services.shopify.order_edit_sync_enabled' => true]);

        $customer = Customer::create(['name' => 'IVR Sync Blocked', 'phone' => '+919876543210']);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'ivr',
            'shopify_order_id' => '8432451387692',
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 1000,
            'grand_total' => 1000,
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'name' => 'IVR Product',
            'sku' => 'IVR-ONLY',
            'quantity' => 1,
            'unit_price' => 1000,
            'line_total' => 1000,
            'raw_payload' => ['source' => 'ivr_console'],
        ]);

        $this->mock(ShopifyOrderEditSyncService::class, function ($mock): void {
            $mock->shouldNotReceive('sync');
        });

        app(OrderEditService::class)->update($order, [
            'customer_name' => 'IVR Sync Blocked',
            'customer_phone' => '+919876543210',
            'payment_action' => 'save_only',
            'sync_shopify' => true,
            'remarks' => 'This must stay local.',
            'shipping_total' => 0,
            'items' => [[
                'id' => $item->id,
                'name' => 'IVR Product',
                'sku' => 'IVR-ONLY',
                'quantity' => 1,
                'unit_price' => 1000,
                'discount' => 0,
            ]],
        ]);

        $this->assertNull(data_get($order->refresh()->raw_payload, 'shopify_order_edit_sync'));
    }

    public function test_shopify_order_edit_sync_uses_graphql_order_edit_without_payment_mutations(): void
    {
        config(['services.shopify.order_edit_sync_enabled' => true]);

        $customer = Customer::create(['name' => 'GraphQL Sync Buyer', 'phone' => '+919876543210']);
        $product = Product::create(['name' => 'GraphQL Product', 'sku' => 'GQL', 'status' => 'active']);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'shopify_variant_id' => '50682350272812',
            'name' => 'Default',
            'sku' => 'GQL-1',
            'price' => 500,
            'total_stock' => 10,
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'source' => 'shopify',
            'shopify_order_id' => '8432451387692',
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 1500,
            'grand_total' => 1500,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'shopify_line_item_id' => '24335590195500',
            'name' => 'Existing Shopify Product',
            'sku' => 'EXISTING',
            'quantity' => 2,
            'unit_price' => 500,
            'line_total' => 1000,
            'raw_payload' => ['preserved_shopify_commercials' => true],
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'name' => 'GraphQL Product',
            'sku' => 'GQL-1',
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
            'raw_payload' => ['source' => 'crm_order_edit'],
        ]);

        $queries = [];
        $this->mock(ShopifyGraphqlClient::class, function ($mock) use (&$queries): void {
            $mock->shouldReceive('query')->times(4)->andReturnUsing(function (string $query, array $variables) use (&$queries): array {
                $queries[] = $query;

                if (str_contains($query, 'orderEditBegin')) {
                    return ['data' => ['orderEditBegin' => ['calculatedOrder' => ['id' => 'gid://shopify/CalculatedOrder/1'], 'userErrors' => []]]];
                }

                if (str_contains($query, 'orderEditSetQuantity')) {
                    return ['data' => ['orderEditSetQuantity' => ['calculatedLineItem' => ['id' => 'gid://shopify/CalculatedLineItem/1', 'quantity' => $variables['quantity']], 'userErrors' => []]]];
                }

                if (str_contains($query, 'orderEditAddVariant')) {
                    return ['data' => ['orderEditAddVariant' => ['calculatedLineItem' => ['id' => 'gid://shopify/CalculatedLineItem/2', 'quantity' => $variables['quantity']], 'userErrors' => []]]];
                }

                return ['data' => ['orderEditCommit' => ['order' => ['id' => 'gid://shopify/Order/8432451387692', 'name' => '#H61713', 'displayFinancialStatus' => 'PENDING'], 'userErrors' => []]]];
            });
        });

        app(ShopifyOrderEditSyncService::class)->sync($order);

        $result = $order->refresh()->raw_payload['shopify_order_edit_sync'] ?? [];

        $this->assertSame('synced', $result['status']);
        $this->assertStringContainsString('orderEditBegin', implode("\n", $queries));
        $this->assertStringContainsString('orderEditSetQuantity', implode("\n", $queries));
        $this->assertStringContainsString('orderEditAddVariant', implode("\n", $queries));
        $this->assertStringContainsString('orderEditCommit', implode("\n", $queries));
        $this->assertStringNotContainsString('markAsPaid', implode("\n", $queries));
        $this->assertStringNotContainsString('payment', strtolower(implode("\n", $queries)));
    }

    public function test_order_item_price_display_respects_gst_included_and_excluded_prices(): void
    {
        $order = Order::factory()->create([
            'subtotal' => 799.00,
            'discount_total' => 0,
            'tax_total' => 38.05,
            'grand_total' => 799.00,
        ]);

        $includedItem = OrderItem::create([
            'order_id' => $order->id,
            'name' => 'GST Included Item',
            'quantity' => 1,
            'unit_price' => 799.00,
            'line_total' => 799.00,
            'tax_total' => 38.05,
            'raw_payload' => [
                'tax_percentage' => 5,
                'tax_included' => true,
            ],
        ]);

        $excludedItem = OrderItem::create([
            'order_id' => $order->id,
            'name' => 'GST Excluded Item',
            'quantity' => 1,
            'unit_price' => 399.00,
            'line_total' => 399.00,
            'tax_total' => 19.95,
            'raw_payload' => [
                'tax_percentage' => 5,
                'tax_included' => false,
            ],
        ]);

        $display = app(OrderItemPriceDisplayService::class);

        $included = $display->forItem($includedItem, $order);
        $excluded = $display->forItem($excludedItem, $order);

        $this->assertSame(760.95, $included['unit_price']);
        $this->assertSame(38.05, $included['tax_total']);
        $this->assertSame(799.00, $included['total']);
        $this->assertSame(399.00, $excluded['unit_price']);
        $this->assertSame(19.95, $excluded['tax_total']);
        $this->assertSame(418.95, $excluded['total']);
    }

    public function test_order_item_price_display_calculates_shiprocket_style_discount_breakup(): void
    {
        $order = Order::factory()->create([
            'subtotal' => 750.00,
            'discount_total' => 75.00,
            'tax_total' => 32.14,
            'grand_total' => 675.00,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Discounted GST Included Item',
            'quantity' => 1,
            'unit_price' => 750.00,
            'line_total' => 750.00,
            'tax_total' => 32.14,
            'raw_payload' => [
                'tax_percentage' => 5,
                'tax_included' => true,
                'total_discount' => 75.00,
            ],
        ]);

        $display = app(OrderItemPriceDisplayService::class)->forItem($item, $order);

        $this->assertSame(714.29, $display['unit_price']);
        $this->assertSame(71.43, $display['discount_total']);
        $this->assertSame(32.14, $display['tax_total']);
        $this->assertSame(675.00, $display['total']);
    }

    public function test_order_item_price_display_uses_current_variant_tax_mode_over_stale_payload(): void
    {
        $product = Product::create([
            'name' => 'Current GST Product',
            'sku' => 'CUR-GST',
            'status' => 'active',
            'gst_rate' => 5,
            'tax_included' => false,
        ]);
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
            'subtotal' => 2798.00,
            'discount_total' => 0,
            'tax_total' => 133.24,
            'grand_total' => 2798.00,
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'name' => 'Current GST Product',
            'quantity' => 1,
            'unit_price' => 2798.00,
            'line_total' => 2798.00,
            'tax_total' => 133.24,
            'raw_payload' => [
                'tax_percentage' => 5,
                'tax_included' => false,
            ],
        ]);

        $display = app(OrderItemPriceDisplayService::class)->forItem($item, $order);

        $this->assertTrue($display['tax_included']);
        $this->assertSame(2664.76, $display['unit_price']);
        $this->assertSame(2798.00, $display['total']);
    }

    public function test_sales_order_submenu_routes_render_real_order_datatable(): void
    {
        $user = $this->crmAdminUser();
        $order = Order::factory()->create([
            'order_number' => '#9002',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($user)
            ->get(route('sales.confirmed-orders'))
            ->assertOk()
            ->assertSee('Confirmed Orders')
            ->assertSee('table datatable', false)
            ->assertSee('data-yajra-url', false)
            ->assertDontSee('Reserved CRM module');

        $this->actingAs($user)
            ->getJson(route('sales.confirmed-orders', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_shipment_summary_distinguishes_local_placeholder_from_real_shiprocket_order(): void
    {
        $user = $this->crmAdminUser();

        $unpushedOrder = Order::factory()->create(['order_number' => '#9050']);
        Shipment::create([
            'order_id' => $unpushedOrder->id,
            'current_status' => ShipmentStatus::Created,
        ]);

        $pushedOrder = Order::factory()->create(['order_number' => '#9051']);
        Shipment::create([
            'order_id' => $pushedOrder->id,
            'shiprocket_order_id' => '123456',
            'awb_code' => 'AWB123',
            'current_status' => ShipmentStatus::AwbAssigned,
        ]);

        $noShipmentOrder = Order::factory()->create(['order_number' => '#9052']);

        $response = $this->actingAs($user)
            ->getJson(route('orders', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');

        $rowFor = fn (string $orderNumber): array => collect($response)
            ->first(fn (array $row): bool => str_contains($row['order_summary'], $orderNumber));

        $this->assertSame('Not Pushed', $rowFor('#9050')['shipment_summary']);
        $this->assertSame('Awb Assigned', $rowFor('#9051')['shipment_summary']);
        $this->assertSame('Not Pushed', $rowFor('#9052')['shipment_summary']);
    }

    public function test_confirmed_orders_show_only_paid_orders(): void
    {
        $user = $this->crmAdminUser();
        $paidOrder = Order::factory()->create([
            'order_number' => '#9101',
            'payment_status' => 'paid',
        ]);
        $unpaidOrder = Order::factory()->create([
            'order_number' => '#9102',
            'payment_status' => 'pending',
        ]);

        $this->actingAs($user)
            ->get(route('sales.confirmed-orders'))
            ->assertOk()
            ->assertDontSee('Unpaid');

        $this->actingAs($user)
            ->getJson(route('sales.confirmed-orders', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertDontSee($unpaidOrder->order_number)
            ->assertDontSee('Call Customer via IVR')
            ->assertDontSee('Pay Now & Convert', false);
    }

    public function test_paid_confirmed_orders_do_not_show_calling_or_assignment_actions(): void
    {
        $user = $this->crmAdminUser();
        $paidOrder = Order::factory()->create([
            'order_number' => '#9103',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($user)
            ->get(route('sales.confirmed-orders', ['payment_status' => 'paid']))
            ->assertOk()
            ->assertDontSee('Call Customer via IVR');

        $this->actingAs($user)
            ->getJson(route('sales.confirmed-orders', ['payment_status' => 'paid', 'draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertSee('View Order')
            ->assertDontSee('Call Customer via IVR')
            ->assertDontSee('Pay Now & Convert', false)
            ->assertDontSee('Assign Staff');
    }

    public function test_unpaid_order_can_be_queued_for_ivr_round_robin_calling(): void
    {
        $user = $this->crmAdminUser();
        $executive = User::factory()->create(['name' => 'IVR Executive']);
        $orderStaffRole = Role::firstOrCreate(['name' => 'order_staff'], ['label' => 'Order Staff']);
        $adminRole = Role::firstOrCreate(['name' => 'admin'], ['label' => 'Administrator']);
        $executive->roles()->attach($orderStaffRole);
        $customer = Customer::create([
            'name' => 'Calling Customer',
            'phone' => '+919999999999',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'payment_status' => 'pending',
        ]);

        IvrAgentProfile::create([
            'user_id' => $executive->id,
            'executive_number' => '+918888888888',
            'is_available' => true,
            'priority' => 1,
            'max_open_calls' => 10,
        ]);
        $adminExecutive = User::factory()->create(['name' => 'Admin Executive']);
        $adminExecutive->roles()->attach([$orderStaffRole->id, $adminRole->id]);
        IvrAgentProfile::create([
            'user_id' => $adminExecutive->id,
            'executive_number' => '+917777777777',
            'is_available' => true,
            'priority' => 0,
            'max_open_calls' => 10,
        ]);

        $this->actingAs($user)
            ->post(route('orders.call-customer', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'assigned_to' => $executive->id,
        ]);

        $this->assertDatabaseHas('ivr_calls', [
            'order_id' => $order->id,
            'assigned_to' => $executive->id,
            'direction' => 'outbound',
            'status' => 'queued',
            'customer_number' => '+919999999999',
        ]);

        $this->assertSame(1, IvrCall::where('order_id', $order->id)->count());
    }

    public function test_abandoned_orders_show_shopify_abandoned_checkout_rows(): void
    {
        $user = $this->crmAdminUser();
        $checkoutCustomer = Customer::create(['name' => 'Checkout Customer', 'email' => 'checkout@example.com']);
        $codCustomer = Customer::create(['name' => 'COD Customer', 'phone' => '9999900000']);
        $checkoutOrder = Order::factory()->create([
            'order_number' => 'CHK-token-123',
            'source' => 'shopify_abandoned_checkout',
            'source_reference' => 'token-123',
            'payment_status' => 'pending',
            'customer_id' => $checkoutCustomer->id,
        ]);
        $codOrder = Order::factory()->create([
            'order_number' => '#COD-9201',
            'source' => 'shopify',
            'payment_status' => 'pending',
            'customer_id' => $codCustomer->id,
            'raw_payload' => [
                'financial_status' => 'pending',
                'payment_gateway_names' => ['Cash on Delivery (COD)'],
            ],
        ]);
        $noContactOrder = Order::factory()->create([
            'order_number' => 'CHK-token-999',
            'source' => 'shopify_abandoned_checkout',
            'source_reference' => 'token-999',
            'payment_status' => 'pending',
        ]);
        $pendingOrder = Order::factory()->create([
            'order_number' => '#9201',
            'source' => 'shopify',
            'payment_status' => 'pending',
        ]);
        $paidOrder = Order::factory()->create([
            'order_number' => '#9202',
            'source' => 'shopify',
            'payment_status' => 'paid',
            'raw_payload' => [
                'payment_gateway_names' => ['Cash on Delivery (COD)'],
            ],
        ]);

        $this->actingAs($user)
            ->get(route('sales.abandoned-orders'))
            ->assertOk()
            ->assertSee('Abandoned & COD Orders')
            ->assertSee('Abandoned')
            ->assertSee('COD');

        $this->actingAs($user)
            ->getJson(route('sales.abandoned-orders', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($checkoutOrder->order_number)
            ->assertSee($codOrder->order_number)
            ->assertDontSee($noContactOrder->order_number)
            ->assertDontSee($pendingOrder->order_number)
            ->assertDontSee($paidOrder->order_number);

        $this->actingAs($user)
            ->getJson(route('sales.abandoned-orders', ['recovery_type' => 'abandoned', 'draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($checkoutOrder->order_number)
            ->assertDontSee($codOrder->order_number);

        $this->actingAs($user)
            ->getJson(route('sales.abandoned-orders', ['recovery_type' => 'cod', 'draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($codOrder->order_number)
            ->assertDontSee($checkoutOrder->order_number);
    }

    public function test_order_index_can_filter_orders_by_channel(): void
    {
        $user = $this->crmAdminUser();
        $primaryChannel = EcommerceChannel::create([
            'provider' => 'shopify',
            'code' => 'store-one',
            'name' => 'Store One',
            'store_domain' => 'store-one.myshopify.com',
        ]);
        $secondaryChannel = EcommerceChannel::create([
            'provider' => 'shopify',
            'code' => 'store-two',
            'name' => 'Store Two',
            'store_domain' => 'store-two.myshopify.com',
        ]);
        $primaryOrder = Order::factory()->create([
            'order_number' => '#CHAN-1',
            'channel_id' => $primaryChannel->id,
        ]);
        $secondaryOrder = Order::factory()->create([
            'order_number' => '#CHAN-2',
            'channel_id' => $secondaryChannel->id,
        ]);

        $this->actingAs($user)
            ->get(route('orders', ['channel_id' => $primaryChannel->id]))
            ->assertOk()
            ->assertSee('Store One')
            ->assertSee('Store Two')
            ->assertSee('All Channels');

        $this->actingAs($user)
            ->getJson(route('orders', ['channel_id' => $primaryChannel->id, 'draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($primaryOrder->order_number)
            ->assertDontSee($secondaryOrder->order_number);
    }

    public function test_cod_recovery_row_exposes_customer_response_actions(): void
    {
        $user = $this->crmAdminUser();
        $codCustomer = Customer::create(['name' => 'COD Recovery Customer', 'phone' => '9999911111']);
        $codOrder = Order::factory()->create([
            'order_number' => '#COD-9301',
            'source' => 'shopify',
            'payment_status' => 'pending',
            'customer_id' => $codCustomer->id,
            'raw_payload' => [
                'financial_status' => 'pending',
                'payment_gateway_names' => ['Cash on Delivery (COD)'],
            ],
        ]);

        $this->actingAs($user)
            ->getJson(route('sales.abandoned-orders', ['recovery_type' => 'cod', 'draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($codOrder->order_number)
            ->assertSee('Pay Later')
            ->assertSee('Record Partial')
            ->assertSee('Rejected by Customer', false);
    }

    public function test_cod_pay_later_confirms_order_and_creates_shipment_handoff(): void
    {
        $user = $this->crmAdminUser();
        $order = Order::factory()->create([
            'payment_status' => 'pending',
            'source' => 'shopify',
            'raw_payload' => [
                'payment_gateway_names' => ['Cash on Delivery (COD)'],
            ],
        ]);

        $this->actingAs($user)
            ->post(route('orders.pay-later', $order), [
                'remarks' => 'Customer confirmed COD.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'pending',
            'status' => 'SHIPMENT_CREATED',
        ]);
        $this->assertContains('converted_to_order', $order->refresh()->tags);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'current_status' => 'created',
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'to_status' => 'CONFIRMED',
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'to_status' => 'SHIPMENT_CREATED',
        ]);
    }

    public function test_cod_pay_later_can_create_shiprocket_order_from_crm_when_enabled(): void
    {
        config()->set('services.shiprocket.base_url', 'https://shiprocket.test/v1/external');
        config()->set('services.shiprocket.email', 'api@example.com');
        config()->set('services.shiprocket.password', 'secret');
        config()->set('services.shiprocket.pickup_location', 'Home');
        config()->set('services.shiprocket.create_orders_enabled', true);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 16161616,
                'shipment_id' => 15151515,
                'status' => 'NEW',
                'status_code' => 1,
                'awb_code' => null,
                'courier_company_id' => null,
                'courier_name' => null,
            ]),
        ]);

        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'Ramesh Kumar',
            'email' => 'ramesh@example.com',
            'phone' => '9876543210',
        ]);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'order_number' => '#COD-9401',
            'payment_status' => 'pending',
            'subtotal' => 999,
            'grand_total' => 999,
            'source' => 'shopify',
            'raw_payload' => [
                'payment_gateway_names' => ['Cash on Delivery (COD)'],
            ],
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Ayurvedic Oil',
            'sku' => 'OIL-1',
            'quantity' => 1,
            'unit_price' => 999,
            'line_total' => 999,
            'raw_payload' => ['grams' => 500],
        ]);

        $this->actingAs($user)
            ->post(route('orders.pay-later', $order), [
                'remarks' => 'Customer confirmed COD.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'shiprocket_order_id' => '16161616',
            'shipment_id' => '15151515',
            'current_status' => 'created',
            'current_shipping_status' => 'NEW',
            'shiprocket_status_id' => 1,
        ]);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && $request['order_id'] === 'COD-9401'
            && $request['pickup_location'] === 'Home'
            && $request['payment_method'] === 'COD'
            && $request['billing_pincode'] === '411001');
    }

    public function test_cod_pay_later_reuses_existing_shiprocket_order_instead_of_duplicating(): void
    {
        config()->set('services.shiprocket.base_url', 'https://shiprocket.test/v1/external');
        config()->set('services.shiprocket.email', 'api@example.com');
        config()->set('services.shiprocket.password', 'secret');
        config()->set('services.shiprocket.pickup_location', 'Home');
        config()->set('services.shiprocket.create_orders_enabled', true);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders*' => Http::response([
                'data' => [
                    [
                        'id' => 27272727,
                        'channel_order_id' => 'COD-9402',
                        'status' => 'NEW',
                        'shipments' => [
                            [
                                'id' => 26262626,
                                'awb' => 'AWBEXISTING1',
                                'courier' => 'Delhivery',
                                'status' => 'AWB Assigned',
                            ],
                        ],
                    ],
                ],
            ]),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 99999999,
                'shipment_id' => 88888888,
                'status' => 'NEW',
            ]),
        ]);

        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'Suresh Kumar',
            'email' => 'suresh@example.com',
            'phone' => '9876500000',
        ]);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'name' => 'Suresh Kumar',
            'phone' => '9876500000',
            'address1' => 'FC Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411004',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'order_number' => '#COD-9402',
            'payment_status' => 'pending',
            'subtotal' => 499,
            'grand_total' => 499,
            'source' => 'shopify',
            'raw_payload' => [
                'payment_gateway_names' => ['Cash on Delivery (COD)'],
            ],
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Herbal Tea',
            'sku' => 'TEA-1',
            'quantity' => 1,
            'unit_price' => 499,
            'line_total' => 499,
            'raw_payload' => ['grams' => 200],
        ]);

        $this->actingAs($user)
            ->post(route('orders.pay-later', $order), [
                'remarks' => 'Customer confirmed COD.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'shiprocket_order_id' => '27272727',
            'shipment_id' => '26262626',
            'awb_code' => 'AWBEXISTING1',
            'courier_name' => 'Delhivery',
        ]);

        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc');
    }

    public function test_order_cancellation_calls_shiprocket_cancel_and_marks_shipment_cancelled(): void
    {
        config()->set('services.shiprocket.base_url', 'https://shiprocket.test/v1/external');
        config()->set('services.shiprocket.email', 'api@example.com');
        config()->set('services.shiprocket.password', 'secret');

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/cancel' => Http::response([
                'message' => 'Order cancelled successfully.',
            ]),
        ]);

        $order = Order::factory()->create([
            'order_number' => 'SR-CANCEL-1001',
            'status' => OrderStatus::ShipmentCreated,
        ]);
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'shiprocket_order_id' => '16161616',
            'shipment_id' => '15151515',
            'current_status' => ShipmentStatus::Created,
            'current_status_at' => now(),
        ]);

        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::Cancelled, 'Customer cancelled.');

        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/cancel'
            && $request['ids'] === ['16161616']);
        $this->assertSame(ShipmentStatus::Cancelled, $shipment->refresh()->current_status);
        $this->assertSame('CANCELLED', $shipment->current_shipping_status);
        $this->assertNull($shipment->sync_error);
    }

    public function test_ivr_pay_later_creates_order_and_shiprocket_handoff(): void
    {
        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'IVR Buyer',
            'phone' => '+919876543210',
        ]);
        $product = Product::create([
            'name' => 'Ayurvedic Oil',
            'sku' => 'OIL',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'OIL-1',
            'name' => 'Default Title',
            'price' => 999,
            'total_stock' => 10,
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'assigned_to' => $user->id,
            'provider' => 'ivr',
            'call_reference' => 'ivr-live-123',
            'direction' => 'inbound',
            'customer_number' => '+919876543210',
            'status' => 'received',
            'started_at' => now(),
        ]);

        app(IvrCallService::class)->recordAction($call, $user, [
            'action' => 'pay_later',
            'customer_id' => $customer->id,
            'customer_name' => 'IVR Buyer',
            'customer_phone' => '+919876543210',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
            'lead_type' => 'product_buying',
            'product_items' => [
                [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => 1,
                    'unit_price' => 999,
                ],
            ],
            'remarks' => 'Customer confirmed COD from IVR.',
        ]);

        $order = Order::query()->where('source_reference', 'ivr-live-123')->firstOrFail();

        $this->assertSame('ivr', $order->source);
        $this->assertSame('SHIPMENT_CREATED', $order->status->value);
        $this->assertSame('pending', $order->payment_status->value);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'current_status' => 'created',
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'to_status' => 'SHIPMENT_CREATED',
        ]);
    }

    public function test_linked_ivr_call_can_create_new_order_when_operator_selects_new_order_mode(): void
    {
        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'Linked IVR Buyer',
            'phone' => '+919876543210',
        ]);
        $linkedOrder = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => 'LINKED-IVR-1001',
            'source' => 'shopify',
            'grand_total' => 500,
            'subtotal' => 500,
        ]);
        $product = Product::create([
            'name' => 'Fresh Linked Product',
            'sku' => 'FLP',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'FLP-1',
            'name' => 'Default Title',
            'price' => 900,
            'total_stock' => 10,
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $linkedOrder->id,
            'assigned_to' => $user->id,
            'provider' => 'ivr',
            'call_reference' => 'linked-call-new-order',
            'direction' => 'outbound',
            'customer_number' => '+919876543210',
            'status' => 'queued',
            'started_at' => now(),
        ]);

        app(IvrCallService::class)->recordAction($call, $user, [
            'action' => 'pay_later',
            'order_mode' => 'new',
            'customer_id' => $customer->id,
            'customer_name' => 'Linked IVR Buyer',
            'customer_phone' => '+919876543210',
            'customer_alternate_phone' => '+919812345678',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
            'lead_type' => 'product_buying',
            'product_items' => [
                [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => 1,
                    'unit_price' => 900,
                ],
            ],
            'remarks' => 'Customer wants a separate new order.',
        ]);

        $newOrder = Order::query()->where('source_reference', 'linked-call-new-order')->firstOrFail();

        $this->assertNotSame($linkedOrder->id, $newOrder->id);
        $this->assertSame(500.0, (float) $linkedOrder->refresh()->grand_total);
        $this->assertSame(900.0, (float) $newOrder->grand_total);
        $this->assertSame($newOrder->id, $call->refresh()->order_id);
        $this->assertSame('+919812345678', $customer->refresh()->alternate_phone);
    }

    public function test_operator_can_continue_a_different_order_than_the_one_linked_to_the_call(): void
    {
        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'Repeat Buyer',
            'phone' => '+919876500000',
        ]);
        $linkedOrder = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => 'LINKED-IVR-2001',
            'source' => 'shopify',
            'grand_total' => 500,
            'subtotal' => 500,
        ]);
        $otherOrder = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => 'OTHER-IVR-2002',
            'source' => 'shopify',
            'grand_total' => 700,
            'subtotal' => 700,
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $linkedOrder->id,
            'assigned_to' => $user->id,
            'provider' => 'ivr',
            'call_reference' => 'linked-call-choose-other-order',
            'direction' => 'outbound',
            'customer_number' => '+919876500000',
            'status' => 'queued',
            'started_at' => now(),
        ]);

        app(IvrCallService::class)->recordAction($call, $user, [
            'action' => 'follow_up',
            'order_mode' => 'existing',
            'order_id' => $otherOrder->id,
            'customer_id' => $customer->id,
            'lead_type' => 'inquiry',
            'followup_at' => now()->addDay(),
            'remarks' => 'Customer called back about their other order.',
        ]);

        $this->assertSame($otherOrder->id, $call->refresh()->order_id);
        $this->assertNotSame($linkedOrder->id, $call->order_id);
    }

    public function test_partial_payment_below_3000_requires_30_percent_minimum(): void
    {
        $user = $this->crmAdminUser();
        $order = Order::factory()->create([
            'payment_status' => 'pending',
            'grand_total' => 1000.00,
        ]);

        $this->actingAs($user)
            ->post(route('orders.pay-partial', $order), [
                'amount' => 200,
                'remarks' => 'Customer paid partial amount by UPI.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseMissing('payments', [
            'order_id' => $order->id,
            'amount' => 200.00,
        ]);
    }

    public function test_partial_payment_between_4000_and_5000_requires_50_percent_minimum(): void
    {
        $user = $this->crmAdminUser();
        $order = Order::factory()->create([
            'payment_status' => 'pending',
            'grand_total' => 4500.00,
        ]);

        $this->actingAs($user)
            ->post(route('orders.pay-partial', $order), [
                'amount' => 2000,
                'remarks' => 'Customer paid partial amount by UPI.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseMissing('payments', [
            'order_id' => $order->id,
            'amount' => 2000.00,
        ]);
    }

    public function test_partial_payment_is_not_available_for_5000_or_above(): void
    {
        $user = $this->crmAdminUser();
        $order = Order::factory()->create([
            'payment_status' => 'pending',
            'grand_total' => 5000.00,
        ]);

        $this->actingAs($user)
            ->post(route('orders.pay-partial', $order), [
                'amount' => 2500,
                'remarks' => 'Customer paid partial amount by UPI.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseMissing('payments', [
            'order_id' => $order->id,
            'amount' => 2500.00,
        ]);
    }

    public function test_ivr_created_order_applies_configured_discount_slab(): void
    {
        config(['services.notifications.payment_links_enabled' => false]);
        IntegrationSetting::create([
            'provider_key' => 'order_commercials',
            'provider_name' => 'Order Commercials',
            'provider_icon' => 'ti ti-receipt-rupee',
            'setting_key' => 'discount_below_4000_percent',
            'label' => 'Discount Below Rs. 4000',
            'value' => '10',
            'is_required' => false,
            'is_active' => true,
        ]);
        $user = $this->crmAdminUser();
        $customer = Customer::create(['name' => 'Discount Buyer', 'phone' => '+919876543210']);
        $product = Product::create(['name' => 'Discount Product', 'sku' => 'DISC', 'status' => 'active']);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DISC-1',
            'name' => 'Default Title',
            'price' => 3000,
            'total_stock' => 10,
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'assigned_to' => $user->id,
            'provider' => 'ivr',
            'call_reference' => 'discount-slab-call',
            'direction' => 'outbound',
            'customer_number' => '+919876543210',
            'status' => 'queued',
            'started_at' => now(),
        ]);

        app(IvrCallService::class)->recordAction($call, $user, [
            'action' => 'pay_now',
            'order_mode' => 'new',
            'customer_id' => $customer->id,
            'customer_name' => 'Discount Buyer',
            'customer_phone' => '+919876543210',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
            'lead_type' => 'product_buying',
            'product_items' => [[
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'quantity' => 1,
                'unit_price' => 3000,
            ]],
            'amount' => 2700,
            'remarks' => 'Customer wants payment link.',
        ]);

        $order = Order::query()->where('source_reference', 'discount-slab-call')->firstOrFail();

        $this->assertSame(3000.0, (float) $order->subtotal);
        $this->assertSame(300.0, (float) $order->discount_total);
        $this->assertSame(2700.0, (float) $order->grand_total);
        $this->assertSame(2700.0, (float) $order->paymentLinks()->firstOrFail()->amount);
    }

    public function test_ivr_continuation_ignores_crm_edit_payment_baseline_flags(): void
    {
        config(['services.notifications.payment_links_enabled' => false]);

        $user = $this->crmAdminUser();
        $customer = Customer::create(['name' => 'IVR Existing Buyer', 'phone' => '+919876543210']);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::PaymentPending,
            'subtotal' => 1000.00,
            'grand_total' => 1000.00,
            'raw_payload' => [
                'paid_baseline_amount' => 800.00,
                'shiprocket_sync_pending_after_payment' => true,
                'shiprocket_sync_pending_reason' => 'crm_order_edit_payment_pending',
                'payment_gateway_names' => ['manual'],
            ],
        ]);
        Payment::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'provider_order_id' => 'ivr-existing-paid-300',
            'provider_payment_id' => 'payu-paid-300',
            'amount' => 300.00,
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'raw_payload' => [],
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'assigned_to' => $user->id,
            'provider' => 'ivr',
            'call_reference' => 'ivr-existing-crm-edited-order',
            'direction' => 'inbound',
            'customer_number' => '+919876543210',
            'status' => 'answered',
            'started_at' => now(),
        ]);

        app(IvrCallService::class)->recordAction($call, $user, [
            'action' => 'partial_payment',
            'order_mode' => 'existing',
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'customer_name' => 'IVR Existing Buyer',
            'customer_phone' => '+919876543210',
            'lead_type' => 'inquiry',
            'amount' => 400,
            'remarks' => 'Continue existing order from IVR.',
        ]);

        $order = $order->refresh();

        $this->assertSame(400.00, (float) $order->paymentLinks()->latest('id')->firstOrFail()->amount);
        $this->assertSame(300.00, (float) data_get($order->raw_payload, 'balance_amount'));
        $this->assertNull(data_get($order->raw_payload, 'paid_baseline_amount'));
        $this->assertNull(data_get($order->raw_payload, 'shiprocket_sync_pending_after_payment'));
        $this->assertSame(['manual'], data_get($order->raw_payload, 'payment_gateway_names'));
    }

    public function test_paid_order_address_is_not_changed_from_ivr_update(): void
    {
        $customer = Customer::create(['name' => 'Paid Buyer', 'phone' => '+919876543210']);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'address1' => 'Original Street',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '400001',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'payment_status' => PaymentStatus::Paid,
            'grand_total' => 1000,
            'subtotal' => 1000,
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'provider' => 'ivr',
            'call_reference' => 'paid-address-lock',
            'direction' => 'outbound',
            'customer_number' => '+919876543210',
            'status' => 'queued',
            'started_at' => now(),
        ]);

        app(IvrOrderMutationService::class)->createOrUpdate($call, $customer, [
            'order_mode' => 'existing',
            'lead_type' => 'inquiry',
            'address1' => 'Changed Street',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
            'remarks' => 'Attempted address change after payment.',
        ], true);

        $this->assertSame($address->id, $order->refresh()->shipping_address_id);
        $this->assertSame('Original Street', $address->refresh()->address1);
        $this->assertDatabaseMissing('customer_addresses', [
            'customer_id' => $customer->id,
            'address1' => 'Changed Street',
            'pincode' => '411001',
        ]);
    }

    public function test_ivr_pay_later_creates_shiprocket_order_and_tracking_updates_status(): void
    {
        config()->set('services.shiprocket.base_url', 'https://shiprocket.test/v1/external');
        config()->set('services.shiprocket.email', 'api@example.com');
        config()->set('services.shiprocket.password', 'secret');
        config()->set('services.shiprocket.pickup_location', 'Home');
        config()->set('services.shiprocket.create_orders_enabled', true);
        config()->set('services.shiprocket.webhook_token', '');
        config()->set('services.shiprocket.webhook_queue_enabled', false);
        IntegrationSetting::create([
            'provider_key' => 'order_commercials',
            'provider_name' => 'Order Commercials',
            'provider_icon' => 'ti ti-receipt-rupee',
            'setting_key' => 'discount_below_4000_percent',
            'label' => 'Discount Below Rs. 4000',
            'value' => '10',
            'is_required' => false,
            'is_active' => true,
        ]);

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 25252525,
                'shipment_id' => 26262626,
                'status' => 'NEW',
                'status_code' => 1,
                'awb_code' => 'IVR-AWB-2525',
                'courier_company_id' => 51,
                'courier_name' => 'Xpressbees Surface',
            ]),
        ]);

        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'IVR Shiprocket Buyer',
            'email' => 'ivr-buyer@example.com',
            'phone' => '+919876543210',
        ]);
        $product = Product::create([
            'name' => 'Ayurvedic Oil',
            'sku' => 'OIL',
            'hsn_code' => '30049011',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'OIL-1',
            'name' => 'Default Title',
            'price' => 1331.43,
            'hsn_code' => '30049011',
            'gst_rate' => 5,
            'tax_included' => false,
            'total_stock' => 10,
        ]);
        $call = IvrCall::create([
            'customer_id' => $customer->id,
            'assigned_to' => $user->id,
            'provider' => 'ivr',
            'call_reference' => 'ivr-shiprocket-live-123',
            'direction' => 'inbound',
            'customer_number' => '+919876543210',
            'status' => 'received',
            'started_at' => now(),
        ]);

        app(IvrCallService::class)->recordAction($call, $user, [
            'action' => 'pay_later',
            'customer_id' => $customer->id,
            'customer_name' => 'IVR Shiprocket Buyer',
            'customer_phone' => '+919876543210',
            'customer_email' => 'ivr-buyer@example.com',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
            'lead_type' => 'product_buying',
            'product_items' => [
                [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => 1,
                    'unit_price' => 1331.43,
                ],
            ],
            'remarks' => 'Customer confirmed COD from IVR.',
        ]);

        $order = Order::query()->where('source_reference', 'ivr-shiprocket-live-123')->firstOrFail();

        $this->assertSame('SHIPMENT_CREATED', $order->status->value);
        $this->assertSame(1331.43, (float) $order->subtotal);
        $this->assertSame(133.14, (float) $order->discount_total);
        $this->assertSame(59.91, (float) $order->tax_total);
        $this->assertSame(1258.20, (float) $order->grand_total);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'shiprocket_order_id' => '25252525',
            'shipment_id' => '26262626',
            'awb_code' => 'IVR-AWB-2525',
            'current_status' => 'created',
            'current_shipping_status' => 'NEW',
        ]);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://shiprocket.test/v1/external/orders/create/adhoc'
            && str_starts_with((string) $request['order_id'], 'IVR-')
            && $request['pickup_location'] === 'Home'
            && $request['payment_method'] === 'COD'
            && $request['billing_pincode'] === '411001'
            && (float) $request['total_discount'] === 0.0
            && (float) $request['sub_total'] === 1258.20
            && data_get($request['order_items'], '0.hsn') === '30049011'
            && (float) data_get($request['order_items'], '0.selling_price') === 1398.00
            && (float) data_get($request['order_items'], '0.discount') === 139.80
            && (float) data_get($request['order_items'], '0.tax') === 5.0);

        $this->postJson(route('api.webhooks.shiprocket.tracking'), [
            'awb' => 'IVR-AWB-2525',
            'shipment_id' => '26262626',
            'sr_order_id' => '25252525',
            'current_status' => 'Delivered',
            'current_status_id' => 7,
            'current_timestamp' => now()->toISOString(),
        ])->assertOk()->assertJson(['status' => 'processed']);

        $this->assertDatabaseHas('shipments', [
            'order_id' => $order->id,
            'awb_code' => 'IVR-AWB-2525',
            'current_status' => 'delivered',
        ]);
        $this->assertSame('DELIVERED', $order->refresh()->status->value);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'to_status' => 'DELIVERED',
        ]);
    }

    public function test_cod_partial_payment_confirms_order_and_sends_payment_link(): void
    {
        $user = $this->crmAdminUser();
        $customer = Customer::create(['name' => 'Partial COD Customer', 'phone' => '+919876543210']);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'type' => 'shipping',
            'name' => 'Partial COD Customer',
            'phone' => '+919876543210',
            'address1' => 'MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => '411001',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address->id,
            'payment_status' => 'pending',
            'subtotal' => 1500.00,
            'grand_total' => 1500.00,
            'source' => 'shopify',
            'raw_payload' => [
                'payment_gateway_names' => ['Cash on Delivery (COD)'],
            ],
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Partial COD Product',
            'sku' => 'PARTIAL-COD-1',
            'quantity' => 1,
            'unit_price' => 1500.00,
            'line_total' => 1500.00,
            'raw_payload' => ['grams' => 500],
        ]);

        $this->actingAs($user)
            ->post(route('orders.pay-partial', $order), [
                'amount' => 500,
                'remarks' => 'Customer paid partial amount by UPI.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'pending',
            'status' => 'CONFIRMED',
        ]);
        $this->assertDatabaseHas('payment_links', [
            'order_id' => $order->id,
            'provider' => 'payu',
            'status' => 'sent',
            'amount' => 500.00,
        ]);
        $this->assertDatabaseMissing('payments', [
            'order_id' => $order->id,
        ]);
        $this->assertDatabaseMissing('shipments', [
            'order_id' => $order->id,
        ]);
    }

    private function crmAdminUser(): User
    {
        $this->seed(CrmPermissionSeeder::class);

        $user = User::factory()->create();
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $user->roles()->syncWithoutDetaching([$adminRole->id]);

        return $user;
    }
}
