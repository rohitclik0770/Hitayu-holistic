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
use App\Models\User;
use App\Services\InventoryStockService;
use App\Services\OrderWorkflowService;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'meta' => ['quantity_available' => 3],
        ]);

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'dashboard'))
            ->assertOk()
            ->assertSee('Hitayu Inventory')
            ->assertSee('Inventory Health')
            ->assertSee('Stock Attention')
            ->assertSee('Ready to Sell')
            ->assertSee('Brainiac Care')
            ->assertSee('Stock Activity');

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'current-stock'))
            ->assertOk()
            ->assertSee('Hitayu Current Stock')
            ->assertSee('Brainiac Care')
            ->assertSee('BRAIN-CARE-1')
            ->assertSee('Current Stock')
            ->assertDontSee('Calling Orders')
            ->assertDontSee('Warehouses');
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
            'meta' => ['quantity_available' => 10],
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

        $this->assertSame(8, (int) data_get($variant->refresh()->meta, 'quantity_available'));
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('stock_ledgers', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'previous_stock' => 10,
            'updated_stock' => 8,
            'quantity_changed' => 2,
            'movement_type' => 'debit',
            'source_channel' => 'IVR Order',
            'reference_id' => 'IVR12345',
            'actor_type' => 'user',
            'created_by' => $user->id,
        ]);

        app(OrderWorkflowService::class)->transition($order->refresh(), OrderStatus::Cancelled, 'Customer cancelled.');

        $this->assertSame(10, (int) data_get($variant->refresh()->meta, 'quantity_available'));
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 0,
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('stock_ledgers', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'previous_stock' => 8,
            'updated_stock' => 10,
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

    public function test_current_stock_can_be_filtered_by_channel(): void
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
        $primaryProduct = Product::create([
            'channel_id' => $primaryChannel->id,
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'status' => 'active',
        ]);
        $secondaryProduct = Product::create([
            'channel_id' => $secondaryChannel->id,
            'name' => 'Calm Gummies',
            'sku' => 'CALM-GUM',
            'status' => 'active',
        ]);

        ProductVariant::create([
            'channel_id' => $primaryChannel->id,
            'product_id' => $primaryProduct->id,
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'meta' => ['quantity_available' => 8],
        ]);
        ProductVariant::create([
            'channel_id' => $secondaryChannel->id,
            'product_id' => $secondaryProduct->id,
            'sku' => 'CALM-GUM-1',
            'name' => 'Default Title',
            'price' => 299,
            'meta' => ['quantity_available' => 15],
        ]);

        $this->actingAs($user)
            ->get(route('erp.inventory.index', ['segment' => 'current-stock', 'channel_id' => $primaryChannel->id]))
            ->assertOk()
            ->assertSee('Store One')
            ->assertSee('Brainiac Care')
            ->assertSee('BRAIN-CARE-1')
            ->assertDontSee('Calm Gummies')
            ->assertDontSee('CALM-GUM-1');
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
