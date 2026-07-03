<?php

use App\Support\PermissionRegistrar;

if (! function_exists('user_can')) {
    /**
     * @param  string|array<int, string>  $permissions
     */
    function user_can(string|array $permissions): bool
    {
        return PermissionRegistrar::userCan($permissions);
    }
}

if (! function_exists('user_can_all')) {
    /**
     * @param  list<string>  $permissions
     */
    function user_can_all(array $permissions): bool
    {
        return PermissionRegistrar::userCanAll($permissions);
    }
}

if (! function_exists('user_can_view_dashboard')) {
    function user_can_view_dashboard(string $dashboard): bool
    {
        return PermissionRegistrar::userCan($dashboard.'.view');
    }
}
