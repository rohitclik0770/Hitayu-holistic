<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Services\ShiprocketService;

class CancelShiprocketOrderOnOrderCancelled
{
    public function handle(OrderStatusChanged $event): void
    {
        if ($event->toStatus !== OrderStatus::Cancelled->value) {
            return;
        }

        if (array_key_exists('shiprocket_status', $event->meta) || array_key_exists('shiprocket_status_id', $event->meta)) {
            return;
        }

        app(ShiprocketService::class)->cancelOrderShipment($event->order->refresh(), $event->note);
    }
}
