<?php

namespace Tests\Feature;

use App\Models\EcommerceChannel;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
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
            ->assertDontSee('Stock Ledger');

        $this->actingAs($user)
            ->get(route('erp.inventory.index', 'current-stock'))
            ->assertOk()
            ->assertSee('Hitayu Current Stock')
            ->assertSee('Brainiac Care')
            ->assertSee('BRAIN-CARE-1')
            ->assertSee('Current Stock')
            ->assertDontSee('Stock Ledger')
            ->assertDontSee('Calling Orders')
            ->assertDontSee('Warehouses');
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
