<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreIntegrationSettingRequest;
use App\Http\Requests\UpdateIntegrationChoiceRequest;
use App\Http\Requests\UpdateIntegrationToggleRequest;
use App\Http\Requests\UpdateIntegrationValueRequest;
use App\Services\IntegrationSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function integrations(IntegrationSettingsService $integrationSettingsService): View
    {
        abort_unless(user_can(['settings.integrations.view', 'settings.integrations']), 403);

        return view('crm.settings.integrations', [
            'providers' => $integrationSettingsService->providers(),
        ]);
    }

    public function storeIntegrationSetting(
        StoreIntegrationSettingRequest $request,
        IntegrationSettingsService $integrationSettingsService
    ): RedirectResponse {
        abort_unless(user_can(['settings.integrations.manage', 'settings.integrations']), 403);

        $integrationSettingsService->createSetting($request->validated());

        return back()->with('success', 'Integration setting added successfully.');
    }

    public function updateIntegrationToggle(UpdateIntegrationToggleRequest $request, IntegrationSettingsService $integrationSettingsService): RedirectResponse
    {
        abort_unless(user_can(['settings.integrations.manage', 'settings.integrations']), 403);

        $data = $request->validated();

        $integrationSettingsService->updateToggle(
            $data['provider_key'],
            $data['setting_key'],
            (bool) ($data['enabled'] ?? false),
        );

        return back()->with('success', 'Integration toggle updated successfully.');
    }

    public function updateIntegrationChoice(UpdateIntegrationChoiceRequest $request, IntegrationSettingsService $integrationSettingsService): RedirectResponse
    {
        abort_unless(user_can(['settings.integrations.manage', 'settings.integrations']), 403);

        $data = $request->validated();

        $integrationSettingsService->updateChoice(
            $data['provider_key'],
            $data['setting_key'],
            $data['value'],
        );

        return back()->with('success', 'Integration choice updated successfully.');
    }

    public function updateIntegrationValue(UpdateIntegrationValueRequest $request, IntegrationSettingsService $integrationSettingsService): RedirectResponse
    {
        abort_unless(user_can(['settings.integrations.manage', 'settings.integrations']), 403);

        $data = $request->validated();

        $integrationSettingsService->updateValue(
            $data['provider_key'],
            $data['setting_key'],
            (string) $data['value'],
        );

        return back()->with('success', 'Integration value updated successfully.');
    }
}
