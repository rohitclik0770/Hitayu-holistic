<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CloneRoleRequest extends FormRequest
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
            'label' => ['required', 'string', 'max:150'],
        ];
    }

    public function label(): string
    {
        return (string) $this->input('label');
    }
}
