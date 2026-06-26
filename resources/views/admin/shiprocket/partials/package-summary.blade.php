@php
    $package = collect(data_get($shipment->raw_response, 'shipments', []))
        ->firstWhere('id', $shipment->shipment_id)
        ?: collect(data_get($shipment->raw_response, 'shipments', []))->first();
    $pickupId = $shipment->pickup_token
        ?: data_get($package, 'pickup_id')
        ?: data_get($package, 'pickup_token')
        ?: data_get($shipment->raw_response, 'pickup_id');
    $manifestId = data_get($package, 'manifest_id')
        ?: data_get($package, 'manifest')
        ?: data_get($shipment->raw_response, 'manifest_id');
@endphp
<div class="fw-semibold">{{ $shipment->courier_name ?? 'Courier pending' }}</div>
<div class="small">
    AWB:
    @if ($shipment->awb_code)
        <a href="{{ route('shipments.show', $shipment) }}" class="text-primary">{{ $shipment->awb_code }}</a>
    @else
        <span class="text-muted">Pending</span>
    @endif
</div>
<div class="small text-muted">Shipment: {{ $shipment->shipment_id ?? '-' }}</div>
@if ($pickupId)
    <div class="small text-muted">Pickup ID: {{ $pickupId }}</div>
@endif
@if ($manifestId)
    <div class="small text-muted">Manifest: {{ $manifestId }}</div>
@endif
<div class="small text-muted">Weight: {{ data_get($package, 'weight', '-') }} kg</div>
