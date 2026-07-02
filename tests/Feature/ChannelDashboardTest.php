<?php

namespace Tests\Feature;

use App\Models\EcommerceChannel;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_channel_buttons_link_to_their_dashboards(): void
    {
        $user = $this->crmAdminUser();

        $this->actingAs($user)
            ->get(route('shopify.dashboard'))
            ->assertOk()
            ->assertSee(route('ivr.dashboard'), false)
            ->assertSee(route('shopify.dashboard'), false)
            ->assertSee(route('erp.shiprocket.segment', 'overview'), false)
            ->assertSee(route('erp.inventory.index', 'current-stock'), false);
    }

    public function test_confirmed_orders_keeps_shopify_orders_sidebar_section_active(): void
    {
        $user = $this->crmAdminUser(['active_section' => 'ecommerce']);

        $this->actingAs($user)
            ->get(route('sales.confirmed-orders'))
            ->assertOk()
            ->assertSee('const dashboardSection = "orders";', false)
            ->assertSee('href="'.route('shopify.dashboard').'"', false);
    }

    public function test_shopify_dashboard_uses_real_order_metrics(): void
    {
        $user = $this->crmAdminUser();
        Order::factory()->create([
            'source' => 'shopify',
            'payment_status' => 'paid',
            'grand_total' => 1499,
            'ordered_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('shopify.dashboard'))
            ->assertOk()
            ->assertSee('Shopify Orders')
            ->assertSee('Shopify Revenue')
            ->assertSee('1,499.00')
            ->assertSee('Recent Shopify Orders');
    }

    public function test_shopify_dashboard_can_show_combined_and_individual_channel_metrics(): void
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

        Order::factory()->create([
            'source' => 'shopify',
            'channel_id' => $primaryChannel->id,
            'payment_status' => 'paid',
            'grand_total' => 1000,
            'ordered_at' => now(),
        ]);
        Order::factory()->create([
            'source' => 'shopify',
            'channel_id' => $secondaryChannel->id,
            'payment_status' => 'paid',
            'grand_total' => 500,
            'ordered_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('shopify.dashboard'))
            ->assertOk()
            ->assertSee('1,500.00');

        $this->actingAs($user)
            ->get(route('shopify.dashboard', ['channel_id' => $primaryChannel->id]))
            ->assertOk()
            ->assertSee('Store One')
            ->assertSee('1,000.00')
            ->assertDontSee('500.00');
    }

    public function test_ivr_dashboard_uses_real_call_and_agent_metrics(): void
    {
        $user = $this->crmAdminUser();
        $agent = User::factory()->create(['name' => 'Call Agent']);
        IvrAgentProfile::create([
            'user_id' => $agent->id,
            'executive_number' => '9876543210',
            'is_available' => true,
        ]);
        IvrCall::create([
            'call_reference' => 'CALL-1',
            'assigned_to' => $agent->id,
            'status' => 'answered',
            'started_at' => now(),
            'duration_seconds' => 90,
        ]);

        $this->actingAs($user)
            ->get(route('ivr.dashboard'))
            ->assertOk()
            ->assertSee('IVR Calling')
            ->assertSee('Call Agent')
            ->assertSee('90s')
            ->assertSee('Recent Calls');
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
