@extends('admin.layouts.app')

@section('page-title', 'Shiprocket')
@section('page-subtitle', 'Domestic orders and shipment lifecycle.')

@section('page-actions')
    <a href="{{ route('erp.shiprocket.segment', 'overview') }}" class="btn btn-outline-primary">
        <i class="ti ti-chart-dots me-1"></i>Overview
    </a>
    <form method="POST" action="{{ route('erp.shiprocket.sync-all') }}">
        @csrf
        <button class="btn btn-primary" type="submit" @disabled(! $configured)>
            <i class="ti ti-refresh me-1"></i>Sync Orders
        </button>
    </form>
@endsection

@section('content')
    <style>
        .sr-orders-shell {
            border: 0;
            border-radius: 18px;
            box-shadow: 0 8px 24px rgba(30, 41, 59, .08);
        }
        .sr-stage-nav {
            gap: 38px;
            overflow-x: auto;
            white-space: nowrap;
        }
        .sr-stage-nav a {
            color: #73747b;
            padding: 4px 2px 18px;
            border-bottom: 3px solid transparent;
            font-weight: 600;
        }
        .sr-stage-nav a.active {
            color: var(--bs-primary);
            border-bottom-color: var(--bs-primary);
        }
        .sr-order-card {
            border: 1px solid #eceaf3;
            border-radius: 16px;
            transition: box-shadow .2s ease, border-color .2s ease;
        }
        .sr-order-card:hover {
            border-color: rgba(var(--bs-primary-rgb), .45);
            box-shadow: 0 8px 22px rgba(30, 41, 59, .08);
        }
        .sr-order-grid {
            display: grid;
            grid-template-columns: 1.2fr 1.15fr 1.15fr 1fr .8fr 1fr .8fr .8fr;
            gap: 20px;
            align-items: start;
        }
        .sr-column-label {
            color: #202126;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 8px;
            text-transform: uppercase;
        }
        .sr-order-grid p {
            margin-bottom: 4px;
        }
        @media (max-width: 1399px) {
            .sr-order-grid { grid-template-columns: repeat(4, 1fr); }
        }
        @media (max-width: 767px) {
            .sr-order-grid { grid-template-columns: 1fr; }
            .sr-stage-nav { gap: 22px; }
        }
    </style>

    @unless ($configured)
        <div class="alert alert-warning">
            Add <code>SHIPROCKET_EMAIL</code> and <code>SHIPROCKET_PASSWORD</code> to enable live API synchronization.
        </div>
    @endunless

    <div class="card sr-orders-shell">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-xl-row align-items-xl-center gap-3 mb-4">
                <select class="form-select" style="max-width: 180px" disabled>
                    <option>Domestic</option>
                </select>
                <form method="GET" action="{{ route('erp.shiprocket.segment', 'orders') }}" class="d-flex flex-grow-1 justify-content-center">
                    <input type="hidden" name="stage" value="{{ $stage }}">
                    <input type="hidden" name="days" value="{{ $days }}">
                    <div class="input-group" style="max-width: 620px">
                        <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
                        <input class="form-control" name="search" value="{{ $search }}"
                            placeholder="Search for AWB, Order ID, Buyer Mobile Number, Email or SKU">
                    </div>
                </form>
            </div>

            <div class="d-flex sr-stage-nav border-bottom mb-4">
                @foreach ($tabs as $tab)
                    <a href="{{ $tab['url'] }}" class="text-decoration-none {{ $stage === $tab['key'] ? 'active' : '' }}">
                        {{ $tab['label'] }}
                    </a>
                @endforeach
            </div>

            @if ($stage === 'new')
                <div class="btn-group mb-4" role="group">
                    <a href="{{ route('erp.shiprocket.segment', ['segment' => 'orders', 'stage' => 'new', 'days' => $days]) }}"
                        class="btn btn-sm btn-primary">New</a>
                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled>On Hold</button>
                </div>
            @endif

            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-3">
                <form method="GET" action="{{ route('erp.shiprocket.segment', 'orders') }}" class="d-flex gap-2">
                    <input type="hidden" name="stage" value="{{ $stage }}">
                    <input type="hidden" name="search" value="{{ $search }}">
                    <select class="form-select" name="days" onchange="this.form.submit()" style="min-width: 190px">
                        @foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 60 => 'Last 60 days', 90 => 'Last 90 days', 365 => 'Last year'] as $value => $label)
                            <option value="{{ $value }}" @selected($days === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-outline-secondary" type="submit"><i class="ti ti-filter me-1"></i>More Filters</button>
                </form>
                <span class="text-muted">{{ number_format($shipments->total()) }} orders for the selected period</span>
            </div>

            @forelse ($shipments as $shipment)
                @php
                    $order = $shipment->order;
                    $customer = $order?->customer;
                    $address = $order?->shippingAddress;
                    $item = $order?->items?->first();
                    $status = $shipment->current_status instanceof \BackedEnum ? $shipment->current_status->value : (string) $shipment->current_status;
                    $paymentGateway = strtolower((string) data_get($order?->raw_payload, 'gateway', ''));
                    $isCod = str_contains($paymentGateway, 'cod') || str_contains($paymentGateway, 'cash on delivery');
                    $paymentStatus = $order?->payment_status instanceof \BackedEnum
                        ? $order->payment_status->value
                        : (string) ($order?->payment_status ?? 'pending');
                    $package = collect(data_get($shipment->raw_response, 'shipments', []))->first();
                @endphp
                <div class="sr-order-card p-4 mb-3">
                    <div class="sr-order-grid">
                        <div>
                            <div class="sr-column-label">Order Details</div>
                            <a href="{{ route('orders.show', $order) }}" class="fw-bold">{{ $order?->order_number ?? '-' }}</a>
                            <p class="small text-muted">{{ $order?->ordered_at?->format('d M Y | h:i A') ?? '-' }}</p>
                            <p><i class="ti ti-brand-shopify text-success me-1"></i>{{ str($order?->source ?? 'CRM')->title() }}</p>
                        </div>
                        <div>
                            <div class="sr-column-label">Customer Details</div>
                            <p class="fw-semibold">{{ $customer?->name ?? 'Guest' }}</p>
                            <p>{{ $customer?->phone ?? '-' }}</p>
                            <p class="text-truncate" title="{{ $customer?->email }}">{{ $customer?->email ?? '-' }}</p>
                        </div>
                        <div>
                            <div class="sr-column-label">Product Details</div>
                            <p class="fw-semibold text-truncate" title="{{ $item?->name }}">{{ $item?->name ?? 'Product details unavailable' }}</p>
                            <p>SKU: {{ $item?->sku ?? '-' }}</p>
                            <p>QTY: {{ $item?->quantity ?? '-' }}</p>
                        </div>
                        <div>
                            <div class="sr-column-label">Package Details</div>
                            <p>Dead wt.: {{ data_get($package, 'weight', '-') }} Kg</p>
                            <p>{{ data_get($package, 'dimensions', 'Dimensions pending') }}</p>
                            <p class="small text-muted">AWB: {{ $shipment->awb_code ?? 'Pending' }}</p>
                        </div>
                        <div>
                            <div class="sr-column-label">Payment</div>
                            <p class="fw-semibold">{{ $order?->currency ?? 'INR' }} {{ number_format((float) ($order?->grand_total ?? 0), 2) }}</p>
                            <span class="badge {{ $isCod ? 'bg-warning-transparent text-warning' : 'bg-success-transparent text-success' }}">
                                {{ $isCod ? 'COD' : str($paymentStatus)->title() }}
                            </span>
                        </div>
                        <div>
                            <div class="sr-column-label">Pickup Address</div>
                            <p class="fw-semibold">{{ data_get($shipment->raw_response, 'pickup_location', config('services.shiprocket.pickup_location', 'Pending')) }}</p>
                            <p class="small text-muted">{{ $address?->city }} {{ $address?->pincode }}</p>
                        </div>
                        <div>
                            <div class="sr-column-label">Status</div>
                            <span class="badge bg-primary-transparent text-primary">
                                {{ str($shipment->current_shipping_status ?: $status)->replace('_', ' ')->title() }}
                            </span>
                            <p class="small text-muted mt-2">{{ $shipment->courier_name ?? 'Courier pending' }}</p>
                        </div>
                        <div class="text-lg-end">
                            <div class="sr-column-label">Action</div>
                            <a href="{{ route('shipments.show', $shipment) }}" class="btn btn-sm btn-primary mb-2">
                                {{ in_array($status, ['pending', 'created'], true) ? 'Ship Now' : 'Track' }}
                            </a>
                            @if ($shipment->awb_code)
                                <form method="POST" action="{{ route('erp.shiprocket.sync-shipment', $shipment) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-light" type="submit" @disabled(! $configured)>
                                        <i class="ti ti-refresh"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-5">
                    <i class="ti ti-package-off fs-1 d-block mb-2"></i>
                    No Shiprocket orders found in this stage.
                </div>
            @endforelse
        </div>
    </div>

    <div class="mt-3">{{ $shipments->links() }}</div>
@endsection
