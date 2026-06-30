@php
    $rawPayload = $order->raw_payload ?? [];
    $name = $order->customer?->name
        ?: $order->shippingAddress?->name
        ?: data_get($rawPayload, 'shipping_address.name')
        ?: data_get($rawPayload, 'billing_address.name')
        ?: trim((string) data_get($rawPayload, 'customer.first_name').' '.(string) data_get($rawPayload, 'customer.last_name'));
    $phone = $order->customer?->phone
        ?: $order->shippingAddress?->phone
        ?: data_get($rawPayload, 'shipping_address.phone')
        ?: data_get($rawPayload, 'billing_address.phone')
        ?: data_get($rawPayload, 'customer.phone')
        ?: data_get($rawPayload, 'phone');
    $email = $order->customer?->email
        ?: data_get($rawPayload, 'email')
        ?: data_get($rawPayload, 'customer.email');
@endphp

<div class="fw-semibold">{{ $name ?: 'Guest' }}</div>
<div class="text-muted small">{{ $phone ?: $email ?: '-' }}</div>
