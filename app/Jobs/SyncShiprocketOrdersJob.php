<?php

namespace App\Jobs;

use App\Services\ShiprocketSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncShiprocketOrdersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $limit) {}

    public function handle(ShiprocketSyncService $service): void
    {
        $service->syncAll($this->limit, forceTracking: true);
    }
}
