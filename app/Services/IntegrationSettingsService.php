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

    public function updateToggle(string $providerKey, string $settingKey, bool $enabled): IntegrationSetting
    {
        $providerKey = Str::slug($providerKey, '_');
        $settingKey = Str::slug($settingKey, '_');
        $toggle = $this->toggleDefinition($providerKey, $settingKey);
        $provider = config("integrations.providers.{$providerKey}", []);

        abort_if($toggle === null, 404);

        return IntegrationSetting::updateOrCreate(
            ['provider_key' => $providerKey, 'setting_key' => $settingKey],
            [
                'provider_name' => $provider['name'] ?? str($providerKey)->headline()->toString(),
                'provider_description' => $provider['description'] ?? null,
                'provider_icon' => $provider['icon'] ?? 'ti ti-plug-connected',
                'label' => $toggle['label'] ?? str($settingKey)->headline()->toString(),
                'env_key' => null,
                'value' => $enabled ? '1' : '0',
                'is_required' => false,
                'is_secret' => false,
                'is_active' => true,
            ],
        );
    }

    public function updateChoice(string $providerKey, string $settingKey, string $value): IntegrationSetting
    {
        $providerKey = Str::slug($providerKey, '_');
        $settingKey = Str::slug($settingKey, '_');
        $choice = $this->choiceDefinition($providerKey, $settingKey);
        $provider = config("integrations.providers.{$providerKey}", []);
        $options = collect($choice['options'] ?? [])->keys()->map(fn ($key): string => (string) $key);

        abort_if($choice === null || ! $options->contains($value), 404);

        return IntegrationSetting::updateOrCreate(
            ['provider_key' => $providerKey, 'setting_key' => $settingKey],
            [
                'provider_name' => $provider['name'] ?? str($providerKey)->headline()->toString(),
                'provider_description' => $provider['description'] ?? null,
                'provider_icon' => $provider['icon'] ?? 'ti ti-plug-connected',
                'label' => $choice['label'] ?? str($settingKey)->headline()->toString(),
                'env_key' => null,
                'value' => $value,
                'is_required' => false,
                'is_secret' => false,
                'is_active' => true,
            ],
        );
    }

    public function updateValue(string $providerKey, string $settingKey, string $value): IntegrationSetting
    {
        $providerKey = Str::slug($providerKey, '_');
        $settingKey = Str::slug($settingKey, '_');
        $valueDefinition = $this->valueDefinition($providerKey, $settingKey);
        $provider = config("integrations.providers.{$providerKey}", []);

        abort_if($valueDefinition === null, 404);

        return IntegrationSetting::updateOrCreate(
            ['provider_key' => $providerKey, 'setting_key' => $settingKey],
            [
                'provider_name' => $provider['name'] ?? str($providerKey)->headline()->toString(),
                'provider_description' => $provider['description'] ?? null,
                'provider_icon' => $provider['icon'] ?? 'ti ti-plug-connected',
                'label' => $valueDefinition['label'] ?? str($settingKey)->headline()->toString(),
                'env_key' => null,
                'value' => $value,
                'is_required' => false,
                'is_secret' => false,
                'is_active' => true,
            ],
        );
    }

    public function enabled(string $providerKey, string $settingKey, bool $default = false): bool
    {
        $providerKey = Str::slug($providerKey, '_');
        $settingKey = Str::slug($settingKey, '_');
        $setting = IntegrationSetting::query()
            ->where('provider_key', $providerKey)
            ->where('setting_key', $settingKey)
            ->where('is_active', true)
            ->first();

        if ($setting instanceof IntegrationSetting) {
            return filter_var($setting->value, FILTER_VALIDATE_BOOLEAN);
        }

        $legacyDefault = config("services.{$providerKey}.{$settingKey}");

        if (is_bool($legacyDefault)) {
            return $legacyDefault;
        }

        $configuredDefault = data_get(config('integrations.providers', []), "{$providerKey}.toggles.{$settingKey}.default");

        return is_bool($configuredDefault) ? $configuredDefault : $default;
    }

    public function value(string $providerKey, string $settingKey, ?string $default = null): ?string
    {
        $providerKey = Str::slug($providerKey, '_');
        $settingKey = Str::slug($settingKey, '_');
        $setting = IntegrationSetting::query()
            ->where('provider_key', $providerKey)
            ->where('setting_key', $settingKey)
            ->where('is_active', true)
            ->first();

        if ($setting instanceof IntegrationSetting && is_scalar($setting->value)) {
            return (string) $setting->value;
        }

        $legacyDefault = config("services.{$providerKey}.{$settingKey}");

        if (is_scalar($legacyDefault)) {
            return (string) $legacyDefault;
        }

        $configuredDefault = data_get(config('integrations.providers', []), "{$providerKey}.choices.{$settingKey}.default");

        return is_scalar($configuredDefault) ? (string) $configuredDefault : $default;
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
            'toggles' => $this->toggles($key, $provider),
            'choices' => $this->choices($key, $provider),
            'values' => $this->values($key, $provider),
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
     * @param  array<string, mixed>  $provider
     * @return Collection<int, array<string, mixed>>
     */
    private function toggles(string $providerKey, array $provider): Collection
    {
        return collect($provider['toggles'] ?? [])
            ->map(function (array $toggle, string $settingKey) use ($providerKey): array {
                /** @var array<string, mixed> $mapped */
                $mapped = [
                    'key' => $settingKey,
                    'label' => $toggle['label'] ?? str($settingKey)->headline()->toString(),
                    'description' => $toggle['description'] ?? null,
                    'enabled' => $this->enabled($providerKey, $settingKey, (bool) ($toggle['default'] ?? false)),
                ];

                return $mapped;
            })
            ->values();
    }

    /**
     * @param  array<string, mixed>  $provider
     * @return Collection<int, array<string, mixed>>
     */
    private function choices(string $providerKey, array $provider): Collection
    {
        return collect($provider['choices'] ?? [])
            ->map(function (array $choice, string $settingKey) use ($providerKey): array {
                $options = collect($choice['options'] ?? [])
                    ->map(fn (string $label, string $value): array => [
                        'value' => $value,
                        'label' => $label,
                    ])
                    ->values();

                /** @var array<string, mixed> $mapped */
                $mapped = [
                    'key' => $settingKey,
                    'label' => $choice['label'] ?? str($settingKey)->headline()->toString(),
                    'description' => $choice['description'] ?? null,
                    'value' => $this->value($providerKey, $settingKey, (string) ($choice['default'] ?? '')),
                    'options' => $options,
                ];

                return $mapped;
            })
            ->values();
    }

    /**
     * @param  array<string, mixed>  $provider
     * @return Collection<int, array<string, mixed>>
     */
    private function values(string $providerKey, array $provider): Collection
    {
        return collect($provider['values'] ?? [])
            ->map(function (array $valueDefinition, string $settingKey) use ($providerKey): array {
                $default = (string) ($valueDefinition['default'] ?? '');

                /** @var array<string, mixed> $mapped */
                $mapped = [
                    'key' => $settingKey,
                    'label' => $valueDefinition['label'] ?? str($settingKey)->headline()->toString(),
                    'description' => $valueDefinition['description'] ?? null,
                    'value' => $this->value($providerKey, $settingKey, $default),
                    'type' => $valueDefinition['type'] ?? 'text',
                    'min' => $valueDefinition['min'] ?? null,
                    'max' => $valueDefinition['max'] ?? null,
                    'step' => $valueDefinition['step'] ?? null,
                    'suffix' => $valueDefinition['suffix'] ?? null,
                ];

                return $mapped;
            })
            ->values();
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
                $reservedKeys = collect(config("integrations.providers.{$providerKey}.toggles", []))
                    ->keys()
                    ->merge(collect(config("integrations.providers.{$providerKey}.choices", []))->keys())
                    ->merge(collect(config("integrations.providers.{$providerKey}.values", []))->keys());

                foreach ($settings as $setting) {
                    if ($reservedKeys->contains($setting->setting_key)) {
                        continue;
                    }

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

    /**
     * @return array<string, mixed>|null
     */
    private function toggleDefinition(string $providerKey, string $settingKey): ?array
    {
        $toggle = data_get(config('integrations.providers', []), "{$providerKey}.toggles.{$settingKey}");

        return is_array($toggle) ? $toggle : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function choiceDefinition(string $providerKey, string $settingKey): ?array
    {
        $choice = data_get(config('integrations.providers', []), "{$providerKey}.choices.{$settingKey}");

        return is_array($choice) ? $choice : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function valueDefinition(string $providerKey, string $settingKey): ?array
    {
        $value = data_get(config('integrations.providers', []), "{$providerKey}.values.{$settingKey}");

        return is_array($value) ? $value : null;
    }
}
