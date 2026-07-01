@php
    $status = $shipment->current_status instanceof \App\Enums\ShipmentStatus
        ? $shipment->current_status
        : \App\Enums\ShipmentStatus::tryFrom((string) $shipment->current_status);
    $statusValue = $status?->value ?: (string) $shipment->current_status;
    $label = $shipment->current_shipping_status ?: $status?->shiprocketLabel() ?: $statusValue;
    $badge = $status?->badgeClass() ?: 'warning';
    $statusDate = match ($status) {
        \App\Enums\ShipmentStatus::Delivered => $shipment->delivered_date,
        \App\Enums\ShipmentStatus::Rto, \App\Enums\ShipmentStatus::RtoInTransit, \App\Enums\ShipmentStatus::RtoDelivered => $shipment->rto_date,
        \App\Enums\ShipmentStatus::ManifestGenerated,
        \App\Enums\ShipmentStatus::PickupQueued,
        \App\Enums\ShipmentStatus::PickupScheduled,
        \App\Enums\ShipmentStatus::PickupException,
        \App\Enums\ShipmentStatus::PickedUp => $shipment->pickup_scheduled_at,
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
