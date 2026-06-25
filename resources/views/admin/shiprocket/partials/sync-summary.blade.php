<div class="small {{ $shipment->sync_error ? 'text-danger' : 'text-muted' }}">
    {{ $shipment->sync_error ? 'Last sync failed' : ($shipment->last_synced_at?->diffForHumans() ?? 'Not synced yet') }}
</div>
@if ($shipment->sync_error)
    <div class="small text-muted" title="{{ $shipment->sync_error }}">{{ str($shipment->sync_error)->limit(45) }}</div>
@endif
