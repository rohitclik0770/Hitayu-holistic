<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportStaffRequest;
use App\Models\SupportStaff;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    public function action(Request $request, SupportStaff $supportStaff): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['toggle_availability', 'update', 'remove'])],
            'ivr_number' => ['nullable', 'string', 'max:30'],
            'department' => ['nullable', 'string', 'max:255'],
            'max_open_tickets' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        match ($data['action']) {
            'toggle_availability' => $supportStaff->update(['is_available' => ! $supportStaff->is_available]),
            'update' => $supportStaff->update(collect($data)->only(['ivr_number', 'department', 'max_open_tickets', 'priority', 'remarks'])->filter(fn ($value) => $value !== null)->all()),
            'remove' => $supportStaff->delete(),
            default => null,
        };

        return redirect()->route('support.staff.index')->with('success', 'Support staff updated successfully.');
    }
}
