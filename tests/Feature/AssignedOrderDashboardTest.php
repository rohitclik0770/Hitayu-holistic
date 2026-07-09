<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderFollowup;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignedOrderDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function grantOrdersView(User $user): void
    {
        $role = Role::create(['name' => 'orders_viewer_'.uniqid(), 'label' => 'Orders Viewer']);
        $permission = Permission::firstOrCreate(
            ['name' => 'orders.view'],
            ['label' => 'View orders', 'module' => 'Orders', 'action' => 'view']
        );
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
    }

    public function test_assigned_orders_dashboard_replaces_staff_list_with_workflow_grid(): void
    {
        $user = User::factory()->create();
        $this->grantOrdersView($user);
        $staff = User::factory()->create(['name' => 'Order Staff One']);
        $role = Role::create(['name' => 'sales_executive', 'label' => 'Sales Executive']);
        $staff->roles()->attach($role);

        $customer = Customer::create([
            'name' => 'Nisha Customer',
            'phone' => '9999999999',
        ]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'assigned_to' => $staff->id,
            'assigned_at' => now(),
            'order_number' => '#ASSIGNED-1',
            'payment_status' => PaymentStatus::Pending,
        ]);

        OrderFollowup::create([
            'order_id' => $order->id,
            'user_id' => $staff->id,
            'outcome' => 'first_followup',
            'followup_at' => now(),
            'remarks' => 'Customer asked for callback.',
        ]);

        $this->actingAs($user)
            ->get(route('erp.orders.segment', 'assigned-orders'))
            ->assertOk()
            ->assertSee('Assigned Orders Dashboard')
            ->assertSee('Bulk Actions')
            ->assertSee('table datatable', false)
            ->assertSee('assignedOrdersRows', false)
            ->assertDontSee('<li><a href="'.route('sales.team.show', $staff).'">Order Staff One</a></li>', false);
    }

    public function test_assigned_orders_dashboard_loads_rows_with_ajax_pagination(): void
    {
        $user = User::factory()->create();
        $this->grantOrdersView($user);
        $staff = User::factory()->create(['name' => 'Order Staff Two']);
        $customer = Customer::create([
            'name' => 'Asha Buyer',
            'phone' => '8888888888',
        ]);

        Order::factory()->create([
            'customer_id' => $customer->id,
            'assigned_to' => $staff->id,
            'assigned_at' => now(),
            'order_number' => '#ASSIGNED-2',
            'payment_status' => PaymentStatus::Paid,
            'grand_total' => 1599,
        ]);

        $this->actingAs($user)
            ->getJson(route('erp.orders.segment', 'assigned-orders').'?search=Asha&per_page=10', [
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('rows.0.order_number', '#ASSIGNED-2')
            ->assertJsonPath('rows.0.customer_name', 'Asha Buyer');
    }
}
