<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\SyncUserAccessRequest;
use App\Http\Requests\ToggleUserActiveRequest;
use App\Http\Requests\UpdateUserProfileRequest;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;

class UserManagementController extends Controller
{
    public function storeUser(StoreUserRequest $request, UserManagementService $userManagementService): RedirectResponse
    {
        $userManagementService->createUser($request->validated(), $request->roleIds(), $request->reportingManagerId());

        return back()->with('success', 'User created successfully.');
    }

    public function updateProfile(UpdateUserProfileRequest $request, User $user, UserManagementService $userManagementService): RedirectResponse
    {
        $userManagementService->updateProfile($user, $request->profileData());

        return back()->with('success', 'User profile updated successfully.');
    }

    public function syncUserAccess(SyncUserAccessRequest $request, User $user, UserManagementService $userManagementService): RedirectResponse
    {
        $userManagementService->syncUserAccess($user, $request->roleIds(), $request->overrides(), $request->reportingManagerId());

        return back()->with('success', 'User access updated successfully.');
    }

    public function toggleActive(ToggleUserActiveRequest $request, User $user, UserManagementService $userManagementService): RedirectResponse
    {
        $userManagementService->toggleActive($user, $request->isActive());

        return back()->with('success', $request->isActive() ? 'User activated successfully.' : 'User deactivated successfully.');
    }

    public function destroyUser(User $user, UserManagementService $userManagementService): RedirectResponse
    {
        $userManagementService->deleteUser($user);

        return back()->with('success', 'User removed successfully.');
    }

    public function restoreUser(int $userId, UserManagementService $userManagementService): RedirectResponse
    {
        $userManagementService->restoreUser($userId);

        return back()->with('success', 'User restored successfully.');
    }
}
