@php
    $status = $shipment->current_status instanceof \BackedEnum
        ? $shipment->current_status->value
        : (string) $shipment->current_status;
    $label = $shipment->current_shipping_status ?: $status;
    $badge = match ($status) {
        'delivered' => 'success',
        'ndr', 'undelivered', 'exception', 'rto', 'rto_delivered', 'cancelled' => 'danger',
        'in_transit', 'out_for_delivery', 'picked_up' => 'info',
        'awb_assigned', 'pickup_scheduled' => 'primary',
        default => 'warning',
    };
@endphp
<span class="badge bg-{{ $badge }}">{{ str($label ?: 'pending')->replace('_', ' ')->title() }}</span>
<div class="small text-muted mt-1">{{ $shipment->courier_name ?? 'Courier pending' }}</div>
