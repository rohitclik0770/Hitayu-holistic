<?php

namespace App\Services;

use App\Models\IvrAgentProfile;
use App\Models\SupportStaff;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class IvrWebhookPayloadParser
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function normalize(array $payload): array
    {
        $virtualNumber = $this->stringFrom($payload, ['VMN', 'vmn', 'To', 'to', 'virtual_number']);
        $executiveNumber = $this->stringFrom($payload, ['EXENO', 'exeno', 'executive_number']);
        $customerNumber = $this->customerNumberFromPayload($payload, $virtualNumber);
        $startedAt = $this->dateFrom($this->stringFrom($payload, ['Time', 'START', 'start', 'CallStartTime', 'started_at']));

        return [
            'customer_number' => $this->normalizePhone($customerNumber),
            'virtual_number' => $this->normalizePhone($virtualNumber),
            'executive_number' => $this->normalizePhone($executiveNumber),
            'started_at' => $startedAt,
            'ended_at' => $this->dateFrom($this->stringFrom($payload, ['END', 'end', 'CallEndTime', 'ended_at'])),
            'duration_seconds' => $this->intFrom($this->stringFrom($payload, ['DURATION', 'duration', 'CallDuration'])),
            'call_reference' => $this->stringFrom($payload, ['RFN', 'rfn', 'CallSid', 'call_sid', 'reference']),
            'status' => $this->normalizeStatus($this->stringFrom($payload, ['STAT', 'stat', 'CallStatus', 'status'])),
            'recording_file' => $this->recordingUrlFrom($this->stringFrom($payload, ['REC', 'rec', 'RecordingUrl', 'recording_url'])),
        ];
    }

    public function normalizePhone(?string $value): ?string
    {
        $digits = $this->phoneDigits($value);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 10) {
            return '+91'.$digits;
        }

        return '+'.$digits;
    }

    public function phoneDigits(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    /**
     * The provider's REC field only carries the recording file name, not a full
     * URL, so it must be prefixed with the provider's recording base URL to be
     * playable/downloadable. Values that already look like a full URL (e.g. from
     * providers that do send an absolute RecordingUrl) are passed through as-is.
     */
    private function recordingUrlFrom(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (Str::startsWith($value, ['http://', 'https://'])) {
            return $value;
        }

        return rtrim((string) config('services.ivr.recording_base_url'), '/').'/'.ltrim($value, '/');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function customerNumberFromPayload(array $payload, ?string $virtualNumber): ?string
    {
        foreach ([
            'CNUM',
            'cnum',
            'caller_number',
            'CallerNumber',
            'caller',
            'Caller',
            'from_number',
            'customer_number',
            'customer_mobile',
            'mobileno',
            'From',
            'from',
            'CLI',
            'cli',
            'ANI',
            'ani',
        ] as $key) {
            $candidate = $this->stringFrom($payload, [$key]);

            if ($candidate !== null && ! $this->isKnownIvrNumber($candidate, $virtualNumber)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isKnownIvrNumber(?string $value, ?string $virtualNumber = null): bool
    {
        $digits = $this->phoneDigits($value);

        if ($digits === '') {
            return false;
        }

        $knownNumbers = array_filter([
            $virtualNumber,
            ...IvrAgentProfile::query()
                ->get(['executive_number', 'virtual_number'])
                ->flatMap(fn (IvrAgentProfile $profile): array => [$profile->executive_number, $profile->virtual_number])
                ->all(),
            ...SupportStaff::query()
                ->pluck('ivr_number')
                ->all(),
        ]);

        foreach ($knownNumbers as $knownNumber) {
            if ($this->phoneDigits($knownNumber) === $digits) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function stringFrom(array $payload, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = data_get($payload, $key);

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
    }

    private function dateFrom(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function intFrom(?string $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * The IVR provider sends STAT in inconsistent casing/spelling (e.g. "ANSWERED",
     * "NOANSWER"). Every status-based filter in the CRM (queue, missed, answered,
     * history) compares against fixed lowercase, hyphenated values, so the raw
     * value must be normalized to that vocabulary at intake time.
     */
    private function normalizeStatus(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = Str::of($value)->trim()->lower()->replace(['_', ' '], '-')->toString();

        return match ($normalized) {
            'noanswer', 'not-answered', 'not-answer', 'no-answer' => 'no-answer',
            'answer', 'success' => 'answered',
            default => $normalized,
        };
    }
}
