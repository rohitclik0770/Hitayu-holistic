<?php

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Services\ActivityLogService;

class RecordOrderStatusActivity
{
    public function handle(OrderStatusChanged $event): void
    {
        app(ActivityLogService::class)->record(
            'status_changed',
            $event->order,
            $event->note,
            [
                'from_status' => $event->fromStatus,
                'to_status' => $event->toStatus,
                'meta' => $event->meta,
            ],
            $event->causerId,
        );
    }
}
