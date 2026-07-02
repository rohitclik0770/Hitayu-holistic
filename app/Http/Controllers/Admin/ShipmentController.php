<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\ShipmentReadService;
use Illuminate\View\View;

class ShipmentController extends Controller
{
    public function show(Shipment $shipment, ShipmentReadService $shipmentReadService): View
    {
        abort_unless(user_can('shipments.view'), 403);

        return view('crm.shipments.show', [
            'shipment' => $shipmentReadService->detail($shipment),
        ]);
    }
}
