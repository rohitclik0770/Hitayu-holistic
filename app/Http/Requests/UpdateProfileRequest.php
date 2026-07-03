<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateProfileRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'current_password' => ['nullable', 'required_with:new_password', 'string'],
            'new_password' => ['nullable', 'string', 'min:8'],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->filled('new_password')) {
                return;
            }

            if (! Hash::check($this->string('current_password')->toString(), (string) $this->user()->password)) {
                $validator->errors()->add('current_password', 'The current password is incorrect.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        try {
            $file = $this->file('profile_image');
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'profile_image' => 'The selected profile image could not be uploaded. Please choose it again.',
            ]);
        }

        if ($file && ! $file->isValid()) {
            throw ValidationException::withMessages([
                'profile_image' => 'The selected profile image could not be uploaded. Please choose it again.',
            ]);
        }
    }
}
