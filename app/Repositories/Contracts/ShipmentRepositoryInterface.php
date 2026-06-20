<?php

namespace App\Repositories\Contracts;

use App\Models\Shipment;

interface ShipmentRepositoryInterface
{
    public function findForDetail(Shipment $shipment): Shipment;
}
