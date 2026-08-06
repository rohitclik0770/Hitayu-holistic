<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DestroyVendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return user_can('masters.vendor');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
