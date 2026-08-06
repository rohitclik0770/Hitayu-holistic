<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DestroyWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return user_can('masters.warehouse');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
