<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Shipment;

class OrderReceivedNotificationService
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly IntegrationSettingsService $integrationSettingsService,
    ) {}

    public function send(Order $order, float $advancePaid, float $balanceDue, ?Shipment $shipment = null): void
    {
        if (! $this->notificationEnabled('order_received_enabled', true)) {
            return;
        }

        $customer = $order->customer;

        if (! $customer instanceof Customer) {
            return;
        }

        $payload = [
            'order_number' => $order->order_number,
            'customer_name' => $customer->name ?: 'Customer',
            'advance_paid' => $advancePaid,
            'balance_due' => $balanceDue,
            'estimated_delivery' => 'Will be shared soon',
            'tracking_link' => $this->trackingLink($shipment),
        ];

        if ($customer->phone && $this->notificationEnabled('order_received_whatsapp_enabled', true)) {
            $this->deliverOnce('whatsapp', $order, $customer, $customer->phone, $payload);
        }

        if ($customer->phone && $this->notificationEnabled('order_received_sms_enabled', true)) {
            $this->deliverOnce('sms', $order, $customer, $customer->phone, $payload);
        }

        if ($customer->email && $this->notificationEnabled('order_received_email_enabled', true)) {
            $this->deliverOnce('email', $order, $customer, $customer->email, $payload);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function deliverOnce(string $channel, Order $order, Customer $customer, string $recipient, array $payload): bool
    {
        // Dedupe per order/customer/channel (not per payment) so a retried
        // settlement webhook, or a later balance payment on the same order,
        // never sends this confirmation twice.
        $alreadyLogged = NotificationLog::query()
            ->where('order_id', $order->id)
            ->where('customer_id', $customer->id)
            ->where('channel', $channel)
            ->where('event', 'order_received')
            ->exists();

        if ($alreadyLogged) {
            return false;
        }

        if ($this->deliveryMode() === 'queue') {
            $log = $this->notificationService->queue($channel, 'order_received', $order->id, $customer->id, $recipient, $payload);

            SendNotificationJob::dispatch($log->id);

            return true;
        }

        $log = NotificationLog::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => $channel,
            'event' => 'order_received',
            'recipient' => $recipient,
            'status' => 'sending',
            'payload' => $payload,
        ]);

        return $this->notificationService->sendQueued($log)->status === 'sent';
    }

    private function deliveryMode(): string
    {
        $mode = $this->integrationSettingsService->value('notifications', 'payment_links_delivery_mode', 'direct');

        return $mode === 'queue' ? 'queue' : 'direct';
    }

    private function notificationEnabled(string $settingKey, bool $default): bool
    {
        return $this->integrationSettingsService->enabled('notifications', $settingKey, $default);
    }

    private function trackingLink(?Shipment $shipment): string
    {
        if ($shipment?->tracking_url) {
            return $shipment->tracking_url;
        }

        if ($shipment?->awb_code) {
            return 'https://shiprocket.co/tracking/'.$shipment->awb_code;
        }

        return 'Will be shared soon';
    }
}
