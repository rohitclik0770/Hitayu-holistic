<div class="fw-semibold">{{ $order->customer?->name ?? 'Guest' }}</div>
<div class="text-muted small">{{ $order->customer?->phone ?: $order->customer?->email ?: '-' }}</div>
