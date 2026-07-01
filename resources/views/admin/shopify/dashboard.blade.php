@extends('admin.layouts.app')

@section('page-title', 'Shopify Orders')
@section('page-subtitle', '')

@section('page-actions')
    @include('admin.partials.channel-filter-action', [
        'action' => route('shopify.dashboard'),
        'selectId' => 'shopifyChannel',
        'selectedChannelId' => $selectedChannelId,
        'channelOptions' => $channelOptions,
    ])
@endsection
@section('content')
    @include('admin.partials.channel-dashboard-styles')

    <div class="row g-4 mb-4">
        <div class="col-xl-5">
            <div class="card channel-hero h-100" style="--channel-start:#4f46e5;--channel-end:#7c3aed">
                <div class="card-body d-flex align-items-center gap-4">
                    <div class="channel-hero-icon"><i class="ti ti-brand-shopify"></i></div>
                    <div>
                        <p class="mb-1 opacity-75">Shopify Revenue</p>
                        <h2 class="text-white mb-2">&#8377;{{ number_format($metrics['total_revenue'], 2) }}</h2>
                        <span>{{ number_format($metrics['total_orders']) }} orders received</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="row g-3">
                @foreach ([
                    ['Total Orders', 'total_orders', 'ti ti-shopping-cart'],
                    ['Paid Orders', 'paid_orders', 'ti ti-circle-check'],
                    ['Payment Pending', 'payment_pending', 'ti ti-clock'],
                    ['Abandoned', 'abandoned', 'ti ti-shopping-cart-x'],
                ] as [$label, $key, $icon])
                    <div class="col-6 col-lg-3">
                        <div class="card channel-stat h-100">
                            <div class="card-body">
                                <div class="channel-stat-icon"><i class="{{ $icon }}"></i></div>
                                <h3>{{ number_format($metrics[$key]) }}</h3>
                                <span class="text-muted">{{ $label }}</span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        @foreach ([
            ['Fulfilled', 'fulfilled', 'ti ti-package-export', 'success'],
            ['Cancelled', 'cancelled', 'ti ti-circle-x', 'danger'],
            ['Shopify Customers', 'customers', 'ti ti-users', 'info'],
            ['Synced Products', 'products', 'ti ti-package', 'primary'],
            ['Average Order Value', 'average_order_value', 'ti ti-currency-rupee', 'warning'],
            ['Webhook Failures', 'webhook_failures', 'ti ti-webhook-off', 'danger'],
        ] as [$label, $key, $icon, $color])
            <div class="col-md-6 col-xl-2">
                <div class="card channel-stat h-100">
                    <div class="card-body">
                        <div class="channel-stat-icon text-{{ $color }}"><i class="{{ $icon }}"></i></div>
                        @if ($key === 'average_order_value')
                            <h3>&#8377;{{ number_format($metrics[$key], 2) }}</h3>
                        @else
                            <h3>{{ number_format($metrics[$key]) }}</h3>
                        @endif
                        <span class="text-muted">{{ $label }}</span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card channel-panel">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">Recent Shopify Orders</h5>
                <a href="{{ route('orders', ['channel_id' => $selectedChannelId]) }}">View all</a>
            </div>
            <div class="table-responsive">
                <table class="table channel-table align-middle mb-0">
                    <thead><tr><th>Order</th><th>Customer</th><th>Channel</th><th>Placed</th><th>Payment</th><th>Fulfillment</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                        @forelse ($recentOrders as $order)
                            @php
                                $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : $order->payment_status;
                            @endphp
                            <tr>
                                <td><a class="fw-semibold" href="{{ route('orders.show', $order) }}">{{ $order->order_number }}</a></td>
                                <td>{{ $order->customer?->name ?? 'Guest' }}</td>
                                <td>{{ $order->channel?->displayName() ?? '-' }}</td>
                                <td>{{ $order->ordered_at?->format('d M Y, h:i A') ?? '-' }}</td>
                                <td><span class="badge bg-primary-transparent text-primary">{{ str($payment)->title() }}</span></td>
                                <td>{{ str($order->fulfillment_status ?: 'Unfulfilled')->replace('_', ' ')->title() }}</td>
                                <td class="text-end fw-semibold">{{ $order->currency }} {{ number_format((float) $order->grand_total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No Shopify orders synced yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
