<?php

namespace App\Services;

use App\Models\NotificationLog;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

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
                ->subject('Payment link for order '.(string) data_get($log->payload, 'order_number', $log->order?->order_number));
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

    private function messageText(NotificationLog $log): string
    {
        $orderNumber = (string) data_get($log->payload, 'order_number', $log->order?->order_number ?: 'your order');
        $currency = (string) data_get($log->payload, 'currency', 'INR');
        $amount = number_format((float) data_get($log->payload, 'amount', 0), 2);
        $link = (string) data_get($log->payload, 'payment_link');

        return "Payment link for {$orderNumber}\nAmount: {$currency} {$amount}\nPay here: {$link}\n\nThank you,\nHitayu";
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
}
