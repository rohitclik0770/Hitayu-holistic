<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationFacade;

class PaymentReceivedNotificationService
{
    /**
     * Notifies the order's assignee, everyone above them in the reporting
     * chain, and every admin/superadmin when a payment is captured against
     * an order, so staff see the payment status change without waiting on
     * the next queue poll/page reload.
     */
    public function notify(Order $order, float $collectedAmount, float $balanceAmount, ?Payment $payment = null): void
    {
        $recipients = $this->recipients($order->assignee);

        if ($recipients->isEmpty()) {
            return;
        }

        NotificationFacade::send($recipients, new PaymentReceivedNotification($order, $collectedAmount, $balanceAmount, $payment));
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(?User $assignee): Collection
    {
        $base = $assignee instanceof User
            ? collect([$assignee])->merge($assignee->managerChain())
            : collect();

        return $base->merge($this->admins())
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
}
