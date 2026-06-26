<?php

namespace App\Services;

use App\Http\Requests\WebhookRequest;
use App\Models\WebhookLog;

class WebhookLogService
{
    public function record(WebhookRequest $request, string $provider, string $topic): WebhookLog
    {
        $payload = $request->payload();
        $eventId = $this->eventId($request, $payload, $provider);

        $attributes = [
            'headers' => $request->headers->all(),
            'payload' => $payload,
            'status' => 'received',
            'error_message' => null,
            'processed_at' => null,
        ];

        if ($eventId !== null) {
            return WebhookLog::updateOrCreate(
                ['provider' => $provider, 'topic' => $topic, 'event_id' => $eventId],
                $attributes
            );
        }

        return WebhookLog::create([
            'provider' => $provider,
            'topic' => $topic,
            'event_id' => uniqid($provider.'_', true),
        ] + $attributes);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventId(WebhookRequest $request, array $payload, string $provider): ?string
    {
        $eventId = $request->header('x-shiprocket-event-id')
            ?: $request->header('x-webhook-id')
            ?: data_get($payload, 'event_id')
            ?: data_get($payload, 'webhook_id')
            ?: data_get($payload, 'id');

        if (! is_scalar($eventId) || trim((string) $eventId) === '') {
            $eventId = $this->shipmentEventId($payload);
        }

        if (is_scalar($eventId)) {
            return (string) $eventId;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function shipmentEventId(array $payload): ?string
    {
        $parts = [
            data_get($payload, 'awb') ?: data_get($payload, 'awb_code') ?: data_get($payload, 'awb_code_number'),
            data_get($payload, 'shipment_id'),
            data_get($payload, 'current_status') ?: data_get($payload, 'shipment_status') ?: data_get($payload, 'status'),
            data_get($payload, 'current_timestamp') ?: data_get($payload, 'event_time') ?: data_get($payload, 'scan_time') ?: data_get($payload, 'date'),
        ];

        $values = array_values(array_filter(array_map(
            fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '',
            $parts
        )));

        return $values === [] ? null : hash('sha256', implode('|', $values));
    }
}
