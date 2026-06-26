@if ($shipment->pickup_scheduled_at)
    <div class="small"><span class="text-muted">Pickup:</span> {{ $shipment->pickup_scheduled_at->format('d M Y') }}</div>
@endif
@if ($shipment->expected_delivery_date)
    <div class="small"><span class="text-muted">EDD:</span> {{ $shipment->expected_delivery_date->format('d M Y') }}</div>
@endif
@if ($shipment->delivered_date)
    <div class="small text-success"><span class="text-muted">Delivered:</span> {{ $shipment->delivered_date->format('d M Y') }}</div>
@endif
@if ($shipment->rto_date)
    <div class="small text-danger"><span class="text-muted">RTO:</span> {{ $shipment->rto_date->format('d M Y') }}</div>
@endif
<div class="small {{ $shipment->sync_error ? 'text-danger' : 'text-muted' }} mt-1">
    {{ $shipment->sync_error ? 'Last sync failed' : ($shipment->last_synced_at?->diffForHumans() ?? 'Not synced yet') }}
</div>
@if ($shipment->sync_error)
    <div class="small text-muted" title="{{ $shipment->sync_error }}">{{ str($shipment->sync_error)->limit(45) }}</div>
@endif
