<div class="fw-semibold">{{ $order->order_number }}</div>
<div class="text-muted small">{{ $order->shopify_order_id ? 'Shopify #'.$order->shopify_order_id : ($order->source_reference ?: '-') }}</div>
