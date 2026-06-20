<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{email: string, password: string}
     */
    public function credentials(): array
    {
        $validated_data = $this->validated();

        return [
            'email' => is_string($validated_data['email']) ? $validated_data['email'] : '',
            'password' => is_string($validated_data['password']) ? $validated_data['password'] : '',
        ];
    }
}
