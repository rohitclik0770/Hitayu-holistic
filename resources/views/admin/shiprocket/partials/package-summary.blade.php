@php($package = collect(data_get($shipment->raw_response, 'shipments', []))->first())
<div class="fw-semibold">AWB: {{ $shipment->awb_code ?? 'Pending' }}</div>
<div class="small text-muted">Shipment: {{ $shipment->shipment_id ?? '-' }}</div>
<div class="small text-muted">Weight: {{ data_get($package, 'weight', '-') }} kg</div>
