<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function assignedTo(): int
    {
        return (int) $this->validated('assigned_to');
    }

    public function remarks(): ?string
    {
        return $this->validated('remarks');
    }
}
