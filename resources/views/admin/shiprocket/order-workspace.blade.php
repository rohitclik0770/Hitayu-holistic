@extends('admin.layouts.app')

@section('page-title', 'Shiprocket Orders')
@section('page-subtitle', 'Paid Shopify orders and their complete shipment lifecycle.')

@section('page-actions')
    <a href="{{ route('erp.shiprocket.segment', 'overview') }}" class="btn btn-outline-primary">
        <i class="ti ti-chart-dots me-1"></i>Overview
    </a>
    <div class="dropdown">
        <button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" @disabled(! $configured)>
            <i class="ti ti-refresh me-1"></i>Sync Orders
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li>
                <form method="POST" action="{{ route('erp.shiprocket.sync-all') }}">
                    @csrf
                    <input type="hidden" name="mode" value="direct">
                    <button class="dropdown-item" type="submit">
                        <i class="ti ti-bolt me-2"></i>Sync now
                    </button>
                </form>
            </li>
            <li>
                <form method="POST" action="{{ route('erp.shiprocket.sync-all') }}">
                    @csrf
                    <input type="hidden" name="mode" value="queue">
                    <button class="dropdown-item" type="submit">
                        <i class="ti ti-clock-play me-2"></i>Queue sync
                    </button>
                </form>
            </li>
        </ul>
    </div>
@endsection

@section('content')
    @unless ($configured)
        <div class="alert alert-warning d-flex align-items-center" role="alert">
            <i class="ti ti-alert-triangle me-2"></i>
            <div>Add <code>SHIPROCKET_EMAIL</code> and <code>SHIPROCKET_PASSWORD</code> to enable live synchronization.</div>
        </div>
    @endunless

    <div class="card mb-3">
        <div class="card-body pb-0">
            <div class="row align-items-center g-3 mb-4">
                <div class="col-lg-3">
                    <div class="input-group">
                        <span class="input-group-text"><i class="ti ti-world"></i></span>
                        <select class="form-select" disabled>
                            <option>Domestic</option>
                        </select>
                    </div>
                </div>
                <div class="col-lg-6">
                    <form id="shiprocketTableFilters" class="input-group">
                        <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
                        <input type="search" name="keyword" class="form-control"
                            placeholder="Search AWB, Order ID, buyer mobile, email, SKU or shipment ID">
                        <button class="btn btn-outline-primary" type="submit">Search</button>
                    </form>
                </div>
                <div class="col-lg-3 text-lg-end">
                    <span class="badge bg-light text-dark">
                        <i class="ti ti-webhook me-1"></i>Webhook: {{ $webhookQueued ? 'Queued' : 'Direct' }}
                    </span>
                    @if ($webhookQueued)
                        <span class="badge bg-light text-dark">{{ $queueName }}</span>
                    @endif
                </div>
            </div>

            <ul class="nav nav-tabs flex-nowrap overflow-auto" role="tablist">
                @foreach ($tabs as $tab)
                    <li class="nav-item" role="presentation">
                        <a href="{{ $tab['url'] }}"
                            class="nav-link text-nowrap {{ $stage === $tab['key'] ? 'active' : '' }}">
                            {{ $tab['label'] }}
                            <span class="badge rounded-pill {{ $stage === $tab['key'] ? 'bg-primary' : 'bg-light text-dark' }} ms-1">
                                {{ number_format($tab['count']) }}
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('erp.shiprocket.segment', 'orders') }}" class="row g-2 align-items-end">
                <input type="hidden" name="stage" value="{{ $stage }}">
                <div class="col-xl-3 col-md-6">
                    <label for="shipmentDays" class="form-label">Order period</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="ti ti-calendar"></i></span>
                        <select id="shipmentDays" class="form-select" name="days" onchange="this.form.submit()">
                            @foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 60 => 'Last 60 days', 90 => 'Last 90 days', 365 => 'Last year'] as $value => $label)
                                <option value="{{ $value }}" @selected($days === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label for="shipmentStatus" class="form-label">Shipment status</label>
                    <select id="shipmentStatus" name="shipment_status" class="form-select" form="shiprocketTableFilters"
                        onchange="document.getElementById('shiprocketTableFilters').requestSubmit()">
                        <option value="">All statuses</option>
                        @foreach ($statusOptions as $statusOption)
                            <option value="{{ $statusOption['value'] }}">{{ $statusOption['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-6 text-xl-end">
                    <div class="text-muted mb-2">
                        {{ number_format(collect($tabs)->firstWhere('key', $stage)['count'] ?? 0) }}
                        orders for the selected period
                    </div>
                    <div class="small text-muted">
                        Paid Shopify orders are added automatically. Manual sync links Shiprocket orders and refreshes tracking.
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom">
            <div>
                <h5 class="card-title mb-1">{{ collect($tabs)->firstWhere('key', $stage)['label'] ?? 'Orders' }}</h5>
                <p class="text-muted small mb-0">Search by order number, AWB, shipment ID, customer, phone, email, product, or SKU.</p>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable table-hover align-middle mb-0"
                    data-yajra-url="{{ $dataTableUrl }}"
                    data-yajra-filter-form="#shiprocketTableFilters"
                    data-dt-hide-search="true"
                    data-dt-order-column="7"
                    data-dt-order-direction="desc">
                    <thead class="thead-light">
                        <tr>
                            <th data-column="DT_RowIndex" data-orderable="false" data-searchable="false" style="width: 65px;">#</th>
                            <th data-column="order_summary" data-name="order_id">Order</th>
                            <th data-column="customer_summary" data-orderable="false">Customer</th>
                            <th data-column="product_summary" data-orderable="false">Product</th>
                            <th data-column="package_summary" data-name="awb_code">Package</th>
                            <th data-column="payment_summary" data-orderable="false">Payment</th>
                            <th data-column="status_summary" data-name="current_status">Status</th>
                            <th data-column="sync_summary" data-name="last_synced_at">Last Sync</th>
                            <th data-column="actions" data-orderable="false" data-searchable="false" class="text-end no-sort">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
