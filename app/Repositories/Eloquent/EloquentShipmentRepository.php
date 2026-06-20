<?php

namespace App\Repositories\Eloquent;

use App\Models\Shipment;
use App\Repositories\Contracts\ShipmentRepositoryInterface;

class EloquentShipmentRepository implements ShipmentRepositoryInterface
{
    public function findForDetail(Shipment $shipment): Shipment
    {
        return $shipment->load([
            'order.customer',
            'trackingEvents',
            'exceptions',
        ]);
    }
}
