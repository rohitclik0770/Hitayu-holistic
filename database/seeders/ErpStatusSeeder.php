<?php

namespace Database\Seeders;

use App\Models\StatusMaster;
use Illuminate\Database\Seeder;

class ErpStatusSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->statuses() as $sort_order => [$module, $code, $label, $color]) {
            StatusMaster::updateOrCreate(
                ['module' => $module, 'code' => $code],
                [
                    'label' => $label,
                    'sort_order' => $sort_order + 1,
                    'color' => $color,
                    'is_system' => true,
                    'is_active' => true,
                ]
            );
        }
    }

    /**
     * @return list<array{string, string, string, string}>
     */
    private function statuses(): array
    {
        return [
            ['order', 'draft', 'Draft', 'secondary'],
            ['order', 'new', 'New', 'primary'],
            ['order', 'confirmed', 'Confirmed', 'info'],
            ['order', 'paid', 'Paid', 'success'],
            ['order', 'unpaid', 'Unpaid', 'warning'],
            ['order', 'assigned', 'Assigned', 'info'],
            ['order', 'followup', 'Followup', 'warning'],
            ['order', 'converted', 'Converted', 'success'],
            ['order', 'rejected', 'Rejected', 'danger'],
            ['order', 'cancelled', 'Cancelled', 'danger'],
            ['order', 'packing_started', 'Packing Started', 'info'],
            ['order', 'packed', 'Packed', 'primary'],
            ['order', 'ready_to_dispatch', 'Ready To Dispatch', 'primary'],
            ['order', 'shipment_created', 'Shipment Created', 'info'],
            ['order', 'awb_generated', 'AWB Generated', 'info'],
            ['order', 'pickup_scheduled', 'Pickup Scheduled', 'info'],
            ['order', 'picked_up', 'Picked Up', 'info'],
            ['order', 'shipped', 'Shipped', 'primary'],
            ['order', 'in_transit', 'In Transit', 'primary'],
            ['order', 'out_for_delivery', 'Out For Delivery', 'warning'],
            ['order', 'delivered', 'Delivered', 'success'],
            ['order', 'undelivered', 'Undelivered', 'danger'],
            ['order', 'ndr', 'NDR', 'danger'],
            ['order', 'rto_initiated', 'RTO Initiated', 'danger'],
            ['order', 'rto_delivered', 'RTO Delivered', 'secondary'],
            ['order', 'closed', 'Closed', 'success'],
            ['call', 'converted', 'Converted', 'success'],
            ['call', 'rejected', 'Rejected', 'danger'],
            ['call', 'interested', 'Interested', 'success'],
            ['call', 'not_interested', 'Not Interested', 'warning'],
            ['call', 'call_back', 'Call Back', 'info'],
            ['call', 'busy', 'Busy', 'warning'],
            ['call', 'not_reachable', 'Not Reachable', 'danger'],
            ['call', 'switched_off', 'Switched Off', 'danger'],
            ['call', 'wrong_number', 'Wrong Number', 'danger'],
            ['call', 'followup', 'Followup', 'info'],
            ['payment', 'payu', 'PayU', 'primary'],
            ['payment', 'cod', 'COD', 'secondary'],
            ['payment', 'payment_link', 'Payment Link', 'info'],
            ['payment', 'manual_collection', 'Manual Collection', 'info'],
            ['payment', 'upi', 'UPI', 'success'],
            ['payment', 'bank_transfer', 'Bank Transfer', 'success'],
        ];
    }
}
