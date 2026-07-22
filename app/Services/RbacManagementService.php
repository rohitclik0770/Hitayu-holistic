<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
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
        $users = User::query()
            ->with(['roles', 'reportingManager', 'permissionOverrides.permission'])
            ->orderBy('name')
            ->get();

        return [
            'roles' => Role::query()->withCount(['permissions', 'users'])->orderBy('label')->get(),
            'trashedRoles' => Role::onlyTrashed()->orderBy('label')->get(),
            'permissions' => Permission::query()->orderBy('module')->orderBy('action')->get(),
            'groupedPermissions' => $this->permissionService->groupedPermissions(),
            'dashboardPermissions' => Permission::query()
                ->whereIn('name', [
                    'dashboard.ivr',
                    'dashboard.support',
                    'dashboard.shopify',
                    'dashboard.shiprocket',
                    'dashboard.inventory',
                ])
                ->orderByRaw("CASE name WHEN 'dashboard.ivr' THEN 1 WHEN 'dashboard.support' THEN 2 WHEN 'dashboard.shopify' THEN 3 WHEN 'dashboard.shiprocket' THEN 4 WHEN 'dashboard.inventory' THEN 5 ELSE 99 END")
                ->get(),
            'users' => $users,
            'userHierarchy' => $this->userHierarchy($users),
            'trashedUsers' => User::onlyTrashed()->orderBy('name')->get(),
            'managerOptions' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
        ];
    }

    /**
     * @param  Collection<int, User>  $users
     * @return array<int, array{user: User, reports: array<int, mixed>}>
     */
    private function userHierarchy(Collection $users): array
    {
        $usersById = $users->keyBy('id');
        $superAdmin = $users
            ->filter(fn (User $user): bool => $this->userHasRole($user, 'superadmin'))
            ->sortBy('name')
            ->first();
        $effectiveManagerIds = $users->mapWithKeys(function (User $user) use ($superAdmin): array {
            $managerId = $user->reporting_manager_id;

            if (
                $managerId === null
                && $superAdmin instanceof User
                && $user->id !== $superAdmin->id
                && $this->userHasRole($user, 'admin')
                && ! $this->userHasRole($user, 'superadmin')
            ) {
                $managerId = $superAdmin->id;
            }

            return [$user->id => $managerId];
        });
        $reportsByManager = $users
            ->filter(fn (User $user): bool => $effectiveManagerIds->get($user->id) !== null && $usersById->has($effectiveManagerIds->get($user->id)))
            ->groupBy(fn (User $user): int => (int) $effectiveManagerIds->get($user->id));
        $visited = [];

        $buildNode = function (User $user) use (&$buildNode, &$visited, $reportsByManager): array {
            if (isset($visited[$user->id])) {
                return ['user' => $user, 'reports' => []];
            }

            $visited[$user->id] = true;

            return [
                'user' => $user,
                'reports' => ($reportsByManager->get($user->id) ?? collect())
                    ->sortBy('name')
                    ->map(fn (User $report): array => $buildNode($report))
                    ->values()
                    ->all(),
            ];
        };

        $roots = $users
            ->filter(fn (User $user): bool => $effectiveManagerIds->get($user->id) === null || ! $usersById->has($effectiveManagerIds->get($user->id)))
            ->sortBy('name')
            ->map(fn (User $user): array => $buildNode($user))
            ->values()
            ->all();

        $unvisited = $users
            ->reject(fn (User $user): bool => isset($visited[$user->id]))
            ->sortBy('name')
            ->map(fn (User $user): array => $buildNode($user))
            ->values()
            ->all();

        return array_merge($roots, $unvisited);
    }

    private function userHasRole(User $user, string $roleName): bool
    {
        return $user->roles->contains(fn (Role $role): bool => $role->name === $roleName);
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
