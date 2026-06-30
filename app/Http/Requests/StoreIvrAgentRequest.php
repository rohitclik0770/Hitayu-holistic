<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreIvrAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'executive_number' => ['nullable', 'string', 'max:30'],
            'priority' => ['required', 'integer', 'min:1', 'max:999'],
            'max_open_calls' => ['required', 'integer', 'min:1', 'max:100'],
            'is_available' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('user_id')) {
                return;
            }

            $eligible = User::query()
                ->whereKey($this->integer('user_id'))
                ->whereHas('roles', fn ($query) => $query->whereIn('name', ['ivr_staff', 'order_staff']))
                ->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['admin', 'superadmin']))
                ->exists();

            if (! $eligible) {
                $validator->errors()->add('user_id', 'Select a non-admin IVR staff user.');
            }
        });
    }
}
