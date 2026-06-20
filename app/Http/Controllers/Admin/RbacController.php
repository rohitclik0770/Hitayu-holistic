<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePermissionRequest;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\SyncRolePermissionsRequest;
use App\Http\Requests\SyncUserAccessRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\RbacManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RbacController extends Controller
{
    public function index(RbacManagementService $rbacManagementService): View
    {
        return view('admin.rbac.index', $rbacManagementService->indexData());
    }

    public function storeRole(StoreRoleRequest $request, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->createRole($request->validated());

        return back()->with('success', 'Role created successfully.');
    }

    public function updateRole(UpdateRoleRequest $request, Role $role, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->updateRole($role, $request->validated());

        return back()->with('success', 'Role updated successfully.');
    }

    public function storePermission(StorePermissionRequest $request, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->createPermission($request->validated());

        return back()->with('success', 'Permission created successfully.');
    }

    public function storeUser(StoreUserRequest $request, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->createUser($request->validated(), $request->roleIds(), $request->reportingManagerId());

        return back()->with('success', 'User created successfully.');
    }

    public function syncRolePermissions(SyncRolePermissionsRequest $request, Role $role, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->syncRolePermissions($role, $request->permissionIds());

        return back()->with('success', 'Role permissions updated successfully.');
    }

    public function syncUserAccess(SyncUserAccessRequest $request, User $user, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->syncUserAccess($user, $request->roleIds(), $request->overrides(), $request->reportingManagerId());

        return back()->with('success', 'User access updated successfully.');
    }
}
