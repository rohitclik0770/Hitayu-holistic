<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreIntegrationSettingRequest;
use App\Services\IntegrationSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function integrations(IntegrationSettingsService $integrationSettingsService): View
    {
        abort_unless(user_can('settings.integrations'), 403);

        return view('crm.settings.integrations', [
            'providers' => $integrationSettingsService->providers(),
        ]);
    }

    public function storeIntegrationSetting(
        StoreIntegrationSettingRequest $request,
        IntegrationSettingsService $integrationSettingsService
    ): RedirectResponse {
        abort_unless(user_can('settings.integrations'), 403);

        $integrationSettingsService->createSetting($request->validated());

        return back()->with('success', 'Integration setting added successfully.');
    }
}
