@extends('admin.layouts.app')

@section('page-title', 'Customers')
@section('page-subtitle', 'Shopify customers, contact details, addresses and order history.')

@section('page-actions')
    <a href="{{ route('settings.integrations') }}" class="btn btn-outline-primary">
        <i class="ti ti-plug-connected me-1"></i>Integration Settings
    </a>
@endsection

@section('content')
    <div class="row">
        <x-admin.stat-card label="Customers" :value="$stats['total_customers']" icon="ti ti-users" color="primary" />
        <x-admin.stat-card label="Shopify" :value="$stats['shopify_customers']" icon="ti ti-brand-shopify" color="success" />
        <x-admin.stat-card label="With Orders" :value="$stats['with_orders']" icon="ti ti-shopping-cart" color="info" />
        <x-admin.stat-card label="With Phone" :value="$stats['with_phone']" icon="ti ti-phone" color="warning" />
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('customers') }}" class="row g-2 align-items-end">
                <div class="col-lg-5 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Name, email, phone, Shopify ID, order">
                </div>
                <div class="col-lg-4 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-search me-1"></i>Search
                    </button>
                    <a href="{{ route('customers') }}" class="btn btn-light">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable align-middle" data-dt-order-column="7" data-dt-order-direction="desc">
                    <thead class="thead-light">
                        <tr>
                            <th style="width: 70px;">S.No</th>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Shopify ID</th>
                            <th>Orders</th>
                            <th>Last Order</th>
                            <th>Address</th>
                            <th>Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customers as $customer)
                            @php
                                $address = $customer->addresses->first();
                                $lastOrder = $customer->orders->first();
                                $addressLine = collect([$address?->address1, $address?->address2, $address?->city, $address?->state, $address?->pincode])
                                    ->filter()
                                    ->join(', ');
                            @endphp
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>
                                    <a href="{{ route('customers.show', $customer) }}" class="fw-semibold">{{ $customer->name ?: 'Customer' }}</a>
                                    <div class="text-muted small">{{ collect($customer->tags ?? [])->take(3)->join(', ') ?: '-' }}</div>
                                </td>
                                <td>
                                    <div>{{ $customer->phone ?: '-' }}</div>
                                    <div class="text-muted small">{{ $customer->email ?: '-' }}</div>
                                </td>
                                <td><span class="text-muted">{{ $customer->shopify_customer_id ?: '-' }}</span></td>
                                <td>{{ $customer->orders_count }}</td>
                                <td>
                                    @if ($lastOrder)
                                        <a href="{{ route('orders.show', $lastOrder) }}" class="fw-semibold">{{ $lastOrder->order_number }}</a>
                                        <div class="text-muted small">{{ $lastOrder->ordered_at?->format('d M Y') ?? '-' }}</div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td style="min-width: 220px;">{{ $addressLine ?: '-' }}</td>
                                <td data-order="{{ $customer->updated_at?->timestamp ?? 0 }}">{{ $customer->updated_at?->format('d M Y, h:i A') ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No customers available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
