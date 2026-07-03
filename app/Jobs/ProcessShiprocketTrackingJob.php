<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use App\Services\IntegrationSettingsService;
use App\Services\ShiprocketTrackingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessShiprocketTrackingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public int $webhookLogId) {}

    public function handle(ShiprocketTrackingService $service): void
    {
        $webhookLog = WebhookLog::findOrFail($this->webhookLogId);

        if (! app(IntegrationSettingsService::class)->enabled('shiprocket', 'tracking_webhooks_enabled', false)) {
            $webhookLog->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shiprocket tracking webhooks are disabled.',
            ]);

            return;
        }

        try {
            $webhookLog->update(['status' => 'processing']);
            $service->recordMovement(is_array($webhookLog->payload) ? $webhookLog->payload : [], true);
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
    }
}
