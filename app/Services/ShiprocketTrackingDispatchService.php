<?php

namespace App\Services;

use App\Jobs\ProcessShiprocketTrackingJob;

class ShiprocketTrackingDispatchService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(array $payload, ?bool $queued = null): string
    {
        $queued ??= (bool) config('services.shiprocket.webhook_queue_enabled', true);

        if ($queued) {
            ProcessShiprocketTrackingJob::dispatch($payload)
                ->onQueue((string) config('services.shiprocket.queue', 'shiprocket'));

            return 'queued';
        }

        app(ShiprocketTrackingService::class)->recordMovement($payload);

        return 'processed';
    }
}
