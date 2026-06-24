<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Jobs\ImportShopifyAbandonedCheckoutJob;
use App\Jobs\ImportShopifyOrderJob;
use App\Jobs\ImportShopifyProductJob;
use App\Models\Order;
use App\Models\Shipment;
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
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertDatabaseHas('products', [
            'shopify_product_id' => '456',
            'name' => 'Amla Juice',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'shopify_variant_id' => '789',
            'sku' => 'AMLA-500',
            'price' => 299.00,
        ]);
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
