<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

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
            'trashedRoles' => Role::onlyTrashed()->orderBy('label')->get(),
            'permissions' => Permission::query()->orderBy('module')->orderBy('action')->get(),
            'groupedPermissions' => $this->permissionService->groupedPermissions(),
            'users' => User::query()->with(['roles', 'reportingManager', 'permissionOverrides.permission'])->orderBy('name')->get(),
            'trashedUsers' => User::onlyTrashed()->orderBy('name')->get(),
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
     * @param  list<int>  $permissionIds
     */
    public function syncRolePermissions(Role $role, array $permissionIds): void
    {
        $this->permissionService->syncRolePermissions($role, $permissionIds);
    }

    public function deleteRole(Role $role): void
    {
        abort_if($role->is_system, 422, 'System roles cannot be deleted.');
        abort_if($role->users()->exists(), 422, 'Reassign all users off this role before deleting it.');

        $old_data = $role->toArray();

        $role->forceFill(['deleted_by' => auth()->id()])->save();
        $role->delete();

        app(ActivityLogService::class)->record('deleted', $role, 'Role deleted.', ['old_data' => $old_data]);
    }

    public function restoreRole(int $roleId): Role
    {
        $role = Role::withTrashed()->findOrFail($roleId);
        $role->restore();

        app(ActivityLogService::class)->record('restored', $role, 'Role restored.', ['new_data' => $role->fresh()?->toArray()]);

        return $role;
    }

    public function cloneRole(Role $role, string $newLabel): Role
    {
        $clone = Role::create([
            'name' => Str::of($newLabel)->trim()->slug('_')->toString(),
            'label' => $newLabel,
            'description' => $role->description,
            'is_active' => true,
        ]);

        $clone->permissions()->sync($role->permissions->pluck('id'));

        app(ActivityLogService::class)->record('created', $clone, 'Role cloned from '.$role->label.'.', [
            'new_data' => $clone->fresh('permissions')?->toArray(),
        ]);

        return $clone;
    }
}
