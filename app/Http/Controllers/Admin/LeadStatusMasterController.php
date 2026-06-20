<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLeadStatusRequest;
use App\Models\StatusMaster;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LeadStatusMasterController extends Controller
{
    public function index(): View
    {
        return view('admin.masters.lead-statuses', [
            'statuses' => StatusMaster::query()
                ->where('module', 'lead')
                ->orderBy('sort_order')
                ->orderBy('label')
                ->get(),
            'colors' => ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'],
        ]);
    }

    public function store(StoreLeadStatusRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $payload = [
            'module' => 'lead',
            'code' => $data['code'],
            'label' => $data['label'],
            'color' => $data['color'] ?: 'primary',
            'sort_order' => $data['sort_order'] ?? 100,
            'is_active' => (bool) $data['is_active'],
        ];

        if (! empty($data['id'])) {
            StatusMaster::query()
                ->where('module', 'lead')
                ->findOrFail($data['id'])
                ->update($payload);
        } else {
            StatusMaster::create($payload + ['is_system' => false]);
        }

        return back()->with('success', 'Lead status saved successfully.');
    }
}
