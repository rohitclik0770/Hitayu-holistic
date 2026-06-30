<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\IvrCall;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPageArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_master_renders_real_datatable(): void
    {
        $user = User::factory()->create();

        Customer::create([
            'shopify_customer_id' => '12345',
            'name' => 'Riya Sharma',
            'email' => 'riya@example.com',
            'phone' => '8888888888',
            'tags' => ['repeat'],
        ]);

        $this->actingAs($user)
            ->get(route('customers'))
            ->assertOk()
            ->assertSee('Riya Sharma')
            ->assertSee('table datatable', false)
            ->assertDontSee('Reserved CRM module');
    }

    public function test_customer_360_profile_shows_real_operational_history(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create([
            'shopify_customer_id' => 'CUST-360',
            'name' => 'Aarav Customer',
            'email' => 'aarav@example.com',
            'phone' => '+919999999999',
            'tags' => ['repeat'],
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => '#C360',
            'grand_total' => 2500,
        ]);
        Payment::create([
            'order_id' => $order->id,
            'provider' => 'payu',
            'status' => 'paid',
            'amount' => 500,
            'paid_at' => now(),
        ]);
        Shipment::create([
            'order_id' => $order->id,
            'awb_code' => 'AWB-C360',
            'courier_name' => 'Shiprocket Express',
            'current_status' => 'in_transit',
            'current_status_at' => now(),
        ]);
        IvrCall::create([
            'customer_id' => $customer->id,
            'call_reference' => 'CALL-C360',
            'customer_number' => '+919999999999',
            'status' => 'answered',
            'outcome' => 'complaint',
            'started_at' => now(),
        ]);
        Lead::create([
            'lead_number' => 'LEAD-C360',
            'customer_id' => $customer->id,
            'source' => 'ivr',
            'status' => 'follow_up',
            'payment_status' => 'pending',
            'customer_name' => 'Aarav Customer',
            'phone' => '+919999999999',
            'last_remark' => 'Customer asked for delivery update.',
        ]);

        $this->actingAs($user)
            ->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Customer 360')
            ->assertSee('Aarav Customer')
            ->assertSee('#C360')
            ->assertSee('CALL-C360')
            ->assertSee('LEAD-C360')
            ->assertSee('AWB-C360')
            ->assertSee('AI Insights')
            ->assertSee('Customer asked for delivery update.');
    }
}
