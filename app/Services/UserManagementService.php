<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserManagementService
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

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
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        $old_data = $user->toArray();

        $user->fill(array_diff_key($data, ['password' => null]));

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        app(ActivityLogService::class)->record('updated', $user, 'User profile updated.', [
            'old_data' => $old_data,
            'new_data' => $user->fresh()?->toArray(),
        ]);

        return $user;
    }

    public function toggleActive(User $user, bool $active): User
    {
        abort_if(auth()->id() === $user->id, 422, 'You cannot deactivate your own account.');
        abort_if($user->email === config('admin_users.superadmin.email'), 422, 'The super administrator account cannot be deactivated.');

        $user->forceFill(['is_active' => $active])->save();

        app(ActivityLogService::class)->record(
            $active ? 'activated' : 'deactivated',
            $user,
            $active ? 'User activated.' : 'User deactivated.',
            ['new_data' => $user->fresh()?->toArray()]
        );

        return $user;
    }

    public function deleteUser(User $user): void
    {
        abort_if(auth()->id() === $user->id, 422, 'You cannot delete your own account.');
        abort_if($user->email === config('admin_users.superadmin.email'), 422, 'The super administrator account cannot be deleted.');

        $old_data = $user->toArray();

        $user->forceFill(['deleted_by' => auth()->id()])->save();
        $user->delete();

        app(ActivityLogService::class)->record('deleted', $user, 'User removed.', ['old_data' => $old_data]);
    }

    public function restoreUser(int $userId): User
    {
        $user = User::withTrashed()->findOrFail($userId);
        $user->restore();

        app(ActivityLogService::class)->record('restored', $user, 'User restored.', ['new_data' => $user->fresh()?->toArray()]);

        return $user;
    }

    /**
     * @param  list<int>  $roleIds
     * @param  array<int, bool>  $overrides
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
