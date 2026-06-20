<?php

namespace App\Jobs;

use App\Services\ProviderStatusService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessNotificationStatusWebhookJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $channel,
        public readonly array $payload,
    ) {}

    public function handle(ProviderStatusService $providerStatusService): void
    {
        $providerStatusService->recordNotificationStatus($this->channel, $this->payload);
    }
}
