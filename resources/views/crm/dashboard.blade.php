@extends('layout.main')

@section('main-section')
    @push('title')
        <title>Hitayu CRM Dashboard</title>
    @endpush

    <div class="page-wrapper">
        <div class="content">
            <x-crm.page-header
                title="Dashboard"
                subtitle="Shopify orders, verification, Shiprocket movement tracking and webhook health."
            >
                <x-slot:actions>
                    {{-- <a href="{{ route('settings.integrations') }}" class="btn btn-primary d-inline-flex align-items-center gap-1">
                        <i class="ti ti-settings"></i> Integration Settings
                    </a> --}}
                </x-slot:actions>
            </x-crm.page-header>

            <div class="row g-3 mb-4">
                @foreach ([
                    ['label' => 'Orders Today', 'value' => $metrics['orders_today'], 'icon' => 'ti ti-shopping-cart', 'class' => 'primary'],
                    ['label' => 'Pending Verification', 'value' => $metrics['pending_verification'], 'icon' => 'ti ti-user-check', 'class' => 'warning'],
                    ['label' => 'Ready To Ship', 'value' => $metrics['ready_to_ship'], 'icon' => 'ti ti-package-export', 'class' => 'info'],
                    ['label' => 'Delivered', 'value' => $metrics['delivered'], 'icon' => 'ti ti-circle-check', 'class' => 'success'],
                    ['label' => 'Revenue', 'value' => 'Rs. '.number_format($metrics['revenue'], 2), 'icon' => 'ti ti-currency-rupee', 'class' => 'success'],
                    ['label' => 'Failed Webhooks', 'value' => $metrics['failed_webhooks'], 'icon' => 'ti ti-webhook', 'class' => 'danger'],
                    ['label' => 'Shiprocket Exceptions', 'value' => $metrics['shiprocket_exceptions'], 'icon' => 'ti ti-alert-triangle', 'class' => 'danger'],
                    ['label' => 'Payment Failures', 'value' => $metrics['payment_failures'], 'icon' => 'ti ti-credit-card-off', 'class' => 'danger'],
                ] as $metric)
                    <div class="col-xl-3 col-md-6">
                        <div class="card mb-0">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-muted mb-1">{{ $metric['label'] }}</p>
                                    <h4 class="mb-0">{{ $metric['value'] }}</h4>
                                </div>
                                <span class="avatar avatar-lg bg-{{ $metric['class'] }}-transparent text-{{ $metric['class'] }}">
                                    <i class="{{ $metric['icon'] }} fs-24"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="row g-3">
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <h5 class="mb-0">Recent Orders</h5>
                            <a href="{{ route('orders') }}" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Order</th>
                                            <th>Customer</th>
                                            <th>Status</th>
                                            <th>Payment</th>
                                            <th>Total</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($recentOrders as $order)
                                            @php
                                                $status = $order->status instanceof \BackedEnum ? $order->status->value : $order->status;
                                                $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : $order->payment_status;
                                            @endphp
                                            <tr>
                                                <td>{{ $order->order_number }}</td>
                                                <td>{{ $order->customer?->name ?? 'Guest' }}</td>
                                                <td><span class="badge bg-light text-dark">{{ str($status)->replace('_', ' ')->title() }}</span></td>
                                                <td><span class="badge bg-success-transparent text-success">{{ str($payment)->title() }}</span></td>
                                                <td>Rs. {{ number_format($order->grand_total, 2) }}</td>
                                                <td class="text-end"><a href="{{ route('orders.show', $order) }}" class="btn btn-sm btn-outline-secondary">Open</a></td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="text-center text-muted py-4">No Shopify orders imported yet.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Operations Watchlist</h5></div>
                        <div class="card-body">
                            <h6 class="mb-3">Failed Webhooks</h6>
                            @forelse ($failedWebhooks as $webhook)
                                <div class="border-bottom pb-2 mb-2">
                                    <strong>{{ ucfirst($webhook->provider) }}</strong> / {{ $webhook->topic }}
                                    <div class="text-muted small">{{ $webhook->error_message ?? $webhook->status }}</div>
                                </div>
                            @empty
                                <p class="text-muted">No failed webhooks.</p>
                            @endforelse

                            <h6 class="mb-3 mt-4">Shipment Exceptions</h6>
                            @forelse ($exceptions as $exception)
                                <div class="border-bottom pb-2 mb-2">
                                    <strong>{{ strtoupper($exception->type) }}</strong>
                                    <div class="text-muted small">{{ $exception->reason ?? 'Awaiting resolution' }}</div>
                                </div>
                            @empty
                                <p class="text-muted mb-0">No open Shiprocket exceptions.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
