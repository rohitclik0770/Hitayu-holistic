@php($item = $shipment->order?->items?->first())
<div class="fw-semibold">{{ str($item?->name ?? 'Product unavailable')->limit(45) }}</div>
<div class="small text-muted">SKU: {{ $item?->sku ?? '-' }}</div>
<div class="small text-muted">
    Qty: {{ $item?->quantity ?? '-' }}
    @if (($shipment->order?->items?->count() ?? 0) > 1)
        · +{{ $shipment->order->items->count() - 1 }} more
    @endif
</div>
