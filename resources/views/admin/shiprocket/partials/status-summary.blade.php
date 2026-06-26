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
    $statusDate = match ($status) {
        'delivered' => $shipment->delivered_date,
        'rto', 'rto_delivered' => $shipment->rto_date,
        'pickup_scheduled', 'picked_up' => $shipment->pickup_scheduled_at,
        default => $shipment->current_status_at,
    };
@endphp
<span class="badge bg-{{ $badge }}">{{ str($label ?: 'pending')->replace('_', ' ')->title() }}</span>
@if ($statusDate)
    <div class="small text-muted mt-1">On {{ $statusDate->format('d M Y') }}</div>
@endif
@if ($shipment->shiprocket_status_id)
    <div class="small text-muted">SR status {{ $shipment->shiprocket_status_id }}</div>
@endif
@if (($shipment->tracking_events_count ?? 0) > 0)
    <div class="small text-muted">{{ $shipment->tracking_events_count }} tracking scans</div>
@endif
@if (($shipment->exceptions_count ?? 0) > 0)
    <div class="small text-danger">{{ $shipment->exceptions_count }} exception(s)</div>
@endif
