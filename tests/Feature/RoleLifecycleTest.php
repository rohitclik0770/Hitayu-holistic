<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdmin(string ...$permissionNames): User
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'admin_role_'.uniqid(), 'label' => 'Admin Role']);

        foreach ($permissionNames as $name) {
            $permission = Permission::create([
                'name' => $name,
                'label' => $name,
                'module' => 'Roles',
                'action' => 'manage',
            ]);
            $role->permissions()->attach($permission);
        }

        $admin->roles()->attach($role);

        return $admin;
    }

    public function test_cloning_a_role_copies_its_permission_set(): void
    {
        $admin = $this->actingAdmin('roles.clone');
        $source = Role::create(['name' => 'source_role', 'label' => 'Source Role']);
        $permission = Permission::create(['name' => 'orders.view', 'label' => 'View orders', 'module' => 'Orders', 'action' => 'view']);
        $source->permissions()->attach($permission);

        $this->actingAs($admin)
            ->post(route('erp.rbac.roles.clone', $source), ['label' => 'Cloned Role'])
            ->assertRedirect();

        $clone = Role::where('name', 'cloned_role')->firstOrFail();
        $this->assertTrue($clone->permissions()->whereKey($permission->id)->exists());
    }

    public function test_deleting_a_role_is_blocked_when_users_are_attached(): void
    {
        $admin = $this->actingAdmin('roles.delete');
        $role = Role::create(['name' => 'busy_role', 'label' => 'Busy Role']);
        $member = User::factory()->create();
        $member->roles()->attach($role);

        $this->actingAs($admin)
            ->delete(route('erp.rbac.roles.destroy', $role))
            ->assertStatus(422);

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'deleted_at' => null]);
    }

    public function test_deleting_a_system_role_is_blocked(): void
    {
        $admin = $this->actingAdmin('roles.delete');
        $role = Role::create(['name' => 'system_role', 'label' => 'System Role', 'is_system' => true]);

        $this->actingAs($admin)
            ->delete(route('erp.rbac.roles.destroy', $role))
            ->assertStatus(422);
    }

    public function test_role_can_be_deleted_and_restored(): void
    {
        $admin = $this->actingAdmin('roles.delete');
        $role = Role::create(['name' => 'disposable_role', 'label' => 'Disposable Role']);

        $this->actingAs($admin)
            ->delete(route('erp.rbac.roles.destroy', $role))
            ->assertRedirect();

        $this->assertSoftDeleted('roles', ['id' => $role->id]);

        $this->actingAs($admin)
            ->post(route('erp.rbac.roles.restore', $role->id))
            ->assertRedirect();

        $this->assertNull($role->fresh()->deleted_at);
    }
}
