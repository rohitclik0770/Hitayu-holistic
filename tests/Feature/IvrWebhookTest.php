<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IvrWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_ivr_webhook_accepts_provider_query_parameters(): void
    {
        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'Time' => '2026-06-24 10:00:00',
            'VMN' => '01140000000',
            'END' => '2026-06-24 10:03:05',
            'DURATION' => '185',
            'EXENO' => '9810244068',
            'RFN' => 'CALL-REF-123',
            'STAT' => 'answered',
            'REC' => 'https://ivr.example.test/recordings/CALL-REF-123.mp3',
        ]))->assertOk()
            ->assertJson([
                'status' => 'received',
            ]);

        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-REF-123',
            'customer_number' => '+919810244068',
            'virtual_number' => '+911140000000',
            'executive_number' => '+919810244068',
            'status' => 'answered',
            'duration_seconds' => 185,
            'recording_file' => 'https://ivr.example.test/recordings/CALL-REF-123.mp3',
        ]);
        $this->assertDatabaseHas('leads', [
            'source' => 'ivr',
            'source_reference' => 'CALL-REF-123',
            'phone' => '+919810244068',
        ]);
    }

    public function test_inbound_ivr_call_is_assigned_to_vacant_ivr_staff(): void
    {
        $ivrRole = Role::create(['name' => 'ivr_staff', 'label' => 'IVR Staff']);
        $adminRole = Role::create(['name' => 'admin', 'label' => 'Administrator']);
        $busyStaff = User::factory()->create(['name' => 'Busy Staff']);
        $vacantStaff = User::factory()->create(['name' => 'Vacant Staff']);
        $adminStaff = User::factory()->create(['name' => 'Admin Staff']);
        $busyStaff->roles()->attach($ivrRole);
        $vacantStaff->roles()->attach($ivrRole);
        $adminStaff->roles()->attach([$ivrRole->id, $adminRole->id]);

        IvrAgentProfile::create([
            'user_id' => $busyStaff->id,
            'executive_number' => '+911111111111',
            'is_available' => true,
            'priority' => 1,
            'max_open_calls' => 1,
        ]);
        IvrCall::create([
            'assigned_to' => $busyStaff->id,
            'customer_number' => '+919999999990',
            'status' => 'received',
        ]);
        IvrAgentProfile::create([
            'user_id' => $vacantStaff->id,
            'executive_number' => '+912222222222',
            'is_available' => true,
            'priority' => 2,
            'max_open_calls' => 2,
        ]);
        IvrAgentProfile::create([
            'user_id' => $adminStaff->id,
            'executive_number' => '+913333333333',
            'is_available' => true,
            'priority' => 0,
            'max_open_calls' => 2,
        ]);

        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'RFN' => 'CALL-REF-456',
            'STAT' => 'answered',
        ]))->assertOk();

        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-REF-456',
            'assigned_to' => $vacantStaff->id,
        ]);
    }

    public function test_ivr_call_desk_shows_dynamic_staff_and_workflow(): void
    {
        $user = User::factory()->create();
        $ivrRole = Role::create(['name' => 'ivr_staff', 'label' => 'IVR Staff']);
        $adminRole = Role::create(['name' => 'admin', 'label' => 'Administrator']);
        $staff = User::factory()->create(['name' => 'Aditi IVR']);
        $adminStaff = User::factory()->create(['name' => 'Admin IVR']);
        $staff->roles()->attach($ivrRole);
        $adminStaff->roles()->attach([$ivrRole->id, $adminRole->id]);
        IvrAgentProfile::create([
            'user_id' => $staff->id,
            'executive_number' => '+919810000001',
            'is_available' => true,
            'priority' => 1,
            'max_open_calls' => 3,
        ]);
        IvrAgentProfile::create([
            'user_id' => $adminStaff->id,
            'executive_number' => '+919810000002',
            'is_available' => true,
            'priority' => 0,
            'max_open_calls' => 3,
        ]);
        $customer = Customer::create(['name' => 'Calling Customer', 'phone' => '+919999999999']);
        $order = Order::factory()->create(['customer_id' => $customer->id]);
        IvrCall::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'assigned_to' => $staff->id,
            'call_reference' => 'CALL-DESK-1',
            'customer_number' => '+919999999999',
            'status' => 'received',
            'raw_payload' => ['call_intent' => 'order_enquiry'],
        ]);

        $this->actingAs($user)
            ->get(route('ecommerce.calling-queue'))
            ->assertOk()
            ->assertSee('IVR Call Desk')
            ->assertSee('Existing Order Enquiry')
            ->assertSee('Complaint Or Query')
            ->assertSee('Place Order')
            ->assertSee('Aditi IVR')
            ->assertDontSee('Admin IVR')
            ->assertSee('name="call_intent"', false)
            ->assertSee('Order enquiry answered');
    }
}
