<?php

namespace App\Services;

use App\Models\CallLog;
use App\Models\NotificationLog;

class ProviderStatusService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordNotificationStatus(string $channel, array $payload): void
    {
        NotificationLog::create([
            'channel' => $channel,
            'event' => 'provider_status',
            'status' => $this->stringValue(data_get($payload, 'status'), 'received'),
            'payload' => $payload,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordIvrCallStatus(array $payload): void
    {
        CallLog::create([
            'provider' => $this->stringValue(config('services.ivr.provider'), 'exotel'),
            'call_sid' => data_get($payload, 'CallSid') ?: data_get($payload, 'call_sid'),
            'direction' => data_get($payload, 'Direction', 'inbound'),
            'from_number' => data_get($payload, 'From'),
            'to_number' => data_get($payload, 'To'),
            'status' => data_get($payload, 'CallStatus') ?: data_get($payload, 'status'),
            'duration_seconds' => data_get($payload, 'CallDuration'),
            'recording_url' => data_get($payload, 'RecordingUrl'),
            'raw_payload' => $payload,
        ]);
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        if (is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }
}
