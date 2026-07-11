<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PunchAttendanceBreakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:start,end'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric'],
            'location_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Location access is required to record your break.',
            'longitude.required' => 'Location access is required to record your break.',
        ];
    }
}
