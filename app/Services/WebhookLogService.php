<?php

namespace App\Services;

use App\Http\Requests\WebhookRequest;
use App\Models\WebhookLog;

class WebhookLogService
{
    public function record(WebhookRequest $request, string $provider, string $topic): WebhookLog
    {
        $payload = $request->payload();

        return WebhookLog::create([
            'provider' => $provider,
            'topic' => $topic,
            'event_id' => $this->eventId($payload, $provider),
            'headers' => $request->headers->all(),
            'payload' => $payload,
            'status' => 'received',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventId(array $payload, string $provider): string
    {
        $eventId = data_get($payload, 'id') ?: data_get($payload, 'event_id');

        if (is_scalar($eventId)) {
            return (string) $eventId;
        }

        return uniqid($provider.'_', true);
    }
}
