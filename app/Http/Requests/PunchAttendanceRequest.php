<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PunchAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:day_start,day_end'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'photo' => ['required', 'string', 'regex:/^data:image\/(png|jpe?g);base64,/', 'max:4000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Location access is required to punch attendance.',
            'longitude.required' => 'Location access is required to punch attendance.',
            'photo.required' => 'A face photo is required to punch attendance.',
            'photo.regex' => 'The captured photo is invalid. Please try again.',
        ];
    }
}
