<?php

namespace App\Services;

use App\Jobs\ProcessShiprocketTrackingJob;
use App\Models\WebhookLog;
use Throwable;

class ShiprocketTrackingDispatchService
{
    public function dispatch(WebhookLog $webhookLog, ?bool $queued = null): string
    {
        if (! app(IntegrationSettingsService::class)->enabled('shiprocket', 'tracking_webhooks_enabled', false)) {
            $webhookLog->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shiprocket tracking webhooks are disabled.',
            ]);

            return 'disabled';
        }

        $queued ??= (bool) config('services.shiprocket.webhook_queue_enabled', true);

        if ($queued) {
            $webhookLog->update(['status' => 'queued']);

            ProcessShiprocketTrackingJob::dispatch($webhookLog->id)
                ->onQueue((string) config('services.shiprocket.queue', 'shiprocket'));

            return 'queued';
        }

        try {
            $webhookLog->update(['status' => 'processing']);
            app(ShiprocketTrackingService::class)->recordMovement(is_array($webhookLog->payload) ? $webhookLog->payload : [], true);
            $webhookLog->update([
                'status' => 'processed',
                'processed_at' => now(),
                'error_message' => null,
            ]);
        } catch (Throwable $exception) {
            $webhookLog->update([
                'status' => 'failed',
                'error_message' => str($exception->getMessage())->limit(1000),
            ]);

            throw $exception;
        }

        return 'processed';
    }
}
