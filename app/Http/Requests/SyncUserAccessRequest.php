<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncUserAccessRequest extends FormRequest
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
            'reporting_manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', 'exists:roles,id'],
            'overrides' => ['nullable', 'array'],
            'overrides.*' => ['nullable', 'in:allow,deny,inherit'],
        ];
    }

    /**
     * @return list<int>
     */
    public function roleIds(): array
    {
        return array_values(array_map('intval', $this->input('roles', [])));
    }

    public function reportingManagerId(): ?int
    {
        return $this->filled('reporting_manager_id') ? (int) $this->input('reporting_manager_id') : null;
    }

    /**
     * @return array<int, bool|null>
     */
    public function overrides(): array
    {
        $overrides = [];

        foreach ($this->input('overrides', []) as $permissionId => $value) {
            if ($value === 'inherit') {
                $overrides[(int) $permissionId] = null;
            } elseif ($value === 'allow' || $value === 'deny') {
                $overrides[(int) $permissionId] = $value === 'allow';
            }
        }

        return $overrides;
    }
}
