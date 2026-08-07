<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Jobs\ImportShopifyAbandonedCheckoutJob;
use App\Jobs\ImportShopifyCustomerJob;
use App\Jobs\ImportShopifyOrderJob;
use App\Jobs\ImportShopifyProductJob;
use App\Jobs\SyncShopifyInventoryLevelJob;
use App\Jobs\SyncShopifyLocationJob;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\ShiprocketTrackingService;
use App\Services\ShopifyProductImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CrmWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.shopify.webhook_queue_enabled' => true,
            'services.shopify.webhook_secret' => '',
            'services.shopify.order_sync_enabled' => true,
        ]);
    }

    public function test_shopify_order_webhook_is_skipped_when_order_sync_is_disabled(): void
    {
        Queue::fake();
        config(['services.shopify.order_sync_enabled' => false]);

        $payload = [
            'id' => 123,
            'name' => '#1001',
            'email' => 'customer@example.com',
            'total_price' => '1200.00',
            'line_items' => [],
        ];

        $this->postJson('/api/webhooks/shopify/orders/create', $payload, [
            'X-Shopify-Webhook-Id' => 'hook-disabled-123',
        ])->assertOk()
            ->assertJson(['status' => 'skipped']);

        Queue::assertNotPushed(ImportShopifyOrderJob::class);
        $this->assertDatabaseHas('webhook_logs', [
            'provider' => 'shopify',
            'topic' => 'orders/create',
            'event_id' => 'hook-disabled-123',
            'status' => 'skipped',
            'error_message' => 'Shopify order sync is disabled.',
        ]);
        $this->assertDatabaseMissing('orders', [
            'shopify_order_id' => '123',
        ]);
    }

    public function test_shopify_order_webhook_is_idempotent(): void
    {
        Queue::fake();

        $payload = [
            'id' => 123,
            'name' => '#1001',
            'email' => 'customer@example.com',
            'total_price' => '1200.00',
            'line_items' => [],
        ];

        $this->postJson('/api/webhooks/shopify/orders/create', $payload, [
            'X-Shopify-Webhook-Id' => 'hook-123',
        ])->assertOk();

        $this->postJson('/api/webhooks/shopify/orders/create', $payload, [
            'X-Shopify-Webhook-Id' => 'hook-123',
        ])->assertOk();

        $this->assertDatabaseCount('webhook_logs', 1);
        Queue::assertPushed(ImportShopifyOrderJob::class, 1);
    }

    public function test_shopify_order_webhook_imports_immediately_when_queue_is_disabled(): void
    {
        Queue::fake();
        config(['services.shopify.webhook_queue_enabled' => false]);

        $payload = [
            'id' => 124,
            'name' => '#1002',
            'email' => 'customer@example.com',
            'phone' => '9876543210',
            'financial_status' => 'paid',
            'total_price' => '1200.00',
            'line_items' => [],
            'customer' => [
                'id' => 321,
                'first_name' => 'Test',
                'last_name' => 'Customer',
                'email' => 'customer@example.com',
                'phone' => '9876543210',
            ],
        ];

        $this->postJson('/api/webhooks/shopify/orders/create', $payload, [
            'X-Shopify-Webhook-Id' => 'hook-124',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        Queue::assertNotPushed(ImportShopifyOrderJob::class);
        $this->assertDatabaseHas('orders', [
            'shopify_order_id' => '124',
            'order_number' => '#1002',
        ]);
        $this->assertDatabaseHas('webhook_logs', [
            'provider' => 'shopify',
            'topic' => 'orders/create',
            'event_id' => 'hook-124',
            'status' => 'processed',
        ]);
    }

    public function test_shopify_order_webhook_resolves_matching_abandoned_checkout(): void
    {
        Queue::fake();
        config(['services.shopify.webhook_queue_enabled' => false]);

        $abandonedOrder = Order::factory()->create([
            'source' => 'shopify_abandoned_checkout',
            'source_reference' => 'checkout-token-321',
            'order_number' => 'CHK-checkout-token-321',
            'payment_status' => 'pending',
        ]);

        $payload = [
            'id' => 125,
            'name' => '#1003',
            'checkout_token' => 'checkout-token-321',
            'email' => 'customer@example.com',
            'total_price' => '1200.00',
            'line_items' => [],
        ];

        $this->postJson('/api/webhooks/shopify/orders/create', $payload, [
            'X-Shopify-Webhook-Id' => 'hook-125',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        $this->assertDatabaseHas('orders', [
            'shopify_order_id' => '125',
            'order_number' => '#1003',
        ]);
        $this->assertSoftDeleted('orders', [
            'id' => $abandonedOrder->id,
        ]);
    }

    public function test_shopify_product_webhook_is_queued_for_ingestion(): void
    {
        Queue::fake();

        $payload = [
            'id' => 456,
            'title' => 'Amla Juice',
            'status' => 'active',
            'variants' => [
                [
                    'id' => 789,
                    'title' => '500 ml',
                    'sku' => 'AMLA-500',
                    'price' => '299.00',
                ],
            ],
        ];

        $this->postJson('/api/webhooks/shopify/products/create', $payload, [
            'X-Shopify-Webhook-Id' => 'product-hook-456',
        ])->assertOk();

        $this->assertDatabaseCount('webhook_logs', 1);
        Queue::assertPushedOn('shopify-webhooks', ImportShopifyProductJob::class);
    }

    public function test_shopify_product_webhook_imports_immediately_when_queue_is_disabled(): void
    {
        Queue::fake();
        config(['services.shopify.webhook_queue_enabled' => false]);

        $payload = [
            'id' => 457,
            'title' => 'Giloy Juice',
            'status' => 'active',
            'variants' => [
                [
                    'id' => 790,
                    'title' => '1 L',
                    'sku' => 'GILOY-1L',
                    'price' => '399.00',
                    'inventory_item_id' => 123456,
                    'harmonized_system_code' => '30049011',
                    'inventory_quantity' => 14,
                ],
            ],
        ];

        $this->postJson('/api/webhooks/shopify/products/create', $payload, [
            'X-Shopify-Webhook-Id' => 'product-hook-457',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        Queue::assertNotPushed(ImportShopifyProductJob::class);
        $this->assertDatabaseHas('products', [
            'shopify_product_id' => '457',
            'name' => 'Giloy Juice',
            'hsn_code' => '30049011',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'shopify_variant_id' => '790',
            'sku' => 'GILOY-1L',
        ]);

        $variant = ProductVariant::where('shopify_variant_id', '790')->firstOrFail();
        $this->assertSame(14, data_get($variant->meta, 'quantity_available'));
        $this->assertSame('123456', data_get($variant->meta, 'inventory_item_id'));
        $this->assertSame('30049011', data_get($variant->meta, 'hsn_code'));
    }

    public function test_shopify_customer_webhook_is_queued_for_ingestion(): void
    {
        Queue::fake();

        $payload = [
            'id' => 765,
            'first_name' => 'Riya',
            'last_name' => 'Sharma',
            'email' => 'riya@example.com',
        ];

        $this->postJson('/api/webhooks/shopify/customers/create', $payload, [
            'X-Shopify-Webhook-Id' => 'customer-hook-765',
        ])->assertOk();

        $this->assertDatabaseCount('webhook_logs', 1);
        Queue::assertPushedOn('shopify-webhooks', ImportShopifyCustomerJob::class);
    }

    public function test_shopify_customer_webhook_imports_immediately_when_queue_is_disabled(): void
    {
        Queue::fake();
        config(['services.shopify.webhook_queue_enabled' => false]);

        $payload = [
            'id' => 766,
            'first_name' => 'Asha',
            'last_name' => 'Verma',
            'email' => 'asha@example.com',
            'phone' => '9999999999',
            'tags' => 'repeat, wellness',
            'default_address' => [
                'name' => 'Asha Verma',
                'phone' => '9999999999',
                'address1' => 'Market Road',
                'city' => 'Mumbai',
                'province' => 'Maharashtra',
                'country' => 'India',
                'zip' => '400001',
            ],
        ];

        $this->postJson('/api/webhooks/shopify/customers/update', $payload, [
            'X-Shopify-Webhook-Id' => 'customer-hook-766',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        Queue::assertNotPushed(ImportShopifyCustomerJob::class);
        $this->assertDatabaseHas('customers', [
            'shopify_customer_id' => '766',
            'email' => 'asha@example.com',
            'phone' => '9999999999',
        ]);
        $this->assertDatabaseHas('customer_addresses', [
            'address1' => 'Market Road',
            'pincode' => '400001',
        ]);
    }

    public function test_shopify_inventory_webhook_is_queued_for_sync(): void
    {
        Queue::fake();

        $payload = [
            'inventory_item_id' => 123456,
            'location_id' => 999,
            'available' => 8,
        ];

        $this->postJson('/api/webhooks/shopify/inventory-levels/update', $payload, [
            'X-Shopify-Webhook-Id' => 'inventory-hook-123456',
        ])->assertOk();

        $this->assertDatabaseCount('webhook_logs', 1);
        Queue::assertPushedOn('shopify-webhooks', SyncShopifyInventoryLevelJob::class);
    }

    public function test_shopify_inventory_webhook_updates_variant_immediately_when_queue_is_disabled(): void
    {
        Queue::fake();
        config(['services.shopify.webhook_queue_enabled' => false]);

        $product = Product::create([
            'shopify_product_id' => '457',
            'name' => 'Giloy Juice',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'shopify_variant_id' => '790',
            'sku' => 'GILOY-1L',
            'name' => '1 L',
            'price' => 399.00,
            'meta' => [
                'inventory_item_id' => '123456',
                'quantity_available' => 14,
            ],
        ]);

        $payload = [
            'inventory_item_id' => 123456,
            'location_id' => 999,
            'available' => 8,
        ];

        $this->postJson('/api/webhooks/shopify/inventory-levels/update', $payload, [
            'X-Shopify-Webhook-Id' => 'inventory-hook-direct-123456',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        Queue::assertNotPushed(SyncShopifyInventoryLevelJob::class);
        $variant->refresh();
        $this->assertSame(8, $variant->total_stock);
        $this->assertSame(999, data_get($variant->meta, 'inventory_level.location_id'));
        $warehouse = Warehouse::query()->where('shopify_location_id', '999')->firstOrFail();
        $this->assertSame('Shopify Location 999', $warehouse->name);
        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $warehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 8,
        ]);
        $this->assertDatabaseHas('stock_ledgers', [
            'warehouse_id' => $warehouse->id,
            'product_variant_id' => $variant->id,
            'previous_stock' => 0,
            'updated_stock' => 8,
            'quantity_changed' => 8,
            'movement_type' => 'credit',
            'source_channel' => 'Inventory Webhook',
            'actor_type' => 'webhook',
        ]);
    }

    public function test_shopify_location_webhook_is_queued_for_sync(): void
    {
        Queue::fake();

        $payload = [
            'id' => 93862068524,
            'name' => 'Mumbai Fulfillment',
            'address1' => 'Unit 12',
            'city' => 'Mumbai',
            'province' => 'Maharashtra',
            'zip' => '400001',
            'active' => true,
        ];

        $this->postJson('/api/webhooks/shopify/locations/create', $payload, [
            'X-Shopify-Webhook-Id' => 'location-hook-93862068524',
            'X-Shopify-Shop-Domain' => 'hitayu-test.myshopify.com',
        ])->assertOk();

        $this->assertDatabaseCount('webhook_logs', 1);
        Queue::assertPushedOn('shopify-webhooks', SyncShopifyLocationJob::class);
    }

    public function test_shopify_location_webhooks_create_update_and_toggle_warehouse_immediately(): void
    {
        Queue::fake();
        config(['services.shopify.webhook_queue_enabled' => false]);

        $createPayload = [
            'id' => 93862068524,
            'name' => 'Mumbai Fulfillment',
            'address1' => 'Unit 12',
            'city' => 'Mumbai',
            'province' => 'Maharashtra',
            'zip' => '400001',
            'active' => true,
        ];

        $this->postJson('/api/webhooks/shopify/locations/create', $createPayload, [
            'X-Shopify-Webhook-Id' => 'location-create-93862068524',
            'X-Shopify-Shop-Domain' => 'hitayu-test.myshopify.com',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        $warehouse = Warehouse::query()->where('shopify_location_id', '93862068524')->firstOrFail();
        $this->assertSame('Mumbai Fulfillment', $warehouse->name);
        $this->assertSame('Unit 12, Mumbai, Maharashtra', $warehouse->pickup_location);
        $this->assertSame('400001', $warehouse->pincode);
        $this->assertTrue($warehouse->is_active);

        $this->postJson('/api/webhooks/shopify/locations/update', [
            'id' => 93862068524,
            'name' => 'Mumbai Main Warehouse',
            'address1' => 'Unit 15',
            'address2' => 'Industrial Estate',
            'city' => 'Mumbai',
            'province' => 'Maharashtra',
            'zip' => '400002',
            'active' => true,
        ], [
            'X-Shopify-Webhook-Id' => 'location-update-93862068524',
            'X-Shopify-Shop-Domain' => 'hitayu-test.myshopify.com',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        $warehouse->refresh();
        $this->assertSame('Mumbai Main Warehouse', $warehouse->name);
        $this->assertSame('Unit 15, Industrial Estate, Mumbai, Maharashtra', $warehouse->pickup_location);
        $this->assertSame('400002', $warehouse->pincode);

        $this->postJson('/api/webhooks/shopify/locations/deactivate', [
            'id' => 93862068524,
        ], [
            'X-Shopify-Webhook-Id' => 'location-deactivate-93862068524',
            'X-Shopify-Shop-Domain' => 'hitayu-test.myshopify.com',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        $this->assertFalse($warehouse->refresh()->is_active);

        $this->postJson('/api/webhooks/shopify/locations/activate', [
            'id' => 93862068524,
        ], [
            'X-Shopify-Webhook-Id' => 'location-activate-93862068524',
            'X-Shopify-Shop-Domain' => 'hitayu-test.myshopify.com',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        $this->assertTrue($warehouse->refresh()->is_active);
        Queue::assertNotPushed(SyncShopifyLocationJob::class);
    }

    public function test_shopify_checkout_webhook_is_queued_for_abandoned_order_ingestion(): void
    {
        Queue::fake();

        $payload = [
            'id' => 555,
            'token' => 'checkout-token-555',
            'email' => 'abandoned@example.com',
            'total_price' => '799.00',
            'line_items' => [],
        ];

        $this->postJson('/api/webhooks/shopify/checkouts/create', $payload, [
            'X-Shopify-Webhook-Id' => 'checkout-hook-555',
        ])->assertOk();

        $this->assertDatabaseCount('webhook_logs', 1);
        Queue::assertPushedOn('shopify-webhooks', ImportShopifyAbandonedCheckoutJob::class);
    }

    public function test_shopify_checkout_webhook_imports_immediately_when_queue_is_disabled(): void
    {
        Queue::fake();
        config(['services.shopify.webhook_queue_enabled' => false]);

        $payload = [
            'id' => 556,
            'token' => 'checkout-token-556',
            'email' => 'abandoned@example.com',
            'phone' => '7777777777',
            'subtotal_price' => '799.00',
            'total_discounts' => '0.00',
            'total_tax' => '0.00',
            'total_price' => '799.00',
            'payment_due' => '799.00',
            'currency' => 'INR',
            'line_items' => [
                [
                    'id' => 999,
                    'product_id' => 888,
                    'variant_id' => 777,
                    'title' => 'Herbal Pack',
                    'sku' => 'HERBAL-1',
                    'price' => '799.00',
                    'quantity' => 1,
                ],
            ],
        ];

        $this->postJson('/api/webhooks/shopify/checkouts/update', $payload, [
            'X-Shopify-Webhook-Id' => 'checkout-hook-556',
        ])->assertOk()
            ->assertJson(['status' => 'processed']);

        Queue::assertNotPushed(ImportShopifyAbandonedCheckoutJob::class);
        $this->assertDatabaseHas('orders', [
            'source' => 'shopify_abandoned_checkout',
            'source_reference' => 'checkout-token-556',
            'order_number' => 'CHK-checkout-token-556',
            'payment_status' => 'pending',
        ]);
        $this->assertDatabaseHas('order_items', [
            'shopify_line_item_id' => '999',
            'sku' => 'HERBAL-1',
        ]);
    }

    public function test_shopify_storefront_product_payload_is_imported(): void
    {
        app(ShopifyProductImportService::class)->importGraphqlProduct([
            'id' => 'gid://shopify/Product/456',
            'title' => 'Amla Juice',
            'handle' => 'amla-juice',
            'vendor' => 'Hitayu',
            'productType' => 'Juice',
            'tags' => ['wellness'],
            'description' => 'Daily wellness drink.',
            'availableForSale' => true,
            'featuredImage' => ['url' => 'https://cdn.shopify.com/product.jpg'],
            'variants' => [
                'edges' => [
                    [
                        'node' => [
                            'id' => 'gid://shopify/ProductVariant/789',
                            'title' => '500 ml',
                            'sku' => 'AMLA-500',
                            'availableForSale' => true,
                            'quantityAvailable' => 12,
                            'price' => [
                                'amount' => '299.00',
                                'currencyCode' => 'INR',
                            ],
                            'inventoryItem' => [
                                'harmonizedSystemCode' => '30049011',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertDatabaseHas('products', [
            'shopify_product_id' => '456',
            'name' => 'Amla Juice',
            'hsn_code' => '30049011',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'shopify_variant_id' => '789',
            'sku' => 'AMLA-500',
            'price' => 299.00,
        ]);
    }

    public function test_shopify_product_import_does_not_clear_existing_hsn_when_payload_has_none(): void
    {
        $product = Product::create([
            'shopify_product_id' => '457',
            'name' => 'Giloy Juice',
            'sku' => 'GILOY-1L',
            'hsn_code' => '30049011',
            'status' => 'active',
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'shopify_variant_id' => '790',
            'sku' => 'GILOY-1L',
            'name' => '1 L',
            'price' => 399.00,
            'meta' => [
                'inventory_item_id' => '123456',
                'hsn_code' => '30049011',
            ],
        ]);

        app(ShopifyProductImportService::class)->importPayload([
            'id' => 457,
            'title' => 'Giloy Juice Updated',
            'status' => 'active',
            'variants' => [
                [
                    'id' => 790,
                    'title' => '1 L',
                    'sku' => 'GILOY-1L',
                    'price' => '399.00',
                    'inventory_item_id' => 123456,
                ],
            ],
        ]);

        $product->refresh();
        $variant = ProductVariant::where('shopify_variant_id', '790')->firstOrFail();

        $this->assertSame('30049011', $product->hsn_code);
        $this->assertSame('30049011', data_get($variant->meta, 'hsn_code'));
    }

    public function test_shiprocket_tracking_stores_every_movement(): void
    {
        $order = Order::factory()->create([
            'order_number' => '#1002',
            'status' => 'AWB_ASSIGNED',
        ]);

        $shipment = Shipment::create([
            'order_id' => $order->id,
            'awb_code' => 'AWB123',
            'current_status' => 'awb_assigned',
        ]);

        $service = app(ShiprocketTrackingService::class);
        $service->recordMovement([
            'awb' => 'AWB123',
            'status' => 'IN TRANSIT',
            'location' => 'Mumbai',
            'event_time' => now()->subHour()->toISOString(),
        ]);

        $service->recordMovement([
            'awb' => 'AWB123',
            'status' => 'OUT FOR DELIVERY',
            'location' => 'Pune',
            'event_time' => now()->toISOString(),
        ]);

        $this->assertDatabaseCount('shipment_tracking_events', 2);
        $currentStatus = $shipment->refresh()->current_status;

        $this->assertInstanceOf(ShipmentStatus::class, $currentStatus);
        $this->assertSame('out_for_delivery', $currentStatus->value);
    }
}
