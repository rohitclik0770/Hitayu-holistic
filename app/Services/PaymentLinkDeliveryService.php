<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PaymentLink;

class PaymentLinkDeliveryService
{
    public function __construct(
        private readonly PayUService $payUService,
        private readonly CashfreeService $cashfreeService,
        private readonly NotificationService $notificationService,
    ) {}

    public function create(Order $order, ?float $amount = null): PaymentLink
    {
        return match (strtolower((string) config('services.payment_provider', 'payu'))) {
            'cashfree' => $this->cashfreeService->generatePaymentLink($order, $amount),
            default => $this->payUService->generatePaymentLink($order, $amount),
        };
    }

    public function send(Order $order, PaymentLink $paymentLink, string $paymentType = 'full_payment'): void
    {
        if (! (bool) config('services.notifications.payment_links_enabled', false)) {
            return;
        }

        $customer = $order->customer ?: $paymentLink->customer;

        if (! $customer instanceof Customer) {
            return;
        }

        $payload = [
            'order_number' => $order->order_number,
            'amount' => $paymentLink->amount,
            'currency' => $order->currency ?: 'INR',
            'payment_link' => $paymentLink->url,
            'payment_link_id' => $paymentLink->id,
            'payment_provider' => $paymentLink->provider,
            'payment_type' => $paymentType,
        ];

        $queued = false;

        if ($customer->phone) {
            $queued = $this->queueOnce('whatsapp', $order, $customer, $customer->phone, $payload);
        }

        if ($customer->email) {
            $emailQueued = $this->queueOnce('email', $order, $customer, $customer->email, $payload);
            $queued = $queued || $emailQueued;
        }

        if ($queued && $paymentLink->status === 'created') {
            $paymentLink->update(['status' => 'sent']);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queueOnce(string $channel, Order $order, Customer $customer, string $recipient, array $payload): bool
    {
        $alreadyQueued = NotificationLog::query()
            ->where('order_id', $order->id)
            ->where('customer_id', $customer->id)
            ->where('channel', $channel)
            ->where('event', 'payment_link')
            ->where('recipient', $recipient)
            ->where('payload->payment_link_id', $payload['payment_link_id'])
            ->exists();

        if ($alreadyQueued) {
            return false;
        }

        $log = $this->notificationService->queue($channel, 'payment_link', $order->id, $customer->id, $recipient, $payload);

        if ($channel === 'email') {
            $this->notificationService->sendQueued($log);
        } else {
            SendNotificationJob::dispatch($log->id);
        }

        return true;
    }
}
