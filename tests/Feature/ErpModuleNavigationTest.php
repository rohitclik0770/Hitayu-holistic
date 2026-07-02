<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErpModuleNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_erp_module_pages_render(): void
    {
        $user = $this->crmAdminUser();

        foreach ([
            route('erp.dashboard'),
            route('erp.orders.segment', 'all-orders'),
            route('erp.calling'),
            route('erp.packing'),
            route('erp.shiprocket.segment', 'shipments'),
            route('erp.payments'),
            route('erp.reports'),
            route('erp.settings'),
            route('erp.logs'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    public function test_user_can_add_integration_setting_from_settings_page(): void
    {
        $user = $this->crmAdminUser();

        $this->actingAs($user)
            ->post(route('settings.integrations.store'), [
                'provider_key' => 'custom_gateway',
                'provider_name' => 'Custom Gateway',
                'provider_description' => 'Client payment gateway.',
                'provider_icon' => 'ti ti-credit-card',
                'setting_key' => 'api_key',
                'label' => 'API Key',
                'env_key' => 'CUSTOM_GATEWAY_API_KEY',
                'value' => 'test-key',
                'is_required' => '1',
                'is_secret' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('integration_settings', [
            'provider_key' => 'custom_gateway',
            'setting_key' => 'api_key',
            'label' => 'API Key',
        ]);

        $this->actingAs($user)
            ->get(route('settings.integrations'))
            ->assertOk()
            ->assertSee('Custom Gateway')
            ->assertSee('CUSTOM_GATEWAY_API_KEY');
    }

    public function test_product_master_lists_synced_shopify_products(): void
    {
        $user = $this->crmAdminUser();
        $product = Product::create([
            'shopify_product_id' => '8847498772780',
            'name' => 'Brainiac Care',
            'sku' => 'BRAIN-CARE',
            'vendor' => 'Hitayu',
            'product_type' => 'Wellness',
            'image_url' => 'https://cdn.shopify.com/s/files/product.jpg',
            'status' => 'active',
        ]);

        ProductVariant::create([
            'product_id' => $product->id,
            'shopify_variant_id' => '47110001',
            'sku' => 'BRAIN-CARE-1',
            'name' => 'Default Title',
            'price' => 499,
            'meta' => [
                'quantity_available' => 8,
                'price' => ['currencyCode' => 'INR'],
            ],
        ]);

        $this->actingAs($user)
            ->get(route('products'))
            ->assertOk()
            ->assertSee('Products')
            ->assertSee('Brainiac Care')
            ->assertSee('8847498772780')
            ->assertSee('BRAIN-CARE')
            ->assertSee('https://cdn.shopify.com/s/files/product.jpg', false)
            ->assertSee('Active');

        $this->actingAs($user)
            ->get(route('shopify.dashboard'))
            ->assertOk()
            ->assertSee(route('products'), false);
    }

    public function test_order_staff_sidebar_uses_dashboard_link_instead_of_staff_name_list(): void
    {
        $user = $this->crmAdminUser();
        $salesUser = User::factory()->create(['name' => 'Dynamic Sales User']);
        $role = Role::create(['name' => 'sales_executive', 'label' => 'Sales Executive']);

        $salesUser->roles()->attach($role);

        $this->actingAs($user)
            ->get(route('shopify.dashboard'))
            ->assertOk()
            ->assertSee('Assigned Orders Dashboard')
            ->assertSee(route('erp.orders.segment', 'assigned-orders'), false)
            ->assertDontSee('Dynamic Sales User');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function crmAdminUser(array $attributes = []): User
    {
        $this->seed(CrmPermissionSeeder::class);

        $user = User::factory()->create($attributes);
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $user->roles()->syncWithoutDetaching([$adminRole->id]);

        return $user;
    }
}
