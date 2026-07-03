<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use App\Support\PermissionRegistrar;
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
            ->assertSee('Roles & Permissions');
    }

    public function test_permission_registrar_can_require_all_permissions(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $viewRoles = Permission::create([
            'name' => 'roles.view',
            'label' => 'View roles',
            'module' => 'Roles',
            'action' => 'view',
        ]);
        $assignPermissions = Permission::create([
            'name' => 'permissions.assign',
            'label' => 'Assign permissions',
            'module' => 'Permissions',
            'action' => 'assign',
        ]);

        $role->permissions()->attach([$viewRoles->id, $assignPermissions->id]);
        $user->roles()->attach($role);

        $this->assertTrue(PermissionRegistrar::userCanAll(['roles.view', 'permissions.assign'], $user));
        $this->assertFalse(PermissionRegistrar::userCanAll(['roles.view', 'users.permissions'], $user));
    }

    public function test_rbac_viewer_does_not_see_user_or_role_permission_controls(): void
    {
        $viewer = User::factory()->create();
        $managedUser = User::factory()->create(['name' => 'Managed User']);
        $role = Role::create(['name' => 'viewer_role', 'label' => 'Viewer Role']);
        $permission = Permission::create([
            'name' => 'roles.view',
            'label' => 'View roles',
            'module' => 'Roles',
            'action' => 'view',
        ]);

        $role->permissions()->attach($permission);
        $viewer->roles()->attach($role);

        $this->actingAs($viewer)
            ->get(route('erp.rbac.index'))
            ->assertOk()
            ->assertSee('Managed User')
            ->assertDontSee('Save Role Permissions')
            ->assertDontSee('Manage Access:')
            ->assertDontSee('data-bs-target="#userAccessModal'.$managedUser->id.'"', false);
    }

    public function test_navigation_permissions_control_top_buttons_and_sidebar_items(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'order_viewer', 'label' => 'Order Viewer']);
        $ordersView = Permission::create([
            'name' => 'orders.view',
            'label' => 'View orders',
            'module' => 'Orders',
            'action' => 'view',
        ]);
        $topOrders = Permission::create([
            'name' => 'navigation.top.orders',
            'label' => 'Top button: Shopify Orders',
            'module' => 'Navigation',
            'action' => 'top.orders',
        ]);
        $sidebarOrdersSection = Permission::create([
            'name' => 'navigation.sidebar.section.orders',
            'label' => 'Sidebar section: Shopify Orders',
            'module' => 'Navigation',
            'action' => 'sidebar.section.orders',
        ]);
        $sidebarOrdersGroup = Permission::create([
            'name' => 'navigation.sidebar.orders',
            'label' => 'Sidebar group: Orders',
            'module' => 'Navigation',
            'action' => 'sidebar.orders',
        ]);
        $confirmedOrders = Permission::create([
            'name' => 'navigation.sidebar.orders.confirmed',
            'label' => 'Sidebar item: Confirmed Orders',
            'module' => 'Navigation',
            'action' => 'sidebar.orders.confirmed',
        ]);
        $abandonedOrders = Permission::create([
            'name' => 'navigation.sidebar.orders.abandoned',
            'label' => 'Sidebar item: Abandoned Orders',
            'module' => 'Navigation',
            'action' => 'sidebar.orders.abandoned',
        ]);

        $role->permissions()->attach([
            $ordersView->id,
            $topOrders->id,
            $sidebarOrdersSection->id,
            $sidebarOrdersGroup->id,
            $confirmedOrders->id,
        ]);
        $user->roles()->attach($role);

        $this->actingAs($user)
            ->get(route('orders'))
            ->assertOk()
            ->assertSee('Shopify orders')
            ->assertSee('Confirmed Orders')
            ->assertDontSee('Abandoned & COD Orders');

        $user->permissionOverrides()->create([
            'permission_id' => $topOrders->id,
            'allowed' => false,
        ]);

        $this->actingAs($user)
            ->get(route('orders'))
            ->assertOk()
            ->assertDontSee('Shopify orders')
            ->assertSee('Confirmed Orders');
    }

    public function test_menu_permission_without_feature_permission_does_not_show_sidebar_item(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'menu_only', 'label' => 'Menu Only']);
        $confirmedOrders = Permission::create([
            'name' => 'navigation.sidebar.orders.confirmed',
            'label' => 'Sidebar item: Confirmed Orders',
            'module' => 'Navigation',
            'action' => 'sidebar.orders.confirmed',
        ]);

        $role->permissions()->attach($confirmedOrders);
        $user->roles()->attach($role);

        $this->actingAs($user)
            ->get(route('orders'))
            ->assertForbidden();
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

    public function test_user_permission_override_inherit_removes_existing_override(): void
    {
        $admin = User::factory()->create();
        $managedUser = User::factory()->create();
        $adminRole = Role::create(['name' => 'admin_role', 'label' => 'Admin Role']);
        $permission = Permission::create([
            'name' => 'users.permissions',
            'label' => 'Manage user permissions',
            'module' => 'Users',
            'action' => 'permissions',
        ]);
        $ordersPermission = Permission::create([
            'name' => 'orders.view',
            'label' => 'View orders',
            'module' => 'Orders',
            'action' => 'view',
        ]);

        $adminRole->permissions()->attach($permission);
        $admin->roles()->attach($adminRole);
        $managedUser->permissionOverrides()->create([
            'permission_id' => $ordersPermission->id,
            'allowed' => false,
        ]);

        $this->actingAs($admin)
            ->put(route('erp.rbac.users.access', $managedUser), [
                'roles' => [],
                'overrides' => [
                    $ordersPermission->id => 'inherit',
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('user_permissions', [
            'user_id' => $managedUser->id,
            'permission_id' => $ordersPermission->id,
        ]);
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
}
