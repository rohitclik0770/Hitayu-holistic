<?php

namespace Tests\Feature;

use App\Models\EcommerceChannel;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_module_shows_current_stock_and_stock_ledger(): void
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
            'meta' => ['quantity_available' => 8],
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'name' => 'Hitayu Main Warehouse',
            'code' => 'HITAYU-MAIN',
            'pickup_location' => 'Indore',
            'pincode' => '452001',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('stock_ledgers')->insert([
            'product_variant_id' => $variant->id,
            'warehouse_id' => $warehouseId,
            'movement_type' => 'stock_in',
            'quantity_delta' => 12,
            'balance_after' => 12,
            'note' => 'Opening balance',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'current-stock'))
            ->assertOk()
            ->assertSee('Hitayu Inventory')
            ->assertSee('Hitayu Current Stock')
            ->assertSee('Brainiac Care')
            ->assertSee('BRAIN-CARE-1')
            ->assertSee('Current Stock')
            ->assertSee('Stock Ledger')
            ->assertDontSee('Calling Orders')
            ->assertDontSee('Warehouses');

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'movements'))
            ->assertOk()
            ->assertSee('Stock Ledger')
            ->assertSee('Opening balance')
            ->assertSee('Hitayu Main Warehouse');
    }

    public function test_inventory_header_tab_renders_after_shiprocket(): void
    {
        $user = $this->crmAdminUser();

        $html = $this->actingAs($user)->get(route('shopify.dashboard'))->getContent();

        $this->assertStringContainsString(route('erp.inventory.index', 'current-stock'), $html);
        $this->assertLessThan(
            strpos($html, route('erp.inventory.index', 'current-stock')),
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
