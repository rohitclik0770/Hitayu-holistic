@php($order = $shipment->order)
<a href="{{ $order ? route('orders.show', $order) : '#' }}" class="fw-semibold text-primary">
    {{ $order?->order_number ?? 'Order unavailable' }}
</a>
<div class="small text-muted">{{ $order?->ordered_at?->format('d M Y, h:i A') ?? '-' }}</div>
<div class="small">
    <i class="ti ti-brand-shopify text-success me-1"></i>{{ str($order?->source ?? 'CRM')->title() }}
</div>
@if ($order?->channel || $shipment->channel)
    <div class="small text-muted">{{ ($order?->channel ?: $shipment->channel)?->displayName() }}</div>
@endif
