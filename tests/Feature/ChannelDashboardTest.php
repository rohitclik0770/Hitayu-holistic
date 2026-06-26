<?php

namespace Tests\Feature;

use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_channel_buttons_link_to_their_dashboards(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('shopify.dashboard'))
            ->assertOk()
            ->assertSee(route('ivr.dashboard'), false)
            ->assertSee(route('shopify.dashboard'), false)
            ->assertSee(route('erp.shiprocket.segment', 'overview'), false);
    }

    public function test_confirmed_orders_keeps_shopify_orders_sidebar_section_active(): void
    {
        $user = User::factory()->create(['active_section' => 'ecommerce']);

        $this->actingAs($user)
            ->get(route('sales.confirmed-orders'))
            ->assertOk()
            ->assertSee('const dashboardSection = "orders";', false)
            ->assertSee('href="'.route('shopify.dashboard').'"', false);
    }

    public function test_shopify_dashboard_uses_real_order_metrics(): void
    {
        $user = User::factory()->create();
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
            ->assertSee('Today')
            ->assertSee('1,499.00')
            ->assertSee('Recent Shopify Orders');
    }

    public function test_ivr_dashboard_uses_real_call_and_agent_metrics(): void
    {
        $user = User::factory()->create();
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
}
