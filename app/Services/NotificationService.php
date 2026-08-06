<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use App\Models\NotificationLog;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class NotificationService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function queue(string $channel, string $event, ?int $orderId, ?int $customerId, ?string $recipient, array $payload = []): NotificationLog
    {
        return NotificationLog::create([
            'order_id' => $orderId,
            'customer_id' => $customerId,
            'channel' => $channel,
            'event' => $event,
            'recipient' => $recipient,
            'status' => 'queued',
            'payload' => $payload,
        ]);
    }

    /**
     * @param  array<string, mixed>  $providerResponse
     */
    public function markSent(NotificationLog $log, array $providerResponse = []): NotificationLog
    {
        $log->update([
            'status' => 'sent',
            'provider_response' => $providerResponse,
            'sent_at' => now(),
        ]);

        return $log;
    }

    public function sendQueued(NotificationLog $log): NotificationLog
    {
        return match ($log->channel) {
            'email' => $this->sendEmail($log),
            'whatsapp' => $this->sendWhatsapp($log),
            'sms' => $this->sendSms($log),
            default => $this->markSent($log, ['message' => 'Provider integration pending.']),
        };
    }

    private function sendEmail(NotificationLog $log): NotificationLog
    {
        if (! $log->recipient) {
            return $this->markFailed($log, 'Email recipient is missing.');
        }

        Mail::raw($this->messageText($log), function ($message) use ($log): void {
            $message
                ->to($log->recipient)
                ->subject($this->emailSubject($log));
        });

        return $this->markSent($log, ['provider' => 'laravel_mail', 'mailer' => config('mail.default')]);
    }

    private function sendWhatsapp(NotificationLog $log): NotificationLog
    {
        if (! $log->recipient) {
            return $this->markFailed($log, 'WhatsApp recipient is missing.');
        }

        if (! $this->whatsappConfigured()) {
            return $this->markSent($log, [
                'provider' => 'manual_whatsapp_fallback',
                'message' => 'WhatsApp provider is not configured. Use the fallback URL to send manually.',
                'fallback_url' => $this->whatsappFallbackUrl($log),
            ]);
        }

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->asJson()
                ->withToken((string) config('services.whatsapp.access_token'))
                ->post($this->whatsappEndpoint(), [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $this->whatsappNumber($log->recipient),
                    'type' => 'text',
                    'text' => [
                        'preview_url' => true,
                        'body' => $this->messageText($log),
                    ],
                ])
                ->throw()
                ->json();
        } catch (RequestException $exception) {
            return $this->markFailed($log, 'WhatsApp send failed: '.$exception->getMessage(), [
                'status' => $exception->response->status(),
                'body' => $exception->response->json(),
            ]);
        }

        return $this->markSent($log, ['provider' => 'meta_whatsapp', 'response' => $response]);
    }

    private function sendSms(NotificationLog $log): NotificationLog
    {
        if (! $log->recipient) {
            return $this->markFailed($log, 'SMS recipient is missing.');
        }

        $config = $this->smsWaleConfig($log->event);

        if ($config['url'] === '' || $config['key'] === '' || $config['campaign'] === '' || $config['routeid'] === '' || $config['sender'] === '' || $config['pe_id'] === '') {
            return $this->markFailed($log, 'SMS Wale configuration is missing.');
        }

        $contacts = $this->smsNumber($log->recipient);

        if ($contacts === '') {
            return $this->markFailed($log, 'SMS recipient must be a valid Indian mobile number.');
        }

        $params = [
            'key' => $config['key'],
            'campaign' => $config['campaign'],
            'routeid' => $config['routeid'],
            'type' => 'text',
            'contacts' => $contacts,
            'senderid' => $config['sender'],
            'msg' => $this->messageText($log, true),
            'pe_id' => $config['pe_id'],
        ];

        if ($config['template_id'] !== '') {
            $params['template_id'] = $config['template_id'];
        }

        try {
            $response = Http::timeout(15)->get($config['url'], $params)->throw();
        } catch (RequestException $exception) {
            return $this->markFailed($log, 'SMS send failed: '.$exception->getMessage(), [
                'provider' => 'smswale',
                'status' => $exception->response->status(),
                'body' => $exception->response->body(),
            ]);
        } catch (Throwable $exception) {
            return $this->markFailed($log, 'SMS send failed: '.$exception->getMessage(), [
                'provider' => 'smswale',
            ]);
        }

        $body = $response->body();

        if (stripos($body, 'SMS-SHOOT-ID') === false && stripos($body, 'SUCCESS') === false) {
            return $this->markFailed($log, 'SMS Wale did not accept the message.', [
                'provider' => 'smswale',
                'status' => $response->status(),
                'body' => $body,
            ]);
        }

        return $this->markSent($log, [
            'provider' => 'smswale',
            'contacts' => $contacts,
            'template_id' => $config['template_id'],
            'body' => $body,
        ]);
    }

    /**
     * @param  array<string, mixed>  $providerResponse
     */
    private function markFailed(NotificationLog $log, string $message, array $providerResponse = []): NotificationLog
    {
        $log->update([
            'status' => 'failed',
            'provider_response' => ['message' => $message] + $providerResponse,
        ]);

        return $log;
    }

    private function messageText(NotificationLog $log, bool $truncateProductName = false): string
    {
        return match ($log->event) {
            'order_received' => $this->orderReceivedMessageText($log),
            default => $this->paymentLinkMessageText($log, $truncateProductName),
        };
    }

    private function paymentLinkMessageText(NotificationLog $log, bool $truncateProductName): string
    {
        $customerName = (string) data_get($log->payload, 'customer_name', $log->customer?->name ?: 'Customer');
        $productName = (string) data_get($log->payload, 'product_name', 'your order');
        $productName = $truncateProductName ? Str::limit($productName, 30, '...') : $productName;
        $referenceNumber = (string) data_get($log->payload, 'reference_number', $log->order?->order_number ?: data_get($log->payload, 'order_number', 'your order'));
        $amount = $this->amountText(data_get($log->payload, 'amount', 0));
        $link = (string) data_get($log->payload, 'payment_link');
        $link = preg_replace('#^https?://#', '', $link);

        return "Hi {$customerName}, your order for {$productName} has been placed successfully. To complete it, please make the payment. Ref No: {$referenceNumber} Amount: Rs.{$amount} Pay Now: {$link} Hitayu Holistic Healthcare";
    }

    private function orderReceivedMessageText(NotificationLog $log): string
    {
        $customerName = (string) data_get($log->payload, 'customer_name', $log->customer?->name ?: 'Customer');
        $orderNumber = (string) data_get($log->payload, 'order_number', $log->order?->order_number ?: 'your order');
        $advancePaid = $this->amountText(data_get($log->payload, 'advance_paid', 0));
        $balanceDue = $this->amountText(data_get($log->payload, 'balance_due', 0));
        $estimatedDelivery = (string) data_get($log->payload, 'estimated_delivery', 'Will be shared soon');
        $link = (string) data_get($log->payload, 'tracking_link');
        $link = preg_replace('#^https?://#', '', $link) ?: $link;

        return "Hi {$customerName}, your order has been received successfully. Order No {$orderNumber} Advance Paid: Rs.{$advancePaid} Balance Due: Rs.{$balanceDue} Estimated Delivery: {$estimatedDelivery} Track your order here: {$link} Hitayu Holistic Healthcare";
    }

    private function emailSubject(NotificationLog $log): string
    {
        $orderNumber = (string) data_get($log->payload, 'order_number', $log->order?->order_number);

        return match ($log->event) {
            'order_received' => "Order confirmed - {$orderNumber}",
            default => "Payment link for order {$orderNumber}",
        };
    }

    private function amountText(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function whatsappConfigured(): bool
    {
        return filled(config('services.whatsapp.access_token')) && filled(config('services.whatsapp.phone_number_id'));
    }

    private function whatsappEndpoint(): string
    {
        $baseUrl = rtrim((string) config('services.whatsapp.base_url'), '/');
        $version = trim((string) config('services.whatsapp.api_version'), '/');
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');

        return "{$baseUrl}/{$version}/{$phoneNumberId}/messages";
    }

    private function whatsappFallbackUrl(NotificationLog $log): string
    {
        return 'https://wa.me/'.$this->whatsappNumber($log->recipient).'?text='.rawurlencode($this->messageText($log));
    }

    private function whatsappNumber(?string $value): string
    {
        return preg_replace('/\D+/', '', (string) $value) ?: '';
    }

    /**
     * @return array{url: string, key: string, campaign: string, routeid: string, sender: string, pe_id: string, template_id: string}
     */
    private function smsWaleConfig(string $event): array
    {
        return [
            'url' => $this->smsCredential('url', 'url'),
            'key' => $this->smsCredential('key', 'key'),
            'campaign' => $this->smsCredential('campaign', 'campaign'),
            'routeid' => $this->smsCredential('routeid', 'routeid'),
            'sender' => $this->smsCredential('sender', 'sender'),
            'pe_id' => $this->smsCredential('pe_id', 'pe_id'),
            'template_id' => $this->smsTemplateId($event),
        ];
    }

    private function smsTemplateId(string $event): string
    {
        return match ($event) {
            'order_received' => $this->smsCredential('template_order_received', 'templates.order_received'),
            default => $this->smsCredential('template_payment_link', 'templates.payment_link'),
        };
    }

    private function smsCredential(string $settingKey, string $configKey): string
    {
        $setting = IntegrationSetting::query()
            ->where('provider_key', 'sms')
            ->where('setting_key', $settingKey)
            ->where('is_active', true)
            ->first();

        $value = $setting instanceof IntegrationSetting ? $setting->value : config('services.smswala.'.$configKey);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function smsNumber(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        if (strlen($digits) === 10) {
            return '91'.$digits;
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return $digits;
        }

        if (strlen($digits) > 10) {
            return '91'.substr($digits, -10);
        }

        return '';
    }
}
