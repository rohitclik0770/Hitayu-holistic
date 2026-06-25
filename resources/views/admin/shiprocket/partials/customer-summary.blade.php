@php($customer = $shipment->order?->customer)
<div class="fw-semibold">{{ $customer?->name ?? 'Guest' }}</div>
<div class="small">{{ $customer?->phone ?? '-' }}</div>
<div class="small text-muted text-break">{{ $customer?->email ?? '-' }}</div>
