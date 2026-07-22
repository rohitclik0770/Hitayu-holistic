<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SupportStaff;
use App\Models\User;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_generic_dashboard_route_is_removed(): void
    {
        $this->get('/dashboard')
            ->assertNotFound();
    }

    public function test_user_can_login_and_reach_dashboard(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $this->post(route('login.store'), [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertRedirect(route('ivr.dashboard'));
    }

    public function test_login_redirects_to_users_last_active_section_dashboard(): void
    {
        $permission = Permission::create([
            'name' => 'orders.view',
            'label' => 'View orders',
            'module' => 'Orders',
            'action' => 'view',
        ]);
        $role = Role::create([
            'name' => 'order_staff',
            'label' => 'Order Staff',
        ]);
        $role->permissions()->attach($permission);
        $user = User::factory()->create([
            'email' => 'orders@example.com',
            'password' => 'password',
            'active_section' => 'orders',
        ]);
        $user->roles()->attach($role);

        $this->post(route('login.store'), [
            'email' => 'orders@example.com',
            'password' => 'password',
        ])->assertRedirect(route('sales.confirmed-orders'));
    }

    public function test_support_only_user_logs_into_support_tickets_instead_of_ivr_dashboard(): void
    {
        $permission = Permission::create([
            'name' => 'support.view',
            'label' => 'View support tickets',
            'module' => 'Support',
            'action' => 'view',
        ]);
        $role = Role::create([
            'name' => 'support_staff',
            'label' => 'Support Staff',
        ]);
        $role->permissions()->attach($permission);
        $user = User::factory()->create([
            'email' => 'support@example.com',
            'password' => 'password',
            'active_section' => 'ecommerce',
        ]);
        $user->roles()->attach($role);

        $this->post(route('login.store'), [
            'email' => 'support@example.com',
            'password' => 'password',
        ])->assertRedirect(route('support.segment', 'all'));
    }

    public function test_dashboard_support_permission_can_be_selected_without_full_support_permission(): void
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
        $user = User::factory()->create([
            'email' => 'support-dashboard@example.com',
            'password' => 'password',
            'active_section' => 'support',
        ]);
        $user->roles()->attach($role);

        $this->post(route('login.store'), [
            'email' => 'support-dashboard@example.com',
            'password' => 'password',
        ])->assertRedirect(route('support.index'));

        $this->actingAs($user)
            ->get(route('support.index'))
            ->assertOk();
    }

    public function test_shopify_dashboard_permission_opens_shopify_dashboard(): void
    {
        $permission = Permission::create([
            'name' => 'dashboard.shopify',
            'label' => 'Open Shopify orders dashboard',
            'module' => 'Dashboard',
            'action' => 'shopify',
        ]);
        $role = Role::create([
            'name' => 'shopify_dashboard_viewer',
            'label' => 'Shopify Dashboard Viewer',
        ]);
        $role->permissions()->attach($permission);
        $user = User::factory()->create([
            'email' => 'shopify-dashboard@example.com',
            'password' => 'password',
            'active_section' => 'orders',
        ]);
        $user->roles()->attach($role);

        $this->post(route('login.store'), [
            'email' => 'shopify-dashboard@example.com',
            'password' => 'password',
        ])->assertRedirect(route('shopify.dashboard'));
    }

    public function test_user_without_dashboard_permission_lands_on_first_allowed_page(): void
    {
        $permission = Permission::create([
            'name' => 'employee.attendance',
            'label' => 'Punch attendance',
            'module' => 'Employee',
            'action' => 'attendance',
        ]);
        $role = Role::create([
            'name' => 'attendance_staff',
            'label' => 'Attendance Staff',
        ]);
        $role->permissions()->attach($permission);
        $user = User::factory()->create([
            'email' => 'attendance@example.com',
            'password' => 'password',
            'active_section' => 'support',
        ]);
        $user->roles()->attach($role);

        $this->post(route('login.store'), [
            'email' => 'attendance@example.com',
            'password' => 'password',
        ])->assertRedirect(route('attendance'));
    }

    public function test_dashboard_ivr_permission_can_open_ivr_dashboard(): void
    {
        $permission = Permission::create([
            'name' => 'dashboard.ivr',
            'label' => 'Open IVR calling dashboard',
            'module' => 'Dashboard',
            'action' => 'ivr',
        ]);
        $role = Role::create([
            'name' => 'ivr_dashboard_viewer',
            'label' => 'IVR Dashboard Viewer',
        ]);
        $role->permissions()->attach($permission);
        $user = User::factory()->create([
            'email' => 'ivr-dashboard@example.com',
            'password' => 'password',
            'active_section' => 'ecommerce',
        ]);
        $user->roles()->attach($role);

        $this->post(route('login.store'), [
            'email' => 'ivr-dashboard@example.com',
            'password' => 'password',
        ])->assertRedirect(route('ivr.dashboard'));

        $this->actingAs($user)
            ->get(route('ivr.dashboard'))
            ->assertOk();
    }

    public function test_permission_seeder_backfills_support_staff_role_for_existing_support_staff(): void
    {
        $user = User::factory()->create([
            'email' => 'existing-support@example.com',
            'password' => 'password',
            'active_section' => 'ecommerce',
        ]);
        SupportStaff::create([
            'user_id' => $user->id,
            'ivr_number' => '9876543210',
            'is_available' => true,
        ]);

        $this->seed(CrmPermissionSeeder::class);

        $this->post(route('login.store'), [
            'email' => 'existing-support@example.com',
            'password' => 'password',
        ])->assertRedirect(route('support.index'));
    }

    public function test_permission_seeder_does_not_give_ivr_dashboard_to_support_staff_from_legacy_dashboard_permission(): void
    {
        $dashboardPermission = Permission::create([
            'name' => 'dashboard.view',
            'label' => 'View CRM dashboard',
            'module' => 'Dashboard',
            'action' => 'view',
        ]);
        $supportPermission = Permission::create([
            'name' => 'support.view',
            'label' => 'View support tickets',
            'module' => 'Support',
            'action' => 'view',
        ]);
        $role = Role::create([
            'name' => 'support_staff',
            'label' => 'Support Staff',
        ]);
        $role->permissions()->attach([$dashboardPermission->id, $supportPermission->id]);
        $user = User::factory()->create([
            'email' => 'legacy-support@example.com',
            'password' => 'password',
            'active_section' => 'ecommerce',
        ]);
        $user->roles()->attach($role);

        $this->seed(CrmPermissionSeeder::class);

        $this->assertFalse($role->fresh()->permissions()->where('name', 'dashboard.ivr')->exists());

        $this->post(route('login.store'), [
            'email' => 'legacy-support@example.com',
            'password' => 'password',
        ])->assertRedirect(route('support.index'));
    }

    public function test_support_user_is_not_redirected_to_forbidden_intended_ivr_dashboard(): void
    {
        $permission = Permission::create([
            'name' => 'support.view',
            'label' => 'View support tickets',
            'module' => 'Support',
            'action' => 'view',
        ]);
        $role = Role::create([
            'name' => 'support_staff',
            'label' => 'Support Staff',
        ]);
        $role->permissions()->attach($permission);
        $user = User::factory()->create([
            'email' => 'intended-support@example.com',
            'password' => 'password',
        ]);
        $user->roles()->attach($role);

        $this->withSession(['url.intended' => route('ivr.dashboard')])
            ->post(route('login.store'), [
                'email' => 'intended-support@example.com',
                'password' => 'password',
            ])->assertRedirect(route('support.segment', 'all'));
    }
}
