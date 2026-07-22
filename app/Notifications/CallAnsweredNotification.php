<?php

namespace App\Notifications;

use App\Models\IvrCall;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class CallAnsweredNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly IvrCall $call) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => 'call_answered',
            'ivr_call_id' => $this->call->id,
            'assigned_to' => $this->call->assigned_to,
            'assignee_name' => $this->call->assignee?->name,
            'customer_name' => $this->call->customer?->name,
            'customer_number' => $this->call->customer_number,
            'status' => $this->call->status,
            'started_at' => $this->call->started_at?->toIso8601String(),
            'url' => $this->url(),
            'message' => $this->message(),
        ];
    }

    /**
     * @return array{title: string, body: string, url: string, data: array<string, string>}
     */
    public function toFcm(object $notifiable): array
    {
        return [
            'title' => 'Call answered',
            'body' => $this->message(),
            'url' => $this->url(),
            'data' => [
                'event' => 'call_answered',
                'ivr_call_id' => (string) $this->call->id,
                'url' => $this->url(),
            ],
        ];
    }

    private function message(): string
    {
        return sprintf(
            '%s answered a call from %s',
            $this->call->assignee->name ?? 'An executive',
            $this->customerLabel(),
        );
    }

    private function customerLabel(): string
    {
        $name = $this->call->customer?->name;
        $number = $this->call->customer_number;

        return match (true) {
            $name && $number => "{$name} ({$number})",
            (bool) $name => $name,
            (bool) $number => $number,
            default => 'unknown number',
        };
    }

    private function url(): string
    {
        $supportTicket = $this->call->supportTicket;

        if ($supportTicket) {
            return route('support.show', $supportTicket);
        }

        return route('ivr.call.detail', $this->call);
    }
}
