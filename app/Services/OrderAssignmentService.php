<?php

namespace App\Services;

use App\Actions\AssignOrderRoundRobinAction;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\User;
use Illuminate\Support\Collection;

class OrderAssignmentService
{
    public function __construct(
        private readonly AssignOrderRoundRobinAction $assignOrderRoundRobinAction,
        private readonly StaffDataScopeService $staffDataScope,
    ) {}

    /**
     * @param  Collection<int, User>  $eligibleUsers
     */
    public function assignRoundRobin(Order $order, Collection $eligibleUsers, ?User $assignedBy = null, ?string $remarks = null): OrderAssignment
    {
        return $this->assignOrderRoundRobinAction->execute($order, $eligibleUsers, $assignedBy, $remarks);
    }

    public function assignUnpaidToOrderStaff(Order $order, ?User $assignedBy = null, ?string $remarks = null): ?OrderAssignment
    {
        $paymentStatus = $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : $order->payment_status;

        if ($paymentStatus !== PaymentStatus::Pending->value || $order->assigned_to !== null) {
            return null;
        }

        $eligibleUsers = $this->orderStaffUsers();

        if ($eligibleUsers->isEmpty()) {
            return null;
        }

        return $this->assignRoundRobin($order, $eligibleUsers, $assignedBy, $remarks ?? 'Unpaid order assigned to order staff.');
    }

    public function assignToOrderStaffIfUnassigned(Order $order, ?User $assignedBy = null, ?string $remarks = null): ?OrderAssignment
    {
        if ($order->assigned_to !== null) {
            return null;
        }

        $eligibleUsers = $this->orderStaffUsers();

        if ($eligibleUsers->isEmpty()) {
            return null;
        }

        return $this->assignRoundRobin($order, $eligibleUsers, $assignedBy, $remarks ?? 'Order assigned to order staff.');
    }

    /**
     * @return Collection<int, User>
     */
    public function orderStaffUsers(bool $respectScope = false): Collection
    {
        return User::query()
            ->when($respectScope, fn ($query) => $query->whereIn('id', $this->staffDataScope->visibleUserIds()))
            ->whereHas('roles', fn ($query) => $query->where('name', 'order_staff'))
            ->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['admin', 'superadmin']))
            ->orderBy('id')
            ->get();
    }

    public function isOrderStaff(User $user): bool
    {
        return $user->roles()
            ->where('name', 'order_staff')
            ->exists()
            && ! $user->roles()
                ->whereIn('name', ['admin', 'superadmin'])
                ->exists();
    }
}
