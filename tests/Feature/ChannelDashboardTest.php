<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\EcommerceChannel;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\IvrCallAction;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SupportStaff;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\IvrCallQueueFilterService;
use App\Services\StaffDataScopeService;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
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
            ->assertSee(route('erp.inventory.index', 'dashboard'), false)
            ->assertSee(route('support.segment', 'all'), false);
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
        $customer = Customer::create([
            'name' => 'Recent Call Customer',
            'phone' => '+919814354786',
        ]);
        IvrCall::create([
            'call_reference' => 'CALL-1',
            'customer_id' => $customer->id,
            'customer_number' => $customer->phone,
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
            ->assertSee('Recent Call Customer')
            ->assertSee('+919814354786')
            ->assertSee('90s')
            ->assertSee('Recent Calls');
    }

    public function test_ivr_executive_edit_payload_and_update_path_work(): void
    {
        $user = $this->crmAdminUser();
        $agent = User::factory()->create(['name' => 'Editable Executive']);
        $ivrRole = Role::firstOrCreate(
            ['name' => 'ivr_staff'],
            ['label' => 'IVR Staff']
        );
        $agent->roles()->syncWithoutDetaching([$ivrRole->id]);
        IvrAgentProfile::create([
            'user_id' => $agent->id,
            'executive_number' => '7973108145',
            'priority' => 100,
            'max_open_calls' => 100,
            'is_available' => true,
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'))
            ->assertOk()
            ->assertSee('Editable Executive')
            ->assertSee('class="btn btn-sm btn-outline-primary ivr-agent-edit-btn"', false)
            ->assertSee('data-user-id="'.$agent->id.'"', false)
            ->assertSee('data-executive-number="7973108145"', false);

        $this->actingAs($user)
            ->post(route('ivr.agents.store'), [
                'user_id' => $agent->id,
                'executive_number' => '7087449879',
                'priority' => 25,
                'max_open_calls' => 12,
                'is_available' => '0',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('ivr_agent_profiles', 1);
        $this->assertDatabaseHas('ivr_agent_profiles', [
            'user_id' => $agent->id,
            'executive_number' => '7087449879',
            'priority' => 25,
            'max_open_calls' => 12,
            'is_available' => false,
        ]);
    }

    public function test_ivr_dashboard_ajax_poll_returns_rendered_content_partial(): void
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

        $response = $this->actingAs($user)
            ->get(route('ivr.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonStructure(['html']);

        $this->assertStringContainsString('Call Agent', $response->json('html'));
        $this->assertStringContainsString('90s', $response->json('html'));
    }

    public function test_ivr_dashboard_follow_up_stat_matches_calling_queue_summary(): void
    {
        $user = $this->crmAdminUser();
        $agent = User::factory()->create(['name' => 'Followup Agent']);
        IvrAgentProfile::create([
            'user_id' => $agent->id,
            'executive_number' => '9876543210',
            'is_available' => true,
        ]);
        $call = IvrCall::create([
            'call_reference' => 'CALL-DASH-FOLLOW-UP',
            'assigned_to' => $agent->id,
            'status' => 'answered',
            'started_at' => now()->subDays(3),
        ]);

        IvrCallAction::create([
            'ivr_call_id' => $call->id,
            'user_id' => $user->id,
            'action' => 'follow_up',
            'followup_at' => now(),
            'remarks' => 'Dashboard should count this active follow-up.',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
        $futureCall = IvrCall::create([
            'call_reference' => 'CALL-DASH-FUTURE-FOLLOW-UP',
            'assigned_to' => $agent->id,
            'status' => 'answered',
            'started_at' => now()->subDays(2),
        ]);

        IvrCallAction::create([
            'ivr_call_id' => $futureCall->id,
            'user_id' => $user->id,
            'action' => 'follow_up',
            'followup_at' => now()->addDay(),
            'remarks' => 'Dashboard should count the same active follow-up bucket as the queue.',
        ]);

        $this->actingAs($user)
            ->get(route('ivr.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Follow Up', '2']);
    }

    public function test_ivr_calls_ajax_poll_returns_summary_without_full_page(): void
    {
        $user = $this->crmAdminUser();
        $agent = User::factory()->create(['name' => 'Call Agent']);
        IvrAgentProfile::create([
            'user_id' => $agent->id,
            'executive_number' => '9876543211',
            'is_available' => true,
        ]);
        IvrCall::create([
            'call_reference' => 'CALL-ANSWERED-1',
            'assigned_to' => $agent->id,
            'status' => 'answered',
            'started_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonStructure(['summary', 'summary_html', 'queue_snapshot', 'refresh_snapshot']);

        $this->assertSame(1, $response->json('summary.answered'));
        $this->assertStringContainsString('Answered', $response->json('summary_html'));
        $this->assertStringNotContainsString('Queue Calls', $response->json('summary_html'));
        $this->assertStringNotContainsString('ivrFilterForm', $response->json('summary_html'));
    }

    public function test_ivr_calls_ajax_poll_snapshot_changes_when_ongoing_call_ends(): void
    {
        $user = $this->crmAdminUser();
        $call = IvrCall::create([
            'call_reference' => 'CALL-ONGOING-ENDS-1',
            'assigned_to' => $user->id,
            'status' => 'answered',
            'started_at' => now(),
            'ended_at' => null,
        ]);

        $initial = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonStructure(['ongoing_snapshot', 'refresh_snapshot']);

        $this->assertSame(1, $initial->json('ongoing_snapshot.ongoing_calls'));

        $call->update(['ended_at' => now()]);

        $afterEnd = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        $this->assertSame(0, $afterEnd->json('ongoing_snapshot.ongoing_calls'));
        $this->assertNotSame($initial->json('refresh_snapshot'), $afterEnd->json('refresh_snapshot'));
    }

    public function test_support_ticket_calls_are_excluded_from_ivr_calling_queue_and_summary(): void
    {
        $user = $this->crmAdminUser();
        $salesCall = IvrCall::create([
            'call_reference' => 'SALES-CALL-VISIBLE',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'started_at' => now(),
        ]);
        $supportCall = IvrCall::create([
            'call_reference' => 'SUPPORT-CALL-HIDDEN',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'started_at' => now(),
        ]);

        SupportTicket::create([
            'ticket_number' => 'TCKT-QUEUE-EXCLUSION',
            'ivr_call_id' => $supportCall->id,
            'assigned_to' => $user->id,
            'source' => 'ivr',
            'source_reference' => $supportCall->call_reference,
            'status' => 'open',
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'))
            ->assertOk()
            ->assertSee($salesCall->call_reference)
            ->assertDontSee($supportCall->call_reference);

        $summary = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('summary');

        $this->assertSame(1, $summary['answered']);
    }

    public function test_support_ticket_customer_details_can_be_updated(): void
    {
        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'Support Customer',
            'phone' => '+919279500009',
            'email' => null,
        ]);
        $ticket = SupportTicket::create([
            'ticket_number' => 'TCKT-CUSTOMER-EDIT',
            'customer_id' => $customer->id,
            'source' => 'ivr',
            'source_reference' => 'CALL-CUSTOMER-EDIT',
            'customer_name' => 'Support Customer',
            'phone' => '+919279500009',
            'email' => null,
            'subject' => 'IVR call - answered',
            'status' => 'open',
            'category' => 'general',
            'priority' => 'medium',
            'assigned_to' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('support.show', $ticket))
            ->assertOk()
            ->assertSee('Edit Customer')
            ->assertSee('Edit Customer Details')
            ->assertSee('Support Customer');

        $this->actingAs($user)
            ->post(route('support.action', $ticket), [
                'action' => 'update_customer',
                'customer_name' => 'Rohit Customer',
                'phone' => '9876543210',
                'email' => 'rohit.customer@example.test',
                'remarks' => 'Corrected from support call.',
            ])
            ->assertRedirect(route('support.show', $ticket));

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Rohit Customer',
            'phone' => '+919876543210',
            'email' => 'rohit.customer@example.test',
        ]);
        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'customer_name' => 'Rohit Customer',
            'phone' => '+919876543210',
            'email' => 'rohit.customer@example.test',
        ]);
        $this->assertDatabaseHas('support_ticket_activities', [
            'support_ticket_id' => $ticket->id,
            'event' => 'customer_details_updated',
            'description' => 'Corrected from support call.',
        ]);
    }

    public function test_support_all_segment_shows_full_ticket_card_listing(): void
    {
        $user = $this->crmAdminUser();
        $ongoingCall = IvrCall::create([
            'call_reference' => 'CALL-ALL-ONGOING',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'started_at' => now(),
        ]);
        SupportTicket::create([
            'ticket_number' => 'TCKT-ALL-OPEN',
            'ivr_call_id' => $ongoingCall->id,
            'source' => 'manual',
            'source_reference' => 'MANUAL-ALL-OPEN',
            'customer_name' => 'Open Support Customer',
            'phone' => '+919000000001',
            'subject' => 'Open issue',
            'status' => 'open',
            'category' => 'general',
            'priority' => 'medium',
            'assigned_to' => $user->id,
        ]);
        SupportTicket::create([
            'ticket_number' => 'TCKT-ALL-CLOSED',
            'source' => 'ivr',
            'source_reference' => 'CALL-ALL-CLOSED',
            'customer_name' => 'Closed Support Customer',
            'phone' => '+919000000002',
            'subject' => 'Closed issue',
            'status' => 'closed',
            'category' => 'order_issue',
            'priority' => 'high',
            'assigned_to' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('support.segment', 'all'))
            ->assertOk()
            ->assertSee('data-bs-target="#supportFilterPanel"', false)
            ->assertSee('id="supportFilterPanel"', false)
            ->assertSee('support-ticket-card', false)
            ->assertSee('is-status-open', false)
            ->assertSee('is-status-closed', false)
            ->assertSee('is-ongoing', false)
            ->assertSee('Ongoing')
            ->assertDontSee("Today's Ticket Activity")
            ->assertSee('TCKT-ALL-OPEN')
            ->assertSee('TCKT-ALL-CLOSED')
            ->assertSee('Open Support Customer')
            ->assertSee('Closed Support Customer');
    }

    public function test_support_dashboard_permission_sees_only_own_support_tickets_for_non_admin_staff(): void
    {
        $permission = Permission::create([
            'name' => 'dashboard.support',
            'label' => 'Open support dashboard',
            'module' => 'Dashboard',
            'action' => 'support',
        ]);
        $role = Role::create([
            'name' => 'support_dashboard_viewer',
            'label' => 'Support Dashboard Viewer',
        ]);
        $role->permissions()->attach($permission);
        $viewer = User::factory()->create(['name' => 'Support Viewer']);
        $viewer->roles()->attach($role);
        $otherStaff = User::factory()->create(['name' => 'Other Support Staff']);

        SupportTicket::create([
            'ticket_number' => 'TCKT-OWN-VISIBLE',
            'source' => 'ivr',
            'source_reference' => 'CALL-OWN-VISIBLE',
            'customer_name' => 'Own Support Customer',
            'phone' => '+919000000112',
            'subject' => 'Visible to assigned support user',
            'status' => 'open',
            'category' => 'general',
            'priority' => 'medium',
            'assigned_to' => $viewer->id,
        ]);
        SupportTicket::create([
            'ticket_number' => 'TCKT-OTHER-HIDDEN',
            'source' => 'ivr',
            'source_reference' => 'CALL-OTHER-HIDDEN',
            'customer_name' => 'Other Support Customer',
            'phone' => '+919000000111',
            'subject' => 'Hidden from other support users',
            'status' => 'open',
            'category' => 'general',
            'priority' => 'medium',
            'assigned_to' => $otherStaff->id,
        ]);

        $this->actingAs($viewer)
            ->get(route('support.segment', 'all'))
            ->assertOk()
            ->assertSee('1 ticket in this view')
            ->assertSee('TCKT-OWN-VISIBLE')
            ->assertSee('Own Support Customer')
            ->assertDontSee('TCKT-OTHER-HIDDEN')
            ->assertDontSee('Other Support Customer');
    }

    public function test_support_dashboard_cards_and_workload_follow_staff_reporting_scope(): void
    {
        $permission = Permission::create([
            'name' => 'dashboard.support',
            'label' => 'Open support dashboard',
            'module' => 'Dashboard',
            'action' => 'support',
        ]);
        $role = Role::create([
            'name' => 'support_dashboard_viewer',
            'label' => 'Support Dashboard Viewer',
        ]);
        $role->permissions()->attach($permission);

        $manager = User::factory()->create(['name' => 'Support Manager']);
        $staff = User::factory()->create([
            'name' => 'Scoped Support Staff',
            'reporting_manager_id' => $manager->id,
        ]);
        $outsideStaff = User::factory()->create(['name' => 'Outside Support Staff']);
        $manager->roles()->attach($role);
        $staff->roles()->attach($role);

        SupportStaff::create(['user_id' => $staff->id, 'is_available' => true]);
        SupportStaff::create(['user_id' => $outsideStaff->id, 'is_available' => true]);

        SupportTicket::create([
            'ticket_number' => 'TCKT-SCOPED-OWN',
            'source' => 'ivr',
            'source_reference' => 'CALL-SCOPED-OWN',
            'customer_name' => 'Scoped Customer',
            'phone' => '+919000000113',
            'subject' => 'Scoped ticket',
            'status' => 'open',
            'category' => 'general',
            'priority' => 'medium',
            'assigned_to' => $staff->id,
        ]);
        SupportTicket::create([
            'ticket_number' => 'TCKT-SCOPED-OUTSIDE',
            'source' => 'ivr',
            'source_reference' => 'CALL-SCOPED-OUTSIDE',
            'customer_name' => 'Outside Customer',
            'phone' => '+919000000114',
            'subject' => 'Outside ticket',
            'status' => 'open',
            'category' => 'general',
            'priority' => 'medium',
            'assigned_to' => $outsideStaff->id,
        ]);

        $this->actingAs($staff)
            ->get(route('support.index'))
            ->assertOk()
            ->assertSee('1 new tickets')
            ->assertSee('Scoped Support Staff')
            ->assertDontSee('Outside Support Staff');

        $this->actingAs($manager)
            ->get(route('support.index'))
            ->assertOk()
            ->assertSee('1 new tickets')
            ->assertSee('Scoped Support Staff')
            ->assertDontSee('Outside Support Staff');
    }

    public function test_adding_support_staff_grants_support_dashboard_permission(): void
    {
        $admin = $this->crmAdminUser();
        $staff = User::factory()->create([
            'name' => 'New Support Dashboard Staff',
            'email' => 'new-support-dashboard@example.test',
        ]);

        $this->actingAs($admin)
            ->post(route('support.staff.store'), [
                'user_id' => $staff->id,
                'ivr_number' => '9876500011',
                'department' => 'Support',
                'max_open_tickets' => 10,
                'priority' => 100,
            ])
            ->assertRedirect(route('support.staff.index'));

        $this->assertTrue(
            $staff->fresh()->roles()
                ->whereHas('permissions', fn ($query) => $query->where('name', 'dashboard.support'))
                ->exists()
        );
    }

    public function test_ivr_calls_not_handled_filter_matches_the_not_handled_summary_count(): void
    {
        $user = $this->crmAdminUser();
        $agent = User::factory()->create(['name' => 'Not Handled Agent']);

        IvrCall::create([
            'call_reference' => 'CALL-ASSIGNED-NOT-HANDLED',
            'status' => 'answered',
            'assigned_to' => $agent->id,
            'handled_at' => null,
            'customer_number' => '+919810244068',
            'started_at' => now(),
        ]);
        IvrCall::create([
            'call_reference' => 'CALL-UNASSIGNED-QUEUE',
            'status' => 'received',
            'assigned_to' => null,
            'handled_at' => null,
            'customer_number' => '+919810244069',
            'started_at' => now(),
        ]);
        IvrCall::create([
            'call_reference' => 'CALL-ASSIGNED-HANDLED',
            'status' => 'answered',
            'assigned_to' => $agent->id,
            'handled_at' => now(),
            'customer_number' => '+919810244070',
            'started_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', ['status' => 'assigned_calls']))
            ->assertOk()
            ->assertSee('CALL-ASSIGNED-NOT-HANDLED')
            ->assertDontSee('CALL-UNASSIGNED-QUEUE')
            ->assertDontSee('CALL-ASSIGNED-HANDLED');

        $summary = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->json('summary');

        $this->assertSame(1, $summary['not_handled']);
    }

    public function test_duplicate_missed_calls_are_hidden_after_any_executive_sets_follow_up(): void
    {
        $user = $this->crmAdminUser();
        $firstExecutive = User::factory()->create(['name' => 'First Followup Executive']);
        $secondExecutive = User::factory()->create(['name' => 'Second Missed Executive']);
        $customerNumber = '+91 98102 44068';

        IvrCall::create([
            'call_reference' => 'CALL-MISSED-FIRST-EXECUTIVE',
            'status' => 'missed',
            'assigned_to' => $firstExecutive->id,
            'customer_number' => $customerNumber,
            'started_at' => now()->subMinutes(3),
        ]);
        IvrCall::create([
            'call_reference' => 'CALL-MISSED-SECOND-EXECUTIVE',
            'status' => 'missed',
            'assigned_to' => $secondExecutive->id,
            'customer_number' => '9810244068',
            'started_at' => now()->subMinutes(2),
        ]);
        $followUpCall = IvrCall::create([
            'call_reference' => 'CALL-FOLLOW-UP-WINNER',
            'status' => 'answered',
            'assigned_to' => $firstExecutive->id,
            'customer_number' => '09810244068',
            'started_at' => now()->subMinutes(5),
        ]);
        IvrCallAction::create([
            'ivr_call_id' => $followUpCall->id,
            'user_id' => $firstExecutive->id,
            'action' => 'follow_up',
            'followup_at' => now()->addHour(),
            'remarks' => 'Customer follow-up captured by first executive.',
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'))
            ->assertOk()
            ->assertSee('CALL-FOLLOW-UP-WINNER')
            ->assertDontSee('CALL-MISSED-FIRST-EXECUTIVE')
            ->assertDontSee('CALL-MISSED-SECOND-EXECUTIVE');

        $summary = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('summary');

        $this->assertSame(0, $summary['missed']);
        $this->assertSame(1, $summary['follow_up']);
    }

    public function test_action_taken_tab_shows_missed_and_answered_calls_with_saved_actions(): void
    {
        $user = $this->crmAdminUser();

        $missedWithAction = IvrCall::create([
            'call_reference' => 'CALL-MISSED-ACTION-TAKEN',
            'status' => 'missed',
            'assigned_to' => $user->id,
            'customer_number' => '+919810244061',
            'handled_at' => now(),
            'started_at' => now()->subMinutes(3),
        ]);
        IvrCallAction::create([
            'ivr_call_id' => $missedWithAction->id,
            'user_id' => $user->id,
            'action' => 'pay_later',
            'remarks' => 'Missed call outcome saved.',
        ]);

        $answeredWithAction = IvrCall::create([
            'call_reference' => 'CALL-ANSWERED-ACTION-TAKEN',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+919810244062',
            'handled_at' => now(),
            'started_at' => now()->subMinutes(2),
        ]);
        IvrCallAction::create([
            'ivr_call_id' => $answeredWithAction->id,
            'user_id' => $user->id,
            'action' => 'follow_up',
            'followup_at' => now()->addDay(),
            'remarks' => 'Answered call follow-up saved.',
        ]);

        IvrCall::create([
            'call_reference' => 'CALL-MISSED-NO-ACTION',
            'status' => 'missed',
            'assigned_to' => $user->id,
            'customer_number' => '+919810244063',
            'started_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', ['status' => 'action_taken']))
            ->assertOk()
            ->assertSee('Action Taken')
            ->assertSee('CALL-MISSED-ACTION-TAKEN')
            ->assertSee('CALL-ANSWERED-ACTION-TAKEN')
            ->assertDontSee('CALL-MISSED-NO-ACTION');

        $summary = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('summary');

        $this->assertSame(2, $summary['action_taken']);
    }

    public function test_action_taken_count_matches_deduplicated_listing_rows(): void
    {
        $user = $this->crmAdminUser();
        $olderCall = IvrCall::create([
            'call_reference' => 'CALL-ACTION-OLDER-SAME-CUSTOMER',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+91 98102 44066',
            'handled_at' => now(),
            'started_at' => now()->subMinutes(5),
        ]);
        $latestCall = IvrCall::create([
            'call_reference' => 'CALL-ACTION-LATEST-SAME-CUSTOMER',
            'status' => 'missed',
            'assigned_to' => $user->id,
            'customer_number' => '9810244066',
            'handled_at' => now(),
            'started_at' => now()->subMinute(),
        ]);

        foreach ([$olderCall, $latestCall] as $call) {
            IvrCallAction::create([
                'ivr_call_id' => $call->id,
                'user_id' => $user->id,
                'action' => 'pay_later',
                'remarks' => 'Action saved.',
            ]);
        }

        $this->actingAs($user);
        $queueFilter = app(IvrCallQueueFilterService::class);
        $staffScope = app(StaffDataScopeService::class);
        $filters = $queueFilter->filters(Request::create(route('ecommerce.calling-queue'), 'GET'));
        $query = $queueFilter->filteredCallsQuery(array_merge($filters, ['status' => 'action_taken']), $staffScope);

        $this->assertSame([$latestCall->id], $queueFilter->latestVisibleCallIds($query, 'action_taken'));
    }

    public function test_answered_tab_only_shows_answered_calls_without_saved_actions(): void
    {
        $user = $this->crmAdminUser();
        $freshAnswered = IvrCall::create([
            'call_reference' => 'CALL-ANSWERED-NO-ACTION',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+919810244064',
            'started_at' => now()->subMinutes(2),
        ]);
        $handledAnswered = IvrCall::create([
            'call_reference' => 'CALL-ANSWERED-WITH-ACTION',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+919810244065',
            'handled_at' => now(),
            'started_at' => now()->subMinute(),
        ]);
        IvrCallAction::create([
            'ivr_call_id' => $handledAnswered->id,
            'user_id' => $user->id,
            'action' => 'pay_later',
            'remarks' => 'Action saved.',
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', ['status' => 'answered']))
            ->assertOk()
            ->assertSee($freshAnswered->call_reference)
            ->assertDontSee($handledAnswered->call_reference);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', ['status' => 'handled']))
            ->assertOk()
            ->assertSee($handledAnswered->call_reference)
            ->assertDontSee($freshAnswered->call_reference);

        $summary = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('summary');

        $this->assertSame(1, $summary['answered']);
        $this->assertSame(1, $summary['handled']);
    }

    public function test_missed_tab_excludes_missed_calls_after_action_is_taken(): void
    {
        $user = $this->crmAdminUser();
        $freshMissed = IvrCall::create([
            'call_reference' => 'CALL-MISSED-NO-OUTCOME',
            'status' => 'missed',
            'assigned_to' => $user->id,
            'customer_number' => '+919810244066',
            'started_at' => now()->subMinutes(2),
        ]);
        $handledMissed = IvrCall::create([
            'call_reference' => 'CALL-MISSED-WITH-OUTCOME',
            'status' => 'missed',
            'assigned_to' => $user->id,
            'customer_number' => '+919810244067',
            'handled_at' => now(),
            'started_at' => now()->subMinute(),
        ]);
        IvrCallAction::create([
            'ivr_call_id' => $handledMissed->id,
            'user_id' => $user->id,
            'action' => 'pay_later',
            'remarks' => 'Missed call handled.',
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', ['status' => 'missed']))
            ->assertOk()
            ->assertSee($freshMissed->call_reference)
            ->assertDontSee($handledMissed->call_reference);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', ['status' => 'handled']))
            ->assertOk()
            ->assertSee($handledMissed->call_reference)
            ->assertDontSee($freshMissed->call_reference);

        $summary = $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('summary');

        $this->assertSame(1, $summary['missed']);
        $this->assertSame(1, $summary['handled']);
    }

    public function test_ivr_executive_can_search_customer_globally_across_assignments(): void
    {
        $this->seed(CrmPermissionSeeder::class);

        $executive = User::factory()->create(['name' => 'Searching Executive']);
        $otherExecutive = User::factory()->create(['name' => 'Other Executive']);
        $role = Role::where('name', 'order_staff')->firstOrFail();
        $executive->roles()->syncWithoutDetaching([$role->id]);

        $customer = Customer::create([
            'name' => 'Global Search Customer',
            'email' => 'global-search@example.com',
            'phone' => '+919999888877',
        ]);
        IvrCall::create([
            'customer_id' => $customer->id,
            'call_reference' => 'CALL-GLOBAL-CUSTOMER',
            'status' => 'answered',
            'assigned_to' => $otherExecutive->id,
            'customer_number' => '+919999888877',
            'started_at' => now(),
        ]);

        $this->actingAs($executive)
            ->get(route('ecommerce.calling-queue', ['search' => 'Global Search Customer']))
            ->assertOk()
            ->assertSee('CALL-GLOBAL-CUSTOMER')
            ->assertSee('Global Search Customer');

        $this->actingAs($executive)
            ->getJson(route('ivr.search-suggestions', ['q' => '9999888877']))
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'Global Search Customer',
                'phone' => '+919999888877',
            ]);
    }

    public function test_ivr_customer_picker_is_global_for_order_creation(): void
    {
        $this->seed(CrmPermissionSeeder::class);

        $executive = User::factory()->create(['name' => 'Customer Picker Executive']);
        $role = Role::where('name', 'order_staff')->firstOrFail();
        $role->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('name', ['orders.verify'])->pluck('id')->all()
        );
        $executive->roles()->syncWithoutDetaching([$role->id]);

        Customer::create([
            'name' => 'Unassigned Picker Customer',
            'email' => 'picker@example.com',
            'phone' => '+918888777766',
        ]);
        IvrCall::create([
            'call_reference' => 'CALL-PICKER-BASE',
            'status' => 'answered',
            'assigned_to' => $executive->id,
            'customer_number' => '+917777666655',
            'started_at' => now(),
        ]);

        $this->actingAs($executive)
            ->get(route('ecommerce.calling-queue'))
            ->assertOk()
            ->assertSee('Unassigned Picker Customer');

        $this->actingAs($executive)
            ->getJson(route('ivr.search-suggestions', ['type' => 'customers', 'q' => 'picker@example.com']))
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'Unassigned Picker Customer',
                'email' => 'picker@example.com',
            ]);
    }

    public function test_ivr_customer_total_spent_uses_paid_amounts_only(): void
    {
        $user = $this->crmAdminUser();
        $customer = Customer::create([
            'name' => 'Paid Amount Customer',
            'email' => 'paid-amount@example.com',
            'phone' => '+919123456780',
        ]);
        $paidOrder = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => 'ORDER-PAID-AMOUNT',
            'grand_total' => 899.00,
            'ordered_at' => now(),
        ]);
        Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => 'ORDER-UNPAID-AMOUNT',
            'grand_total' => 19598.00,
            'ordered_at' => now()->subDay(),
        ]);
        Payment::create([
            'order_id' => $paidOrder->id,
            'provider' => 'cashfree',
            'provider_payment_id' => 'paid-only-1',
            'status' => PaymentStatus::Paid,
            'amount' => 899.00,
            'currency' => 'INR',
            'paid_at' => now(),
        ]);
        Payment::create([
            'order_id' => $paidOrder->id,
            'provider' => 'cashfree',
            'provider_payment_id' => 'failed-ignored-1',
            'status' => PaymentStatus::Failed,
            'amount' => 1000.00,
            'currency' => 'INR',
        ]);
        IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $paidOrder->id,
            'call_reference' => 'CALL-PAID-SPENT-ONLY',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+919123456780',
            'started_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'))
            ->assertOk()
            ->assertSee('Rs. 899 spent')
            ->assertDontSee('Rs. 19,598 spent')
            ->assertDontSee('Rs. 20,497 spent');
    }

    public function test_follow_up_queue_shows_latest_follow_up_context(): void
    {
        $user = $this->crmAdminUser();
        $followupAt = now()->setTime(11, 30);
        $call = IvrCall::create([
            'call_reference' => 'CALL-FOLLOW-UP-CONTEXT',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+919876543219',
            'started_at' => now()->subDays(3),
        ]);

        IvrCallAction::create([
            'ivr_call_id' => $call->id,
            'user_id' => $user->id,
            'action' => 'follow_up',
            'followup_at' => $followupAt,
            'remarks' => 'Customer asked for a callback after checking payment approval.',
        ]);
        $futureCall = IvrCall::create([
            'call_reference' => 'CALL-FUTURE-FOLLOW-UP',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+919876543220',
            'started_at' => now()->subDays(2),
        ]);
        IvrCallAction::create([
            'ivr_call_id' => $futureCall->id,
            'user_id' => $user->id,
            'action' => 'follow_up',
            'followup_at' => now()->addDay(),
            'remarks' => 'Future follow-up should not be in today list.',
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', [
                'status' => 'follow_up',
                'date_from' => now()->toDateString(),
                'date_to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSeeInOrder(['Call Answered', '0', 'Missed Calls', '0', 'Follow Up', '1'])
            ->assertSee('Follow-up Brief')
            ->assertSee($followupAt->timezone(config('app.timezone'))->format('d M Y, h:i A'))
            ->assertSee('Customer asked for a callback after checking payment approval.')
            ->assertDontSee('Future follow-up should not be in today list.');
    }

    public function test_existing_ivr_follow_up_can_be_updated_or_cancelled(): void
    {
        $user = $this->crmAdminUser();
        $call = IvrCall::create([
            'call_reference' => 'CALL-FOLLOW-UP-EDIT',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'customer_number' => '+919876543221',
            'started_at' => now()->subDay(),
        ]);
        $followUp = IvrCallAction::create([
            'ivr_call_id' => $call->id,
            'user_id' => $user->id,
            'action' => 'follow_up',
            'followup_at' => now()->setTime(10, 0),
            'remarks' => 'Old follow-up note.',
        ]);
        $updatedAt = now()->addDay()->setTime(15, 45);

        $this->actingAs($user)
            ->post(route('ivr.calls.actions.store', $call), [
                'action' => 'follow_up',
                'followup_action_id' => $followUp->id,
                'lead_type' => 'inquiry',
                'followup_at' => $updatedAt->format('Y-m-d H:i:s'),
                'remarks' => 'Updated follow-up note.',
            ])
            ->assertRedirect();

        $followUp->refresh();
        $this->assertSame('follow_up', $followUp->action);
        $this->assertSame('Updated follow-up note.', $followUp->remarks);
        $this->assertDatabaseHas('ivr_call_actions', [
            'id' => $followUp->id,
            'followup_at' => $updatedAt->format('Y-m-d H:i:s'),
        ]);

        $this->actingAs($user)
            ->post(route('ivr.calls.actions.store', $call), [
                'action' => 'cancel_follow_up',
                'followup_action_id' => $followUp->id,
                'lead_type' => 'inquiry',
                'remarks' => 'Follow-up cancelled.',
            ])
            ->assertRedirect();

        $this->assertSame('follow_up_cancelled', $followUp->refresh()->action);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue', ['status' => 'follow_up']))
            ->assertOk()
            ->assertDontSee('CALL-FOLLOW-UP-EDIT');
    }

    /**
     * The workspace's "Call answered", "Missed Calls" and "Follow up" links all
     * resolve to this same route/controller/view, differing only by the `status`
     * query param, so the live-update AJAX contract must hold for each tab.
     */
    public function test_ivr_calls_ajax_poll_works_for_every_sidebar_status_tab(): void
    {
        $user = $this->crmAdminUser();
        IvrCall::create([
            'call_reference' => 'CALL-STATUS-TAB-1',
            'status' => 'answered',
            'assigned_to' => $user->id,
            'handled_at' => now(),
            'started_at' => now(),
        ]);

        foreach (['answered', 'missed', 'follow_up'] as $status) {
            $this->actingAs($user)
                ->get(route('ecommerce.calling-queue', ['status' => $status]), ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()
                ->assertJsonStructure(['summary', 'summary_html']);
        }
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
