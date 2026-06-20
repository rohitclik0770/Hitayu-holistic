<?php

namespace App\Services;

use App\Models\Shipment;
use App\Repositories\Contracts\ShipmentRepositoryInterface;

class ShipmentReadService
{
    public function __construct(
        private readonly ShipmentRepositoryInterface $shipmentRepository,
    ) {}

    public function detail(Shipment $shipment): Shipment
    {
        return $this->shipmentRepository->findForDetail($shipment);
    }
}
