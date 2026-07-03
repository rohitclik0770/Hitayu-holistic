<?php

namespace Tests\Feature;

use App\Models\EcommerceChannel;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WebhookLog;
use App\Services\ShopifyAbandonedCheckoutSyncService;
use App\Services\ShopifyAdminCustomerSyncService;
use App\Services\ShopifyAdminOrderSyncService;
use App\Services\ShopifyAdminProductSyncService;
use App\Services\ShopifyAdminTokenService;
use App\Services\ShopifyOrderImportService;
use App\Services\ShopifyProductImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopifyAdminSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_token_is_cached_to_file(): void
    {
        $cachePath = storage_path('framework/testing/shopify-admin-token.json');
        @unlink($cachePath);

        config([
            'services.shopify.store_domain' => 'example.myshopify.com',
            'services.shopify.admin_client_id' => 'client-id',
            'services.shopify.admin_client_secret' => 'client-secret',
            'services.shopify.admin_session_token' => 'session-token',
            'services.shopify.admin_token_cache_path' => $cachePath,
        ]);

        Http::fake([
            'https://example.myshopify.com/admin/oauth/access_token' => Http::response([
                'access_token' => 'generated-admin-token',
                'expires_in' => 36000,
                'scope' => 'read_orders,read_customers',
            ]),
        ]);

        $token = app(ShopifyAdminTokenService::class)->accessToken(forceRefresh: true);

        $this->assertSame('generated-admin-token', $token['access_token']);
        $this->assertFileExists($cachePath);
    }

    public function test_admin_order_sync_imports_shopify_customers_and_orders(): void
    {
        $cachePath = storage_path('framework/testing/shopify-admin-token-sync.json');
        @unlink($cachePath);

        config([
            'services.shopify.store_domain' => 'example.myshopify.com',
            'services.shopify.admin_client_id' => 'client-id',
            'services.shopify.admin_client_secret' => 'client-secret',
            'services.shopify.admin_session_token' => 'session-token',
            'services.shopify.admin_token_cache_path' => $cachePath,
            'services.shopify.api_version' => '2026-04',
            'services.shopify.order_sync_enabled' => true,
        ]);

        Http::fake([
            'https://example.myshopify.com/admin/oauth/access_token' => Http::response([
                'access_token' => 'generated-admin-token',
                'expires_in' => 36000,
            ]),
            'https://example.myshopify.com/admin/api/2026-04/orders.json*' => Http::response([
                'orders' => [
                    [
                        'id' => 987,
                        'name' => '#1009',
                        'email' => 'customer@example.com',
                        'financial_status' => 'paid',
                        'subtotal_price' => '1200.00',
                        'total_discounts' => '0.00',
                        'total_tax' => '0.00',
                        'total_price' => '1200.00',
                        'currency' => 'INR',
                        'created_at' => '2026-06-19T10:00:00+05:30',
                        'updated_at' => '2026-06-19T10:01:00+05:30',
                        'customer' => [
                            'id' => 456,
                            'first_name' => 'Asha',
                            'last_name' => 'Verma',
                            'email' => 'customer@example.com',
                            'phone' => '9999999999',
                        ],
                        'shipping_address' => [
                            'name' => 'Asha Verma',
                            'phone' => '9999999999',
                            'address1' => 'Market Road',
                            'city' => 'Mumbai',
                            'province' => 'Maharashtra',
                            'country' => 'India',
                            'zip' => '400001',
                        ],
                        'line_items' => [
                            [
                                'id' => 111,
                                'product_id' => 222,
                                'variant_id' => 333,
                                'title' => 'Amla Juice',
                                'variant_title' => '500 ml',
                                'sku' => 'AMLA-500',
                                'price' => '1200.00',
                                'quantity' => 1,
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $result = app(ShopifyAdminOrderSyncService::class)->sync(limit: 1, forceTokenRefresh: true);

        $this->assertSame(['imported' => 1, 'pages' => 1], $result);
        $this->assertDatabaseHas('customers', [
            'shopify_customer_id' => '456',
            'email' => 'customer@example.com',
        ]);
        $this->assertDatabaseHas('orders', [
            'shopify_order_id' => '987',
            'order_number' => '#1009',
        ]);
        $this->assertDatabaseHas('order_items', [
            'shopify_line_item_id' => '111',
            'sku' => 'AMLA-500',
        ]);
        $this->assertDatabaseHas('shipments', [
            'order_id' => Order::query()->where('shopify_order_id', '987')->value('id'),
            'current_status' => 'created',
        ]);
    }

    public function test_admin_order_sync_is_paused_when_shopify_order_sync_is_disabled(): void
    {
        config([
            'services.shopify.store_domain' => 'example.myshopify.com',
            'services.shopify.admin_access_token' => 'admin-token',
            'services.shopify.order_sync_enabled' => false,
        ]);

        Http::fake();

        $result = app(ShopifyAdminOrderSyncService::class)->sync(limit: 1);

        $this->assertSame(['imported' => 0, 'pages' => 0], $result);
        Http::assertNothingSent();
    }

    public function test_shopify_order_import_keeps_same_shopify_order_id_separate_by_channel(): void
    {
        $primaryChannel = EcommerceChannel::create([
            'provider' => 'shopify',
            'code' => 'primary-store',
            'name' => 'Primary Store',
            'store_domain' => 'primary.myshopify.com',
        ]);
        $secondaryChannel = EcommerceChannel::create([
            'provider' => 'shopify',
            'code' => 'secondary-store',
            'name' => 'Secondary Store',
            'store_domain' => 'secondary.myshopify.com',
        ]);
        $primaryOrder = Order::factory()->create([
            'shopify_order_id' => '987',
            'order_number' => '#PRIMARY-987',
            'channel_id' => $primaryChannel->id,
            'grand_total' => 500,
        ]);

        $webhookLog = WebhookLog::create([
            'provider' => 'shopify',
            'topic' => 'orders/create',
            'event_id' => 'secondary-order-987',
            'channel_id' => $secondaryChannel->id,
            'headers' => ['x-shopify-shop-domain' => ['secondary.myshopify.com']],
            'payload' => [
                'id' => 987,
                'name' => '#SECONDARY-987',
                'financial_status' => 'pending',
                'total_price' => '750.00',
                'currency' => 'INR',
                'created_at' => '2026-07-01T10:00:00+05:30',
                'customer' => [
                    'id' => 456,
                    'first_name' => 'Riya',
                    'last_name' => 'Sharma',
                    'email' => 'riya@example.com',
                ],
                'line_items' => [
                    [
                        'id' => 111,
                        'product_id' => 222,
                        'variant_id' => 333,
                        'title' => 'Amla Juice',
                        'sku' => 'AMLA-500',
                        'price' => '750.00',
                        'quantity' => 1,
                    ],
                ],
            ],
            'status' => 'received',
        ]);

        app(ShopifyOrderImportService::class)->import($webhookLog);

        $this->assertDatabaseHas('orders', [
            'id' => $primaryOrder->id,
            'shopify_order_id' => '987',
            'order_number' => '#PRIMARY-987',
            'channel_id' => $primaryChannel->id,
            'grand_total' => 500,
        ]);
        $this->assertDatabaseHas('orders', [
            'shopify_order_id' => '987',
            'order_number' => '#SECONDARY-987',
            'channel_id' => $secondaryChannel->id,
            'grand_total' => 750,
        ]);
    }

    public function test_admin_customer_sync_imports_shopify_customers_and_addresses(): void
    {
        $cachePath = storage_path('framework/testing/shopify-admin-token-customers.json');
        @unlink($cachePath);

        config([
            'services.shopify.store_domain' => 'example.myshopify.com',
            'services.shopify.admin_client_id' => 'client-id',
            'services.shopify.admin_client_secret' => 'client-secret',
            'services.shopify.admin_session_token' => 'session-token',
            'services.shopify.admin_token_cache_path' => $cachePath,
            'services.shopify.api_version' => '2026-04',
        ]);

        Http::fake([
            'https://example.myshopify.com/admin/oauth/access_token' => Http::response([
                'access_token' => 'generated-admin-token',
                'expires_in' => 36000,
            ]),
            'https://example.myshopify.com/admin/api/2026-04/customers.json*' => Http::response([
                'customers' => [
                    [
                        'id' => 765,
                        'first_name' => 'Riya',
                        'last_name' => 'Sharma',
                        'email' => 'riya@example.com',
                        'phone' => '8888888888',
                        'tags' => 'repeat, wellness',
                        'default_address' => [
                            'name' => 'Riya Sharma',
                            'phone' => '8888888888',
                            'address1' => 'Lake Road',
                            'address2' => 'Apt 7',
                            'city' => 'Pune',
                            'province' => 'Maharashtra',
                            'country' => 'India',
                            'zip' => '411001',
                        ],
                    ],
                ],
            ]),
        ]);

        $result = app(ShopifyAdminCustomerSyncService::class)->sync(limit: 1, forceTokenRefresh: true);

        $this->assertSame(['imported' => 1, 'pages' => 1], $result);
        $this->assertDatabaseHas('customers', [
            'shopify_customer_id' => '765',
            'email' => 'riya@example.com',
            'phone' => '8888888888',
        ]);
        $this->assertDatabaseHas('customer_addresses', [
            'address1' => 'Lake Road',
            'pincode' => '411001',
        ]);
    }

    public function test_admin_product_sync_imports_inventory_levels_as_warehouse_stock(): void
    {
        $channel = EcommerceChannel::updateOrCreate(
            ['code' => 'hitayu-shopify'],
            [
                'provider' => 'shopify',
                'name' => 'Hitayu (Shopify)',
                'store_domain' => 'example.myshopify.com',
                'is_active' => true,
            ]
        );
        $channelWarehouse = Warehouse::create([
            'channel_id' => $channel->id,
            'shopify_location_id' => '93862068524',
            'name' => 'Main Warehouse',
            'code' => 'HITAYU-SHOPIFY-LOC-93862068524',
            'pickup_location' => 'Plot No. 34',
            'pincode' => '140507',
            'source' => 'shopify',
            'is_active' => true,
        ]);
        config([
            'services.shopify.store_domain' => 'example.myshopify.com',
            'services.shopify.admin_access_token' => 'admin-token',
            'services.shopify.api_version' => '2026-04',
            'services.shopify.sync_page_size' => 50,
        ]);

        Http::fake([
            'https://example.myshopify.com/admin/api/2026-04/products.json*' => Http::response([
                'products' => [
                    [
                        'id' => 457,
                        'title' => 'Cardiac Ras',
                        'status' => 'active',
                        'variants' => [
                            [
                                'id' => 790,
                                'title' => 'Default Title',
                                'sku' => 'Cardiac Ras-1',
                                'price' => '399.00',
                                'inventory_item_id' => 123456,
                                'inventory_quantity' => 14,
                            ],
                        ],
                    ],
                ],
            ]),
            'https://example.myshopify.com/admin/api/2026-04/inventory_levels.json*' => Http::response([
                'inventory_levels' => [
                    [
                        'inventory_item_id' => 123456,
                        'location_id' => 93862068524,
                        'available' => 8,
                    ],
                ],
            ]),
        ]);

        $result = app(ShopifyAdminProductSyncService::class)->syncAll();
        $variantId = (int) DB::table('product_variants')->where('shopify_variant_id', '790')->value('id');
        $unassignedWarehouse = Warehouse::create([
            'shopify_location_id' => '93862068524',
            'name' => 'Shopify Location 93862068524',
            'code' => 'SHOPIFY-93862068524',
            'source' => 'shopify',
            'is_active' => true,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $unassignedWarehouse->id,
            'product_variant_id' => $variantId,
            'quantity' => 2,
        ]);
        app(ShopifyProductImportService::class)->importInventoryPayload([
            'inventory_item_id' => 123456,
            'location_id' => 93862068524,
            'available' => 8,
        ]);

        $this->assertSame(['imported' => 1, 'pages' => 1], $result);
        $this->assertDatabaseHas('warehouses', [
            'shopify_location_id' => '93862068524',
            'channel_id' => $channel->id,
            'name' => 'Main Warehouse',
            'source' => 'shopify',
        ]);
        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $channelWarehouse->id,
            'quantity' => 8,
        ]);
        $this->assertDatabaseMissing('warehouse_stocks', [
            'warehouse_id' => $unassignedWarehouse->id,
            'product_variant_id' => $variantId,
        ]);
        $this->assertDatabaseMissing('warehouses', [
            'id' => $unassignedWarehouse->id,
        ]);
        $this->assertDatabaseHas('stock_ledgers', [
            'sku' => 'Cardiac Ras-1',
            'updated_stock' => 8,
            'source_channel' => 'Inventory Webhook',
        ]);
    }

    public function test_admin_abandoned_checkout_sync_imports_shopify_checkouts_as_recovery_orders(): void
    {
        $orderStaffRole = Role::create(['name' => 'order_staff', 'label' => 'Order Staff']);
        $adminRole = Role::create(['name' => 'admin', 'label' => 'Administrator']);
        $orderStaff = User::factory()->create(['name' => 'Recovery Staff']);
        $admin = User::factory()->create(['name' => 'Admin User']);
        $orderStaff->roles()->attach($orderStaffRole);
        $admin->roles()->attach([$orderStaffRole->id, $adminRole->id]);

        $cachePath = storage_path('framework/testing/shopify-admin-token-checkouts.json');
        @unlink($cachePath);

        config([
            'services.shopify.store_domain' => 'example.myshopify.com',
            'services.shopify.admin_client_id' => 'client-id',
            'services.shopify.admin_client_secret' => 'client-secret',
            'services.shopify.admin_session_token' => 'session-token',
            'services.shopify.admin_token_cache_path' => $cachePath,
            'services.shopify.api_version' => '2026-04',
        ]);

        Http::fake([
            'https://example.myshopify.com/admin/oauth/access_token' => Http::response([
                'access_token' => 'generated-admin-token',
                'expires_in' => 36000,
            ]),
            'https://example.myshopify.com/admin/api/2026-04/checkouts.json*' => Http::response([
                'checkouts' => [
                    [
                        'id' => 555,
                        'token' => 'checkout-token-555',
                        'email' => 'abandoned@example.com',
                        'phone' => '7777777777',
                        'subtotal_price' => '799.00',
                        'total_discounts' => '0.00',
                        'total_tax' => '0.00',
                        'total_price' => '799.00',
                        'payment_due' => '799.00',
                        'currency' => 'INR',
                        'created_at' => '2026-06-19T09:30:00+05:30',
                        'updated_at' => '2026-06-19T09:45:00+05:30',
                        'shipping_address' => [
                            'name' => 'Checkout Buyer',
                            'phone' => '7777777777',
                            'address1' => 'Recovery Road',
                            'city' => 'Delhi',
                            'province' => 'Delhi',
                            'country' => 'India',
                            'zip' => '110001',
                        ],
                        'line_items' => [
                            [
                                'id' => 999,
                                'product_id' => 888,
                                'variant_id' => 777,
                                'title' => 'Herbal Pack',
                                'variant_title' => 'Pack of 1',
                                'sku' => 'HERBAL-1',
                                'price' => '799.00',
                                'quantity' => 1,
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $result = app(ShopifyAbandonedCheckoutSyncService::class)->sync(limit: 1, forceTokenRefresh: true);

        $this->assertSame(['imported' => 1, 'pages' => 1], $result);
        $this->assertDatabaseHas('orders', [
            'source' => 'shopify_abandoned_checkout',
            'source_reference' => 'checkout-token-555',
            'order_number' => 'CHK-checkout-token-555',
            'payment_status' => 'pending',
            'assigned_to' => $orderStaff->id,
        ]);
        $this->assertDatabaseHas('order_items', [
            'shopify_line_item_id' => '999',
            'sku' => 'HERBAL-1',
        ]);
    }
}
