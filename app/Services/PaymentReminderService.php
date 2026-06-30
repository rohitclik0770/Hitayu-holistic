<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PaymentLink;
use Illuminate\Support\Collection;

class PaymentReminderService
{
    /**
     * @return array<string, int>
     */
    public function queueDueReminders(): array
    {
        $stats = [
            'links_scanned' => 0,
            'links_matched' => 0,
            'notifications_queued' => 0,
        ];

        PaymentLink::query()
            ->with(['order.customer', 'customer'])
            ->whereIn('status', ['created', 'sent'])
            ->whereNull('paid_at')
            ->whereNotNull('due_at')
            ->chunkById(100, function (Collection $links) use (&$stats): void {
                foreach ($links as $link) {
                    $stats['links_scanned']++;
                    $stage = $this->stageFor($link);

                    if (! $stage) {
                        continue;
                    }

                    $queued = $this->queueForLink($link, $stage);

                    if ($queued > 0) {
                        $stats['links_matched']++;
                        $stats['notifications_queued'] += $queued;

                        $link->forceFill([
                            'status' => 'sent',
                            'reminder_stage' => $stage,
                            'reminder_count' => (int) $link->reminder_count + 1,
                            'last_reminder_sent_at' => now(),
                        ])->save();
                    }
                }
            });

        return $stats;
    }

    private function stageFor(PaymentLink $link): ?string
    {
        $days = (int) now()->startOfDay()->diffInDays($link->due_at->copy()->startOfDay(), false);

        return match ($days) {
            1 => 'payment_due_tomorrow',
            0 => 'payment_due_today',
            -3 => 'payment_overdue_3_days',
            -7 => 'payment_overdue_7_days',
            default => null,
        };
    }

    private function queueForLink(PaymentLink $link, string $event): int
    {
        $order = $link->order;
        $customer = $link->customer ?: $order?->customer;
        if (! $order instanceof Order || ! $customer) {
            return 0;
        }

        $queued = 0;

        foreach (['whatsapp', 'sms', 'email'] as $channel) {
            $recipient = $channel === 'email' ? $customer->email : $customer->phone;

            if (! $recipient) {
                continue;
            }

            if ($this->alreadyQueuedToday($link, $channel, $event)) {
                continue;
            }

            $log = app(NotificationService::class)->queue(
                $channel,
                $event,
                $order->id,
                $customer->id,
                $recipient,
                $this->payload($link, $order),
            );

            SendNotificationJob::dispatch($log->id)->onQueue('notifications');
            $queued++;
        }

        return $queued;
    }

    private function alreadyQueuedToday(PaymentLink $link, string $channel, string $event): bool
    {
        return NotificationLog::query()
            ->where('channel', $channel)
            ->where('event', $event)
            ->where('order_id', $link->order_id)
            ->whereDate('created_at', today())
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PaymentLink $link, Order $order): array
    {
        return [
            'payment_link_id' => $link->id,
            'order_number' => $order->order_number,
            'amount' => (float) $link->amount,
            'currency' => $order->currency ?: 'INR',
            'due_at' => $link->due_at?->toDateString(),
            'payment_url' => $link->url,
        ];
    }
}
