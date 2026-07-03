<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

class PermissionService
{
    public function userCan(User $user, string $permission): bool
    {
        $override = $user->permissionOverrides()
            ->whereHas('permission', fn ($query) => $query->where('name', $permission))
            ->first();

        if ($override) {
            return $override->allowed;
        }

        return $user->roles()
            ->where('is_active', true)
            ->whereHas('permissions', fn ($query) => $query->where('name', $permission)->where('is_active', true))
            ->exists();
    }

    /**
     * @param  list<string>  $permissions
     */
    public function userCanAll(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (! $this->userCan($user, $permission)) {
                return false;
            }
        }

        return $permissions !== [];
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function syncRolePermissions(Role $role, array $permissionIds): void
    {
        $role->permissions()->sync($permissionIds);
        app(ActivityLogService::class)->record('permission_updated', $role, 'Role permissions updated.', [
            'permission_ids' => $permissionIds,
        ]);
    }

    /**
     * @param  array<int, bool|null>  $overrides
     */
    public function syncUserOverrides(User $user, array $overrides): void
    {
        foreach ($overrides as $permissionId => $allowed) {
            if ($allowed === null) {
                $user->permissionOverrides()
                    ->where('permission_id', $permissionId)
                    ->delete();

                continue;
            }

            $user->permissionOverrides()->updateOrCreate(
                ['permission_id' => $permissionId],
                ['allowed' => $allowed]
            );
        }

        app(ActivityLogService::class)->record('permission_updated', $user, 'User permission overrides updated.', [
            'overrides' => $overrides,
        ], is_int(auth()->id()) ? auth()->id() : null);
    }

    /**
     * @return Collection<string, Collection<int, Permission>>
     */
    public function groupedPermissions(): Collection
    {
        return Permission::query()
            ->where('is_active', true)
            ->orderBy('module')
            ->orderBy('action')
            ->get()
            ->toBase()
            ->groupBy('module');
    }
}
