<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendNotificationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $notificationLogId) {}

    public function handle(NotificationService $service): void
    {
        $service->markSent(NotificationLog::findOrFail($this->notificationLogId), [
            'message' => 'Provider integration pending.',
        ]);
    }
}
