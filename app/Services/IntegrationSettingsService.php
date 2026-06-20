<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class IntegrationSettingsService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function providers(): Collection
    {
        $providers = collect(config('integrations.providers', []))
            ->map(fn (array $provider, string $key): array => $this->provider($key, $provider))
            ->values();

        return $this->mergeCustomSettings($providers);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSetting(array $data): IntegrationSetting
    {
        return IntegrationSetting::create([
            'provider_key' => Str::slug($data['provider_key'], '_'),
            'provider_name' => $data['provider_name'],
            'provider_description' => $data['provider_description'] ?? null,
            'provider_icon' => $data['provider_icon'] ?: 'ti ti-plug-connected',
            'setting_key' => Str::slug($data['setting_key'], '_'),
            'label' => $data['label'],
            'env_key' => $data['env_key'] ?? null,
            'value' => $data['value'] ?? null,
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_secret' => (bool) ($data['is_secret'] ?? false),
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $provider
     * @return array<string, mixed>
     */
    private function provider(string $key, array $provider): array
    {
        $keys = collect($provider['keys'] ?? [])
            ->map(fn (array $setting, string $settingKey): array => $this->setting($settingKey, $setting))
            ->values();

        $required = $keys->where('required', true);
        $configuredRequired = $required->where('configured', true)->count();
        $requiredCount = $required->count();

        return [
            'key' => $key,
            'name' => $provider['name'] ?? str($key)->headline()->toString(),
            'description' => $provider['description'] ?? null,
            'icon' => $provider['icon'] ?? 'ti ti-plug-connected',
            'keys' => $keys,
            'configured_count' => $keys->where('configured', true)->count(),
            'total_count' => $keys->count(),
            'required_count' => $requiredCount,
            'missing_required_count' => max(0, $requiredCount - $configuredRequired),
            'status' => $requiredCount === $configuredRequired ? 'ready' : 'missing',
        ];
    }

    /**
     * @param  array<string, mixed>  $setting
     * @return array<string, mixed>
     */
    private function setting(string $key, array $setting): array
    {
        $value = $setting['value'] ?? null;

        return [
            'key' => $key,
            'label' => $setting['label'] ?? str($key)->headline()->toString(),
            'env' => $setting['env'] ?? strtoupper($key),
            'required' => (bool) ($setting['required'] ?? true),
            'secret' => (bool) ($setting['secret'] ?? false),
            'configured' => filled($value),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $providers
     * @return Collection<int, array<string, mixed>>
     */
    private function mergeCustomSettings(Collection $providers): Collection
    {
        IntegrationSetting::query()
            ->where('is_active', true)
            ->orderBy('provider_name')
            ->orderBy('label')
            ->get()
            ->groupBy('provider_key')
            ->each(function (Collection $settings, string $providerKey) use (&$providers): void {
                $providerIndex = $providers->search(fn (array $provider): bool => $provider['key'] === $providerKey);
                $firstSetting = $settings->first();

                if ($providerIndex === false) {
                    $providers->push($this->provider($providerKey, [
                        'name' => $firstSetting->provider_name,
                        'description' => $firstSetting->provider_description,
                        'icon' => $firstSetting->provider_icon,
                        'keys' => [],
                    ]));

                    $providerIndex = $providers->count() - 1;
                }

                $provider = $providers->get($providerIndex);
                $keys = collect($provider['keys']);

                foreach ($settings as $setting) {
                    $keys->push($this->setting($setting->setting_key, [
                        'label' => $setting->label,
                        'env' => $setting->env_key ?: strtoupper($providerKey.'_'.$setting->setting_key),
                        'value' => $setting->value,
                        'required' => $setting->is_required,
                        'secret' => $setting->is_secret,
                    ]));
                }

                $provider['keys'] = $keys->values();
                $provider['configured_count'] = $provider['keys']->where('configured', true)->count();
                $provider['total_count'] = $provider['keys']->count();
                $required = $provider['keys']->where('required', true);
                $provider['required_count'] = $required->count();
                $provider['missing_required_count'] = max(0, $required->count() - $required->where('configured', true)->count());
                $provider['status'] = $provider['missing_required_count'] === 0 ? 'ready' : 'missing';

                $providers[$providerIndex] = $provider;
            });

        return $providers->values();
    }
}
