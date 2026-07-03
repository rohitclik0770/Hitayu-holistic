<?php

namespace App\Support;

use App\Models\User;
use App\Services\PermissionService;

class PermissionRegistrar
{
    public static function userCan(string|array $permissions, ?User $user = null): bool
    {
        $user ??= auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        foreach ((array) $permissions as $permission) {
            if (app(PermissionService::class)->userCan($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $permissions
     */
    public static function userCanAll(array $permissions, ?User $user = null): bool
    {
        $user ??= auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return app(PermissionService::class)->userCanAll($user, $permissions);
    }
}
