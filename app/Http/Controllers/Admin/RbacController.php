<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CloneRoleRequest;
use App\Http\Requests\StorePermissionRequest;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\SyncRolePermissionsRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\Role;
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

    public function destroyRole(Role $role, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->deleteRole($role);

        return back()->with('success', 'Role removed successfully.');
    }

    public function restoreRole(int $roleId, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->restoreRole($roleId);

        return back()->with('success', 'Role restored successfully.');
    }

    public function cloneRole(CloneRoleRequest $request, Role $role, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->cloneRole($role, $request->label());

        return back()->with('success', 'Role cloned successfully.');
    }

    public function storePermission(StorePermissionRequest $request, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->createPermission($request->validated());

        return back()->with('success', 'Permission created successfully.');
    }

    public function syncRolePermissions(SyncRolePermissionsRequest $request, Role $role, RbacManagementService $rbacManagementService): RedirectResponse
    {
        $rbacManagementService->syncRolePermissions($role, $request->permissionIds());

        return back()->with('success', 'Role permissions updated successfully.');
    }
}
