<?php

namespace App\Services;

use App\Models\NotificationLog;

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
}
