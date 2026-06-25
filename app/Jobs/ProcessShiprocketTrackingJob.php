<?php

namespace App\Jobs;

use App\Services\ShiprocketTrackingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessShiprocketTrackingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public array $payload) {}

    public function handle(ShiprocketTrackingService $service): void
    {
        $service->recordMovement($this->payload);
    }
}
