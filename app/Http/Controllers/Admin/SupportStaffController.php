<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportStaffRequest;
use App\Http\Requests\SupportStaffActionRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SupportStaff;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SupportStaffController extends Controller
{
    public function index(): View
    {
        return view('admin.support.staff', [
            'staff' => SupportStaff::query()->with('user')->orderBy('priority')->get(),
            'availableUsers' => User::query()
                ->whereDoesntHave('supportStaffProfile')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }

    public function store(StoreSupportStaffRequest $request): RedirectResponse
    {
        $supportStaff = SupportStaff::create($request->validated() + [
            'is_available' => true,
            'priority' => $request->validated('priority') ?: 100,
            'max_open_tickets' => $request->validated('max_open_tickets') ?: 10,
        ]);

        $this->grantSupportStaffAccess($supportStaff->user);

        return redirect()->route('support.staff.index')->with('success', 'Support staff added successfully.');
    }

    public function action(SupportStaffActionRequest $request, SupportStaff $supportStaff): RedirectResponse
    {
        $data = $request->validated();

        match ($data['action']) {
            'toggle_availability' => $supportStaff->update(['is_available' => ! $supportStaff->is_available]),
            'update' => $supportStaff->update(collect($data)->only(['ivr_number', 'department', 'max_open_tickets', 'priority', 'remarks'])->filter(fn ($value) => $value !== null)->all()),
            'remove' => $supportStaff->delete(),
            default => null,
        };

        return redirect()->route('support.staff.index')->with('success', 'Support staff updated successfully.');
    }

    private function grantSupportStaffAccess(?User $user): void
    {
        if (! $user instanceof User) {
            return;
        }

        $role = Role::firstOrCreate(['name' => 'support_staff'], ['label' => 'Support Staff']);

        Permission::query()
            ->whereIn('name', ['dashboard.support', 'support.view', 'support.create', 'support.edit', 'support.resolve'])
            ->pluck('id')
            ->whenNotEmpty(fn ($permissionIds) => $role->permissions()->syncWithoutDetaching($permissionIds->all()));

        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
