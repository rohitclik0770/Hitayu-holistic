<?php

namespace App\Services;

use App\Models\IvrCall;
use App\Models\User;
use App\Notifications\CallAnsweredNotification;
use App\Notifications\CallMissedNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationFacade;

class CallStatusNotificationService
{
    /**
     * Notifies the call's assigned executive, everyone above them in the
     * reporting chain, and every admin/superadmin (who get full visibility
     * regardless of hierarchy, same as StaffDataScopeService::canViewAll())
     * when a call reaches a terminal answered/missed status. No-op for calls
     * without an assignee, since there is no one to notify or escalate from.
     */
    public function notify(IvrCall $call): void
    {
        $assignee = $call->assignee;

        if (! $assignee instanceof User) {
            return;
        }

        [$event, $notification] = match (true) {
            in_array($call->status, IvrCall::answeredStatuses(), true) => ['call_answered', new CallAnsweredNotification($call)],
            in_array($call->status, IvrCall::missedStatuses(), true) => ['call_missed', new CallMissedNotification($call)],
            default => [null, null],
        };

        if (! is_string($event) || ! $notification instanceof Notification) {
            return;
        }

        $recipients = $this->recipients($assignee)
            ->reject(fn (User $user): bool => $this->alreadyNotified($user, $event, $call))
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        NotificationFacade::send($recipients, $notification);
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(User $assignee): Collection
    {
        return collect([$assignee])
            ->merge($assignee->managerChain())
            ->merge($this->admins())
            ->unique('id')
            ->filter(fn (User $user): bool => $user->is_active)
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function admins(): Collection
    {
        return User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['admin', 'superadmin']))
            ->get();
    }

    private function alreadyNotified(User $user, string $event, IvrCall $call): bool
    {
        return $user->notifications()
            ->where('data->event', $event)
            ->where('data->ivr_call_id', $call->id)
            ->exists();
    }
}
