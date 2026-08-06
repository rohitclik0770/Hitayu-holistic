@php
    $order = $shipment->order;
    $gateway = strtolower((string) data_get($order?->raw_payload, 'gateway', ''));
    $isCod = str_contains($gateway, 'cod') || str_contains($gateway, 'cash on delivery');
    $paymentStatus = $order?->payment_status instanceof \BackedEnum
        ? $order->payment_status->value
        : (string) ($order?->payment_status ?? 'pending');
@endphp
<div class="fw-semibold">{{ $order?->currency ?? 'INR' }} {{ number_format((float) ($order?->grand_total ?? 0), 2) }}</div>
<span class="badge {{ $isCod ? 'bg-warning text-dark' : 'bg-success' }}">
    {{ $isCod ? 'COD' : str($paymentStatus)->replace('_', ' ')->title() }}
</span>
@if ((float) data_get($order?->raw_payload, 'refund_due_amount', 0) > 0)
    <div class="small text-danger mt-1">Refund due Rs. {{ number_format((float) data_get($order?->raw_payload, 'refund_due_amount'), 2) }}</div>
@endif
