<?php

namespace App\Actions;

use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class AssignOrderRoundRobinAction
{
    /**
     * @param  Collection<int, User>  $eligible_users
     */
    public function execute(Order $order, Collection $eligible_users, ?User $assigned_by = null, ?string $remarks = null): OrderAssignment
    {
        if ($eligible_users->isEmpty()) {
            throw new InvalidArgumentException('At least one active team member is required for round-robin assignment.');
        }

        return DB::transaction(function () use ($order, $eligible_users, $assigned_by, $remarks): OrderAssignment {
            $assignee = $this->nextAssignee($eligible_users);

            OrderAssignment::query()
                ->where('order_id', $order->id)
                ->where('is_active', true)
                ->update(['is_active' => false, 'unassigned_at' => now()]);

            $assignment = OrderAssignment::create([
                'order_id' => $order->id,
                'assigned_to' => $assignee->id,
                'assigned_by' => $assigned_by?->id,
                'assignment_type' => 'round_robin',
                'remarks' => $remarks,
                'assigned_at' => now(),
                'is_active' => true,
            ]);

            $order->forceFill([
                'assigned_to' => $assignee->id,
                'assigned_at' => $assignment->assigned_at,
            ])->save();

            app(ActivityLogService::class)->record('assigned', $order, 'Order assigned by round robin.', [
                'assigned_to' => $assignee->id,
                'assigned_by' => $assigned_by?->id,
                'remarks' => $remarks,
            ], $assigned_by?->id);

            return $assignment;
        });
    }

    /**
     * @param  Collection<int, User>  $eligible_users
     */
    private function nextAssignee(Collection $eligible_users): User
    {
        $ordered_users = $eligible_users->sortBy('id')->values();
        $last_assigned_to = OrderAssignment::query()
            ->latest('assigned_at')
            ->value('assigned_to');

        if (! is_int($last_assigned_to)) {
            $first_user = $ordered_users->first();

            if (! $first_user) {
                throw new InvalidArgumentException('No team member available for assignment.');
            }

            return $first_user;
        }

        $next_user = $ordered_users->first(fn (User $user): bool => $user->id > $last_assigned_to);

        return $next_user ?? $ordered_users->firstOrFail();
    }
}
