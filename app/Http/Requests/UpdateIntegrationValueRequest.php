<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateIntegrationValueRequest extends FormRequest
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
            'setting_key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/'],
            'value' => ['required', 'numeric', 'min:0', 'max:500'],
        ];
    }
}
