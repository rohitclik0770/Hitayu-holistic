<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\EcommerceChannel;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockAudit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\InventoryStockService;
use App\Services\OrderWorkflowService;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class InventoryModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_module_shows_dashboard_and_current_stock(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 3,
        ]);

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'dashboard'))
            ->assertOk()
            ->assertSee('Hitayu Inventory Control')
            ->assertSee('Inventory Actions')
            ->assertSee('Stock Attention')
            ->assertSee('ready to sell')
            ->assertSee('Brainiac Care')
            ->assertSee('Stock Activity');

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'current-stock'))
            ->assertOk()
            ->assertSee('Hitayu Current Stock')
            ->assertSee('Add 1000 Stock')
            ->assertSee('Brainiac Care')
            ->assertSee('BRAIN-CARE-1')
            ->assertSee('Current Stock')
            ->assertSee('Warehouses')
            ->assertDontSee('Calling Orders');
    }

    public function test_crm_order_stock_changes_create_auditable_ledger_entries(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 10,
        ]);
        $order = Order::create([
            'order_number' => 'IVR12345',
            'source' => 'ivr',
            'status' => OrderStatus::PaymentPending,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 998,
            'grand_total' => 998,
            'currency' => 'INR',
            'ordered_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Brainiac Care',
            'quantity' => 2,
            'unit_price' => 499,
            'line_total' => 998,
        ]);

        $this->actingAs($user);
        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'IVR Order');

        $variant->refresh();
        $this->assertSame(10, $variant->total_stock);
        $this->assertSame(2, $variant->reserved_stock);
        $this->assertSame(0, $variant->out_stock);
        $this->assertSame(8, $variant->available_stock);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('stock_ledgers', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'previous_stock' => 0,
            'updated_stock' => 2,
            'quantity_changed' => 2,
            'movement_type' => 'debit',
            'source_channel' => 'IVR Order',
            'reference_id' => 'IVR12345',
            'actor_type' => 'user',
            'created_by' => $user->id,
        ]);

        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::Cancelled, 'Customer cancelled.');

        $variant->refresh();
        $this->assertSame(10, $variant->total_stock);
        $this->assertSame(0, $variant->reserved_stock);
        $this->assertSame(10, $variant->available_stock);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 0,
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('stock_ledgers', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'previous_stock' => 2,
            'updated_stock' => 0,
            'quantity_changed' => 2,
            'movement_type' => 'credit',
            'source_channel' => 'Return / Cancellation',
        ]);

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'stock-activity'))
            ->assertOk()
            ->assertSee('Hitayu Stock Activity')
            ->assertSee('Brainiac Care')
            ->assertSee('IVR12345')
            ->assertSee('Return / Cancellation');
    }

    public function test_stock_ledger_writes_legacy_quantity_columns_when_present(): void
    {
        $user = $this->crmAdminUser();
        Schema::table('stock_ledgers', function (Blueprint $table): void {
            $table->integer('quantity_delta');
            $table->integer('balance_after');
        });

        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 10,
        ]);

        $this->actingAs($user);
        app(InventoryStockService::class)->adjustVariant($variant, -2, 'Shopify Order', null, 'Legacy ledger compatibility.');

        $this->assertDatabaseHas('stock_ledgers', [
            'product_variant_id' => $variant->id,
            'quantity_changed' => 2,
            'quantity_delta' => -2,
            'balance_after' => 8,
            'movement_type' => 'debit',
        ]);
    }

    public function test_bulk_stock_action_adds_one_thousand_to_active_variants(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 25,
        ]);

        $this->actingAs($user)
            ->post(route('erp.inventory.bootstrap-crm-stock'), [
                'quantity' => 1000,
                'mode' => 'increment',
            ])
            ->assertRedirect(route('erp.inventory.index', ['segment' => 'stock-activity']))
            ->assertSessionHas('success');

        $this->assertSame(1025, $variant->refresh()->total_stock);
        $this->assertDatabaseHas('stock_ledgers', [
            'product_variant_id' => $variant->id,
            'previous_stock' => 25,
            'updated_stock' => 1025,
            'quantity_changed' => 1000,
            'movement_type' => 'credit',
            'source_channel' => 'CRM Bulk Stock',
            'actor_type' => 'user',
            'created_by' => $user->id,
        ]);
    }

    public function test_stock_audit_can_count_and_post_warehouse_variances(): void
    {
        $user = $this->crmAdminUser();
        $warehouse = Warehouse::create([
            'name' => 'Main Warehouse',
            'code' => 'MAIN',
            'is_active' => true,
        ]);
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 10,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 10,
        ]);

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'stock-audit'))
            ->assertOk()
            ->assertSee('New Stock Audit')
            ->assertSee('Recent Audits');

        $this->actingAs($user)
            ->post(route('erp.inventory.stock-audits.store'), [
                'warehouse_id' => $warehouse->id,
                'notes' => 'Cycle count',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $audit = StockAudit::query()->latest()->firstOrFail();
        $item = $audit->items()->firstOrFail();

        $this->actingAs($user)
            ->put(route('erp.inventory.stock-audits.update', $audit), [
                'items' => [
                    $item->id => [
                        'counted_quantity' => 7,
                        'remarks' => 'Short by three',
                    ],
                ],
            ])
            ->assertRedirect(route('erp.inventory.index', ['segment' => 'stock-audit', 'audit_id' => $audit->id]))
            ->assertSessionHas('success');

        $this->assertSame(-3, $item->refresh()->variance_quantity);

        $this->actingAs($user)
            ->post(route('erp.inventory.stock-audits.complete', $audit))
            ->assertRedirect(route('erp.inventory.index', ['segment' => 'stock-audit', 'audit_id' => $audit->id]))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('stock_audits', [
            'id' => $audit->id,
            'status' => 'completed',
            'system_quantity' => 10,
            'counted_quantity' => 7,
            'variance_quantity' => -3,
            'completed_by' => $user->id,
        ]);
        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $warehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 7,
        ]);
        $this->assertSame(7, $variant->refresh()->total_stock);
        $this->assertDatabaseHas('stock_ledgers', [
            'warehouse_id' => $warehouse->id,
            'product_variant_id' => $variant->id,
            'previous_stock' => 10,
            'updated_stock' => 7,
            'quantity_changed' => 3,
            'movement_type' => 'debit',
            'source_channel' => 'Stock Audit',
            'actor_type' => 'user',
            'created_by' => $user->id,
        ]);
    }

    public function test_order_cannot_reserve_more_than_available_stock(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 2,
        ]);
        $order = Order::create([
            'order_number' => 'IVR-OVERSELL',
            'source' => 'ivr',
            'status' => OrderStatus::PaymentPending,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 1497,
            'grand_total' => 1497,
            'currency' => 'INR',
            'ordered_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Brainiac Care',
            'quantity' => 3,
            'unit_price' => 499,
            'line_total' => 1497,
        ]);

        $this->actingAs($user);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Insufficient stock');

        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'IVR Order');
    }

    public function test_pickup_status_can_move_directly_to_out_stock_when_available(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 5,
        ]);
        $order = Order::create([
            'order_number' => 'IVR-PICKUP',
            'source' => 'ivr',
            'status' => OrderStatus::PickupScheduled,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 998,
            'grand_total' => 998,
            'currency' => 'INR',
            'ordered_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Brainiac Care',
            'quantity' => 2,
            'unit_price' => 499,
            'line_total' => 998,
        ]);

        $this->actingAs($user);
        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'IVR Order');

        $variant->refresh();
        $this->assertSame(5, $variant->total_stock);
        $this->assertSame(0, $variant->reserved_stock);
        $this->assertSame(2, $variant->out_stock);
        $this->assertSame(3, $variant->available_stock);
    }

    public function test_inventory_header_tab_renders_after_shiprocket(): void
    {
        $user = $this->crmAdminUser();

        $html = $this->actingAs($user)->get(route('shopify.dashboard'))->getContent();

        $this->assertStringContainsString(route('erp.inventory.index', 'dashboard'), $html);
        $this->assertLessThan(
            strpos($html, route('erp.inventory.index', 'dashboard')),
            strpos($html, route('erp.shiprocket.segment', 'overview')),
            'Inventory tab should render after Shiprocket.'
        );
    }

    public function test_order_reaching_pickup_moves_reserved_stock_to_out_stock_and_rto_restores_it(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 10,
        ]);
        $order = Order::create([
            'order_number' => 'IVR54321',
            'source' => 'ivr',
            'status' => OrderStatus::PaymentPending,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 1497,
            'grand_total' => 1497,
            'currency' => 'INR',
            'ordered_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Brainiac Care',
            'quantity' => 3,
            'unit_price' => 499,
            'line_total' => 1497,
        ]);

        $this->actingAs($user);
        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'IVR Order');

        $variant->refresh();
        $this->assertSame(10, $variant->total_stock);
        $this->assertSame(3, $variant->reserved_stock);
        $this->assertSame(0, $variant->out_stock);
        $this->assertSame(7, $variant->available_stock);

        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::PickupScheduled, 'Manifest generated in Shiprocket.');

        $variant->refresh();
        $this->assertSame(10, $variant->total_stock);
        $this->assertSame(0, $variant->reserved_stock);
        $this->assertSame(3, $variant->out_stock);
        $this->assertSame(7, $variant->available_stock);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 3,
            'status' => 'out',
        ]);

        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::RtoInitiated, 'RTO initiated.');
        $this->assertSame(3, $variant->refresh()->out_stock);

        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::RtoReceived, 'RTO received at warehouse.');

        $variant->refresh();
        $this->assertSame(10, $variant->total_stock);
        $this->assertSame(0, $variant->reserved_stock);
        $this->assertSame(0, $variant->out_stock);
        $this->assertSame(10, $variant->available_stock);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 0,
            'status' => 'released',
        ]);
    }

    public function test_order_delivered_permanently_consumes_stock(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'total_stock' => 10,
        ]);
        $order = Order::create([
            'order_number' => 'IVR99999',
            'source' => 'ivr',
            'status' => OrderStatus::PaymentPending,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 998,
            'grand_total' => 998,
            'currency' => 'INR',
            'ordered_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Brainiac Care',
            'quantity' => 2,
            'unit_price' => 499,
            'line_total' => 998,
        ]);

        $this->actingAs($user);
        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'IVR Order');
        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::PickupScheduled, 'Manifest generated.');
        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::Delivered, 'Delivered to customer.');

        $variant->refresh();
        $this->assertSame(8, $variant->total_stock);
        $this->assertSame(0, $variant->reserved_stock);
        $this->assertSame(0, $variant->out_stock);
        $this->assertSame(8, $variant->available_stock);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 0,
            'status' => 'consumed',
        ]);
        $this->assertDatabaseHas('stock_ledgers', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'previous_stock' => 10,
            'updated_stock' => 8,
            'quantity_changed' => 2,
            'movement_type' => 'debit',
            'source_channel' => 'IVR Order',
        ]);
    }

    public function test_warehouses_can_be_synced_from_shopify_admin_locations(): void
    {
        $user = $this->crmAdminUser();
        config([
            'services.shopify.admin_access_token' => 'admin-token',
            'services.shopify.api_version' => '2026-04',
        ]);
        EcommerceChannel::query()->delete();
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

        Http::fake([
            'https://store-one.myshopify.com/admin/api/2026-04/locations.json*' => Http::response([
                'locations' => [
                    [
                        'id' => 93862068524,
                        'name' => 'Mumbai Fulfillment',
                        'address1' => 'Unit 12',
                        'city' => 'Mumbai',
                        'province' => 'Maharashtra',
                        'zip' => '400001',
                        'active' => true,
                    ],
                ],
            ]),
            'https://store-two.myshopify.com/admin/api/2026-04/locations.json*' => Http::response([
                'locations' => [
                    [
                        'id' => 998877,
                        'name' => 'Delhi Stock Point',
                        'address1' => 'Warehouse Road',
                        'city' => 'Delhi',
                        'zip' => '110001',
                        'active' => true,
                    ],
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->post(route('erp.inventory.sync-warehouses'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('warehouses', [
            'channel_id' => $primaryChannel->id,
            'shopify_location_id' => '93862068524',
            'name' => 'Mumbai Fulfillment',
            'pincode' => '400001',
            'source' => 'shopify',
        ]);
        $this->assertDatabaseHas('warehouses', [
            'channel_id' => $secondaryChannel->id,
            'shopify_location_id' => '998877',
            'name' => 'Delhi Stock Point',
            'source' => 'shopify',
        ]);

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'warehouses'))
            ->assertOk()
            ->assertSee('Warehouse Locations')
            ->assertSee('Mumbai Fulfillment')
            ->assertSee('93862068524');

        $this->actingAs($user)
            ->post(route('erp.inventory.sync-warehouses', ['channel_id' => $primaryChannel->id]))
            ->assertRedirect();

        $this->assertSame(2, Warehouse::query()->count());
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
