<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Shipment;

class ShiprocketService
{
    public function createShipmentPlaceholder(Order $order): Shipment
    {
        return Shipment::firstOrCreate(
            ['order_id' => $order->id],
            [
                'current_status' => 'created',
                'current_shipping_status' => 'created',
            ]
        );
    }
}
