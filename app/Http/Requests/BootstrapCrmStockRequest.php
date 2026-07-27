<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BootstrapCrmStockRequest extends FormRequest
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
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'mode' => ['nullable', 'in:set,increment'],
        ];
    }
}
