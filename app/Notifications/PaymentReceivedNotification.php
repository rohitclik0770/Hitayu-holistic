<?php

namespace App\Notifications;

use App\Models\Order;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PaymentReceivedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Order $order,
        private readonly float $collectedAmount,
        private readonly float $balanceAmount,
    ) {}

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
            'event' => 'payment_received',
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'customer_name' => $this->order->customer?->name,
            'amount' => $this->collectedAmount,
            'balance_amount' => $this->balanceAmount,
            'is_full_payment' => $this->balanceAmount <= 0.0,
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
            'title' => $this->balanceAmount > 0.0 ? 'Partial payment received' : 'Payment received',
            'body' => $this->message(),
            'url' => $this->url(),
            'data' => [
                'event' => 'payment_received',
                'order_id' => (string) $this->order->id,
                'url' => $this->url(),
            ],
        ];
    }

    private function message(): string
    {
        $label = $this->balanceAmount > 0.0 ? 'Partial payment' : 'Payment';

        return sprintf(
            '%s of Rs. %s received for order %s from %s',
            $label,
            number_format($this->collectedAmount, 2),
            $this->order->order_number,
            $this->order->customer?->name ?? 'the customer',
        );
    }

    private function url(): string
    {
        return route('orders.show', $this->order);
    }
}
