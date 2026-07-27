<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateCompanySettingsRequest;
use App\Services\CompanySettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompanySettingsController extends Controller
{
    public function edit(CompanySettingsService $companySettingsService): View
    {
        abort_unless(user_can('masters.company_settings'), 403);

        $settings = $companySettingsService->data();

        return view('admin.masters.company-settings', [
            'settings' => $settings,
            'logoUrl' => $companySettingsService->logoUrl($settings),
            'addressLine' => $companySettingsService->addressLine($settings),
        ]);
    }

    public function update(UpdateCompanySettingsRequest $request, CompanySettingsService $companySettingsService): RedirectResponse
    {
        $companySettingsService->update(
            $request->validated(),
            $request->file('logo'),
            (bool) $request->boolean('remove_logo')
        );

        return back()->with('success', 'Company settings updated successfully.');
    }
}
