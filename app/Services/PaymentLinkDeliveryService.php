<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PaymentLink;
use Illuminate\Support\Carbon;

class PaymentLinkDeliveryService
{
    public function __construct(
        private readonly PayUService $payUService,
        private readonly CashfreeService $cashfreeService,
        private readonly NotificationService $notificationService,
        private readonly IntegrationSettingsService $integrationSettingsService,
    ) {}

    public function create(Order $order, ?float $amount = null): PaymentLink
    {
        $provider = strtolower((string) config('services.payment_provider', 'payu'));
        $targetAmount = round($amount ?? (float) $order->grand_total, 2);

        $reusable = PaymentLink::query()
            ->where('order_id', $order->id)
            ->where('provider', $provider)
            ->whereIn('status', ['created', 'sent'])
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->first();

        if ($reusable && abs((float) $reusable->amount - $targetAmount) < 0.01) {
            return $reusable;
        }

        $reusable?->update(['status' => 'expired']);

        return match ($provider) {
            'cashfree' => $this->cashfreeService->generatePaymentLink($order, $amount),
            default => $this->payUService->generatePaymentLink($order, $amount),
        };
    }

    public function send(Order $order, PaymentLink $paymentLink, string $paymentType = 'full_payment', bool $force = false): void
    {
        if (! $this->notificationEnabled('payment_links_enabled', (bool) config('services.notifications.payment_links_enabled', false))) {
            return;
        }

        $order->loadMissing(['items.productVariant']);
        $customer = $order->customer ?: $paymentLink->customer;

        if (! $customer instanceof Customer) {
            return;
        }

        $firstItem = $order->items->first();

        $payload = [
            'order_number' => $order->order_number,
            'amount' => $paymentLink->amount,
            'currency' => $order->currency ?: 'INR',
            'payment_link' => $paymentLink->url,
            'payment_link_id' => $paymentLink->id,
            'payment_provider' => $paymentLink->provider,
            'payment_type' => $paymentType,
            'customer_name' => $customer->name ?: 'Customer',
            'product_name' => $firstItem?->name ?: 'your order',
            'variant' => $firstItem?->productVariant?->name ?: 'Default',
            'reference_number' => $order->order_number,
            'order_total' => $order->grand_total,
            'advance_paid' => $paymentType === 'partial_payment' ? $paymentLink->amount : 0,
            'balance_due' => $paymentType === 'partial_payment' ? max(0, (float) $order->grand_total - (float) $paymentLink->amount) : 0,
            'estimated_delivery' => 'Will be shared soon',
            'tracking_link' => $paymentLink->url,
            'link_expiry' => $this->linkExpiryText($paymentLink),
        ];

        $delivered = false;

        if ($customer->phone && $this->notificationEnabled('payment_links_whatsapp_enabled', (bool) config('services.notifications.payment_links_whatsapp_enabled', true))) {
            $delivered = $this->deliverOnce('whatsapp', $order, $customer, $customer->phone, $payload, $force);
        }

        if ($customer->phone && $this->notificationEnabled('payment_links_sms_enabled', (bool) config('services.notifications.payment_links_sms_enabled', true))) {
            $smsDelivered = $this->deliverOnce('sms', $order, $customer, $customer->phone, $payload, $force);
            $delivered = $delivered || $smsDelivered;
        }

        if ($customer->email && $this->notificationEnabled('payment_links_email_enabled', (bool) config('services.notifications.payment_links_email_enabled', true))) {
            $emailDelivered = $this->deliverOnce('email', $order, $customer, $customer->email, $payload, $force);
            $delivered = $delivered || $emailDelivered;
        }

        if ($delivered && $paymentLink->status === 'created') {
            $paymentLink->update(['status' => 'sent']);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function deliverOnce(string $channel, Order $order, Customer $customer, string $recipient, array $payload, bool $force = false): bool
    {
        $alreadyLogged = NotificationLog::query()
            ->where('order_id', $order->id)
            ->where('customer_id', $customer->id)
            ->where('channel', $channel)
            ->where('event', 'payment_link')
            ->where('recipient', $recipient)
            ->where('payload->payment_link_id', $payload['payment_link_id'])
            ->where('created_at', '>=', now()->subMinutes(2))
            ->exists();

        if ($alreadyLogged && ! $force) {
            return false;
        }

        if ($this->deliveryMode() === 'queue') {
            $log = $this->notificationService->queue($channel, 'payment_link', $order->id, $customer->id, $recipient, $payload);

            SendNotificationJob::dispatch($log->id);

            return true;
        }

        $log = NotificationLog::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'channel' => $channel,
            'event' => 'payment_link',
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

    private function linkExpiryText(PaymentLink $paymentLink): string
    {
        if (! $paymentLink->expires_at) {
            return 'today';
        }

        try {
            return Carbon::parse((string) $paymentLink->expires_at)->format('d M Y, h:i A');
        } catch (\Throwable) {
            return 'today';
        }
    }
}
