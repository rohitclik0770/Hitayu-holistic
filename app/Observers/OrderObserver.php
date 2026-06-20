<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\ActivityLogService;

class OrderObserver
{
    public function created(Order $order): void
    {
        app(ActivityLogService::class)->record('created', $order, 'Order created.');
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            return;
        }

        app(ActivityLogService::class)->record('updated', $order, 'Order updated.', [
            'changed' => array_keys($order->getChanges()),
        ]);
    }
}
