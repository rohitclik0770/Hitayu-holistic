<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class StaffDataScopeService
{
    /**
     * @return Collection<int, int>
     */
    public function visibleUserIds(?User $user = null): Collection
    {
        $user ??= auth()->user();

        if (! $user instanceof User) {
            return collect();
        }

        if ($this->canViewAll($user)) {
            return User::query()->pluck('id');
        }

        $ids = collect([$user->id]);
        $frontier = collect([$user->id]);

        while ($frontier->isNotEmpty()) {
            $reportIds = User::query()
                ->whereIn('reporting_manager_id', $frontier)
                ->pluck('id');

            $newIds = $reportIds->diff($ids)->values();

            if ($newIds->isEmpty()) {
                break;
            }

            $ids = $ids->merge($newIds)->unique()->values();
            $frontier = $newIds;
        }

        return $ids->map(fn (mixed $id): int => (int) $id)->values();
    }

    /**
     * @return Collection<int, User>
     */
    public function visibleUsers(?User $user = null): Collection
    {
        return User::query()
            ->whereIn('id', $this->visibleUserIds($user))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    public function canViewAll(?User $user = null): bool
    {
        $user ??= auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->roles()
            ->whereIn('name', ['admin', 'superadmin'])
            ->exists();
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyAssignedScope(Builder $query, string $table, string $assignedColumn = 'assigned_to', ?string $createdColumn = 'created_by', ?User $user = null): Builder
    {
        if ($this->canViewAll($user)) {
            return $query;
        }

        $visibleIds = $this->visibleUserIds($user);

        return $query->where(function (Builder $query) use ($table, $assignedColumn, $createdColumn, $visibleIds): void {
            $query->whereIn($table.'.'.$assignedColumn, $visibleIds);

            if ($createdColumn && Schema::hasColumn($table, $createdColumn)) {
                $query->orWhereIn($table.'.'.$createdColumn, $visibleIds);
            }
        });
    }
}
