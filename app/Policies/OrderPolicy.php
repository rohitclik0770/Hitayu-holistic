<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Services\StaffDataScopeService;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->exists && user_can('orders.view');
    }

    public function view(User $user, Order $order): bool
    {
        if (! $user->exists || ! $order->exists) {
            return false;
        }

        $staffDataScope = app(StaffDataScopeService::class);

        return $staffDataScope->canViewAll($user)
            || $staffDataScope->visibleUserIds($user)->contains((int) $order->assigned_to);
    }
}
