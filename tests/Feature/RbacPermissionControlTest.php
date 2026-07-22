<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacPermissionControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_permission_allows_user_access(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'manager', 'label' => 'Manager']);
        $permission = Permission::create([
            'name' => 'roles.view',
            'label' => 'View roles',
            'module' => 'Roles',
            'action' => 'view',
        ]);

        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->assertTrue(app(PermissionService::class)->userCan($user, 'roles.view'));
    }

    public function test_user_permission_override_can_deny_role_permission(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'manager', 'label' => 'Manager']);
        $permission = Permission::create([
            'name' => 'roles.view',
            'label' => 'View roles',
            'module' => 'Roles',
            'action' => 'view',
        ]);

        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
        $user->permissionOverrides()->create(['permission_id' => $permission->id, 'allowed' => false]);

        $this->assertFalse(app(PermissionService::class)->userCan($user, 'roles.view'));
    }

    public function test_rbac_screen_is_protected_by_permission_middleware(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('erp.rbac.index'))
            ->assertForbidden();
    }

    public function test_authorized_user_can_open_rbac_screen(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $permission = Permission::create([
            'name' => 'roles.view',
            'label' => 'View roles',
            'module' => 'Roles',
            'action' => 'view',
        ]);

        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->actingAs($user)
            ->get(route('erp.rbac.index'))
            ->assertOk()
            ->assertSee('User Management');
    }

    public function test_rbac_screen_has_dedicated_dashboard_access_selection(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $viewRoles = Permission::create([
            'name' => 'roles.view',
            'label' => 'View roles',
            'module' => 'Roles',
            'action' => 'view',
        ]);
        Permission::create([
            'name' => 'dashboard.support',
            'label' => 'Open support dashboard',
            'module' => 'Dashboard',
            'action' => 'support',
        ]);
        Permission::create([
            'name' => 'dashboard.ivr',
            'label' => 'Open IVR calling dashboard',
            'module' => 'Dashboard',
            'action' => 'ivr',
        ]);

        $role->permissions()->attach($viewRoles);
        $user->roles()->attach($role);

        $this->actingAs($user)
            ->get(route('erp.rbac.index'))
            ->assertOk()
            ->assertSee('Dashboard Access')
            ->assertSee('Open support dashboard')
            ->assertSee('dashboard.support')
            ->assertSee('Open IVR calling dashboard')
            ->assertSee('dashboard.ivr');
    }

    public function test_rbac_screen_shows_user_hierarchy_from_reporting_managers(): void
    {
        $admin = User::factory()->create();
        $manager = User::factory()->create(['name' => 'North Sales Manager']);
        $executive = User::factory()->create([
            'name' => 'Field Sales Executive',
            'reporting_manager_id' => $manager->id,
        ]);
        $adminRole = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $viewUsers = Permission::create([
            'name' => 'users.view',
            'label' => 'View users',
            'module' => 'Users',
            'action' => 'view',
        ]);
        $salesRole = Role::create(['name' => 'sales_executive', 'label' => 'Sales Executive']);

        $adminRole->permissions()->attach($viewUsers);
        $admin->roles()->attach($adminRole);
        $executive->roles()->attach($salesRole);

        $this->actingAs($admin)
            ->get(route('erp.rbac.index'))
            ->assertOk()
            ->assertSee('User Hierarchy')
            ->assertSee('North Sales Manager')
            ->assertSee('Field Sales Executive')
            ->assertSee('Sales Executive')
            ->assertSee('1 direct');
    }

    public function test_unassigned_admin_is_displayed_under_superadmin_in_hierarchy(): void
    {
        $viewer = User::factory()->create();
        $superAdmin = User::factory()->create(['name' => 'Super Admin']);
        $adminUser = User::factory()->create(['name' => 'Admin']);
        $viewerRole = Role::create(['name' => 'viewer_role', 'label' => 'Viewer Role']);
        $viewUsers = Permission::create([
            'name' => 'users.view',
            'label' => 'View users',
            'module' => 'Users',
            'action' => 'view',
        ]);
        $superAdminRole = Role::create(['name' => 'superadmin', 'label' => 'Super Administrator']);
        $adminRole = Role::create(['name' => 'admin', 'label' => 'Administrator']);

        $viewerRole->permissions()->attach($viewUsers);
        $viewer->roles()->attach($viewerRole);
        $superAdmin->roles()->attach($superAdminRole);
        $adminUser->roles()->attach($adminRole);

        $this->actingAs($viewer)
            ->get(route('erp.rbac.index'))
            ->assertOk()
            ->assertSee('Super Admin')
            ->assertSee('Admin')
            ->assertSee('1 direct');
    }

    public function test_authorized_user_can_create_user_with_roles(): void
    {
        $admin = User::factory()->create();
        $manager = User::factory()->create(['name' => 'Sales Manager']);
        $adminRole = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $createUsers = Permission::create([
            'name' => 'users.create',
            'label' => 'Create users',
            'module' => 'Users',
            'action' => 'create',
        ]);
        $salesRole = Role::create(['name' => 'sales_executive', 'label' => 'Sales Executive']);

        $adminRole->permissions()->attach($createUsers);
        $admin->roles()->attach($adminRole);

        $this->actingAs($admin)
            ->post(route('erp.rbac.users.store'), [
                'name' => 'New Sales User',
                'email' => 'new-sales@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'reporting_manager_id' => $manager->id,
                'roles' => [$salesRole->id],
            ])
            ->assertRedirect();

        $user = User::where('email', 'new-sales@example.com')->firstOrFail();

        $this->assertTrue($user->roles()->whereKey($salesRole->id)->exists());
        $this->assertTrue($user->reportingManager()->whereKey($manager->id)->exists());
    }

    public function test_authorized_user_can_update_reporting_manager_from_access_modal(): void
    {
        $admin = User::factory()->create();
        $manager = User::factory()->create();
        $managedUser = User::factory()->create();
        $adminRole = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $permission = Permission::create([
            'name' => 'users.permissions',
            'label' => 'Manage user permissions',
            'module' => 'Users',
            'action' => 'permissions',
        ]);

        $adminRole->permissions()->attach($permission);
        $admin->roles()->attach($adminRole);

        $this->actingAs($admin)
            ->put(route('erp.rbac.users.access', $managedUser), [
                'reporting_manager_id' => $manager->id,
                'roles' => [],
                'overrides' => [],
            ])
            ->assertRedirect();

        $this->assertTrue($managedUser->fresh()->reportingManager()->whereKey($manager->id)->exists());
    }

    public function test_authorized_user_can_create_role_with_human_readable_name(): void
    {
        $admin = User::factory()->create();
        $adminRole = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $permission = Permission::create([
            'name' => 'roles.create',
            'label' => 'Create roles',
            'module' => 'Roles',
            'action' => 'create',
        ]);

        $adminRole->permissions()->attach($permission);
        $admin->roles()->attach($adminRole);

        $this->actingAs($admin)
            ->post(route('erp.rbac.roles.store'), [
                'name' => 'Sales Manager',
                'label' => 'Sales Manager',
                'description' => 'Handles sales team hierarchy.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Role created successfully.');

        $this->assertDatabaseHas('roles', [
            'name' => 'sales_manager',
            'label' => 'Sales Manager',
        ]);
    }

    public function test_newly_gated_routes_reject_users_without_the_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('erp.reports'))->assertForbidden();
        $this->actingAs($user)->get(route('notifications.index'))->assertForbidden();
    }

    public function test_newly_gated_routes_allow_users_with_the_permission(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'reports_role', 'label' => 'Reports Role']);
        $permission = Permission::create([
            'name' => 'reports.view',
            'label' => 'View reports',
            'module' => 'Reports',
            'action' => 'view',
        ]);

        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->actingAs($user)->get(route('erp.reports'))->assertOk();
    }
}
