<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportStaffRequest;
use App\Http\Requests\SupportStaffActionRequest;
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
        SupportStaff::create($request->validated() + [
            'is_available' => true,
            'priority' => $request->validated('priority') ?: 100,
            'max_open_tickets' => $request->validated('max_open_tickets') ?: 10,
        ]);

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
}
