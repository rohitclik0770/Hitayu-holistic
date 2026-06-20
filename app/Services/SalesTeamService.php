<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;

class SalesTeamService
{
    /**
     * @return Collection<int, array{id: int, name: string, role: string, url: string}>
     */
    public function members(): Collection
    {
        $members = User::query()
            ->whereHas('roles', function ($roleQuery): void {
                $roleQuery
                    ->where('name', 'like', '%sales%')
                    ->orWhere('label', 'like', '%sales%')
                    ->orWhereHas('permissions', fn ($permissionQuery) => $permissionQuery->where('name', 'like', 'sales.%'));
            })
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'role' => (string) ($user->roles->pluck('label')->filter()->first() ?: 'Sales Team'),
                'url' => route('sales.team.show', $user),
            ])
            ->values();

        return new Collection($members->all());
    }
}
