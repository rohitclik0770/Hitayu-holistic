<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdmin(string ...$permissionNames): User
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'admin_role_'.uniqid(), 'label' => 'Admin Role']);

        foreach ($permissionNames as $index => $name) {
            $permission = Permission::create([
                'name' => $name,
                'label' => $name,
                'module' => 'Users',
                'action' => 'manage',
            ]);
            $role->permissions()->attach($permission);
        }

        $admin->roles()->attach($role);

        return $admin;
    }

    public function test_authorized_user_can_update_a_user_profile(): void
    {
        $admin = $this->actingAdmin('users.edit');
        $target = User::factory()->create(['name' => 'Old Name']);

        $this->actingAs($admin)
            ->put(route('erp.rbac.users.update', $target), [
                'name' => 'New Name',
                'email' => $target->email,
                'phone' => '9998887777',
            ])
            ->assertRedirect();

        $this->assertSame('New Name', $target->fresh()->name);
        $this->assertSame('9998887777', $target->fresh()->phone);
    }

    public function test_authorized_user_can_toggle_active_status(): void
    {
        $admin = $this->actingAdmin('users.deactivate');
        $target = User::factory()->create(['is_active' => true]);

        $this->actingAs($admin)
            ->put(route('erp.rbac.users.toggle-active', $target), ['is_active' => false])
            ->assertRedirect();

        $this->assertFalse((bool) $target->fresh()->is_active);
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_authorized_user_can_soft_delete_and_restore_a_user(): void
    {
        $admin = $this->actingAdmin('users.delete');
        $target = User::factory()->create();
        $order = Order::factory()->create(['assigned_to' => $target->id]);

        $this->actingAs($admin)
            ->delete(route('erp.rbac.users.destroy', $target))
            ->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'assigned_to' => $target->id]);

        $this->actingAs($admin)
            ->post(route('erp.rbac.users.restore', $target->id))
            ->assertRedirect();

        $this->assertNull($target->fresh()->deleted_at);
    }

    public function test_user_cannot_deactivate_or_delete_their_own_account(): void
    {
        $admin = $this->actingAdmin('users.deactivate', 'users.delete');

        $this->actingAs($admin)
            ->put(route('erp.rbac.users.toggle-active', $admin), ['is_active' => false])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->delete(route('erp.rbac.users.destroy', $admin))
            ->assertStatus(422);
    }
}
