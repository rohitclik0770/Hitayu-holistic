<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIntegrationSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'provider_key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/'],
            'provider_name' => ['required', 'string', 'max:120'],
            'provider_description' => ['nullable', 'string', 'max:255'],
            'provider_icon' => ['nullable', 'string', 'max:80'],
            'setting_key' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique('integration_settings', 'setting_key')
                    ->where(fn ($query) => $query->where('provider_key', $this->input('provider_key'))),
            ],
            'label' => ['required', 'string', 'max:120'],
            'env_key' => ['nullable', 'string', 'max:120', 'regex:/^[A-Z0-9_]+$/'],
            'value' => ['nullable', 'string', 'max:5000'],
            'is_required' => ['nullable', 'boolean'],
            'is_secret' => ['nullable', 'boolean'],
        ];
    }
}
