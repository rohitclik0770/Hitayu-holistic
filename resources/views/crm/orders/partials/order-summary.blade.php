<div class="fw-semibold">{{ $order->order_number }}</div>
@if ((float) data_get($order->raw_payload, 'refund_due_amount', 0) > 0)
    <span class="badge bg-danger-transparent text-danger">Refund due Rs. {{ number_format((float) data_get($order->raw_payload, 'refund_due_amount'), 2) }}</span>
@endif
@if ($order->channel)
    <div class="text-muted small">{{ $order->channel->displayName() }}</div>
@endif
<div class="text-muted small">{{ $order->shopify_order_id ? 'Shopify #'.$order->shopify_order_id : ($order->source_reference ?: '-') }}</div>
