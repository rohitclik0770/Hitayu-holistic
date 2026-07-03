<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

class RbacManagementService
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function indexData(): array
    {
        return [
            'roles' => Role::query()->withCount(['permissions', 'users'])->orderBy('label')->get(),
            'permissions' => Permission::query()->orderBy('module')->orderBy('action')->get(),
            'groupedPermissions' => $this->permissionService->groupedPermissions(),
            'users' => User::query()->with(['roles', 'reportingManager', 'permissionOverrides.permission'])->orderBy('name')->get(),
            'managerOptions' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
        ];
    }

    public function createRole(array $data): Role
    {
        $role = Role::create([
            'name' => $data['name'],
            'label' => $data['label'],
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ]);

        app(ActivityLogService::class)->record('created', $role, 'Role created.', ['new_data' => $role->toArray()]);

        return $role;
    }

    public function updateRole(Role $role, array $data): Role
    {
        $old_data = $role->toArray();

        $role->update([
            'name' => $data['name'],
            'label' => $data['label'],
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        app(ActivityLogService::class)->record('updated', $role, 'Role updated.', [
            'old_data' => $old_data,
            'new_data' => $role->fresh()?->toArray(),
        ]);

        return $role;
    }

    public function createPermission(array $data): Permission
    {
        $permission = Permission::create([
            'name' => $data['name'],
            'label' => $data['label'],
            'module' => $data['module'],
            'action' => $data['action'],
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ]);

        app(ActivityLogService::class)->record('created', $permission, 'Permission created.', ['new_data' => $permission->toArray()]);

        return $permission;
    }

    /**
     * @param  array{name: string, email: string, password: string}  $data
     * @param  list<int>  $roleIds
     */
    public function createUser(array $data, array $roleIds, ?int $reportingManagerId = null): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'reporting_manager_id' => $reportingManagerId,
        ]);

        $user->roles()->sync($roleIds);

        app(ActivityLogService::class)->record('created', $user, 'User created.', [
            'new_data' => $user->fresh(['roles', 'reportingManager'])?->toArray(),
        ]);

        return $user;
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function syncRolePermissions(Role $role, array $permissionIds): void
    {
        $this->permissionService->syncRolePermissions($role, $permissionIds);
    }

    /**
     * @param  list<int>  $roleIds
     * @param  array<int, bool|null>  $overrides
     */
    public function syncUserAccess(User $user, array $roleIds, array $overrides, ?int $reportingManagerId = null): void
    {
        $user->forceFill([
            'reporting_manager_id' => $reportingManagerId === $user->id ? null : $reportingManagerId,
        ])->save();

        $user->roles()->sync($roleIds);
        $this->permissionService->syncUserOverrides($user, $overrides);
    }
}
