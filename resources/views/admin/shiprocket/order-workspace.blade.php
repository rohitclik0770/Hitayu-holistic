@extends('admin.layouts.app')

@section('page-title', 'Shiprocket Orders')
@section('page-subtitle', '')

@section('page-actions')
    @include('admin.partials.channel-filter-action', [
        'action' => route('erp.shiprocket.segment', 'orders'),
        'selectId' => 'shiprocketOrdersChannel',
        'selectedChannelId' => $selectedChannelId,
        'channelOptions' => $channelOptions,
        'hiddenFields' => [
            'stage' => $stage,
            'days' => $days,
        ],
    ])
    <a href="{{ route('erp.shiprocket.segment', 'overview') }}" class="btn btn-outline-primary">
        <i class="ti ti-chart-dots me-1"></i>Overview
    </a>
    @if (user_can('shipments.manage'))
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
    @endif
@endsection

@section('content')
    <style>
        .shiprocket-toolbar .input-group-text,
        .shiprocket-toolbar .form-control,
        .shiprocket-toolbar .form-select,
        .shiprocket-toolbar .btn {
            min-height: 44px;
        }

        .shiprocket-stage-nav {
            gap: .5rem;
            padding-bottom: .75rem;
        }

        .shiprocket-stage-nav .nav-link {
            border: 1px solid var(--bs-border-color);
            border-radius: .5rem;
            color: var(--bs-body-color);
            font-weight: 600;
            padding: .7rem 1rem;
            transition: all .15s ease-in-out;
        }

        .shiprocket-stage-nav .nav-link:hover {
            border-color: var(--bs-primary);
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), .08);
        }

        .shiprocket-stage-nav .nav-link.active {
            color: #fff;
            background: var(--bs-primary);
            border-color: var(--bs-primary);
            box-shadow: 0 .35rem .9rem rgba(var(--bs-primary-rgb), .18);
        }

        .shiprocket-stage-nav .badge {
            font-weight: 700;
            min-width: 1.8rem;
        }
    </style>

    @unless ($configured)
        <div class="alert alert-warning d-flex align-items-center" role="alert">
            <i class="ti ti-alert-triangle me-2"></i>
            <div>Add <code>SHIPROCKET_EMAIL</code> and <code>SHIPROCKET_PASSWORD</code> to enable live synchronization.</div>
        </div>
    @endunless

    <div class="card mb-3">
        <div class="card-body pb-2">
            <div class="row align-items-center g-3 mb-3 shiprocket-toolbar">
                <div class="col-xl-3 col-lg-4">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="ti ti-world"></i></span>
                        <select class="form-select" disabled>
                            <option>Domestic</option>
                        </select>
                    </div>
                </div>
                <div class="col-xl-6 col-lg-8">
                    <form id="shiprocketTableFilters" class="input-group">
                        <input type="hidden" name="channel_id" value="{{ $selectedChannelId }}">
                        <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
                        <input type="search" name="keyword" class="form-control"
                            placeholder="Search AWB, Order ID, buyer mobile, email, SKU or shipment ID">
                        <button class="btn btn-primary" type="submit">
                            <i class="ti ti-search me-1"></i>Search
                        </button>
                    </form>
                </div>
                <div class="col-xl-3 text-xl-end">
                    <span class="badge rounded-pill bg-light text-primary border px-3 py-2">
                        <i class="ti ti-webhook me-1"></i>Webhook: {{ $webhookQueued ? 'Queued' : 'Direct' }}
                    </span>
                    @if ($webhookQueued)
                        <span class="badge rounded-pill bg-light text-dark border px-3 py-2">{{ $queueName }}</span>
                    @endif
                </div>
            </div>

            <ul class="nav nav-pills flex-nowrap overflow-auto shiprocket-stage-nav" role="tablist">
                @foreach ($tabs as $tab)
                    <li class="nav-item" role="presentation">
                        <a href="{{ $tab['url'] }}"
                            class="nav-link text-nowrap {{ $stage === $tab['key'] ? 'active' : '' }}">
                            {{ $tab['label'] }}
                            <span class="badge rounded-pill {{ $stage === $tab['key'] ? 'bg-white text-primary' : 'bg-light text-dark' }} ms-2">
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
                @if ($selectedChannelId)
                    <input type="hidden" name="channel_id" value="{{ $selectedChannelId }}">
                @endif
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
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="ti ti-truck-delivery"></i></span>
                        <select id="shipmentStatus" name="shipment_status" class="form-select" form="shiprocketTableFilters"
                            onchange="document.getElementById('shiprocketTableFilters').requestSubmit()">
                            <option value="">All statuses</option>
                            @foreach ($statusOptions as $statusOption)
                                <option value="{{ $statusOption['value'] }}">{{ $statusOption['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-xl-3 text-xl-end">
                    <div class="text-muted mb-2">
                        {{ number_format(collect($tabs)->firstWhere('key', $stage)['count'] ?? 0) }}
                        orders for the selected period
                    </div>
                    {{-- <div class="small text-muted">
                        Paid Shopify orders are added automatically. Manual sync links Shiprocket orders and refreshes tracking.
                    </div> --}}
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom">
            <div>
                <h5 class="card-title mb-1">{{ collect($tabs)->firstWhere('key', $stage)['label'] ?? 'Orders' }}</h5>
                {{-- <p class="text-muted small mb-0">Search by order number, AWB, shipment ID, customer, phone, email, product, or SKU.</p> --}}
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
                            <th data-column="product_summary" data-orderable="false">Items</th>
                            <th data-column="package_summary" data-name="awb_code">Shipping Details</th>
                            <th data-column="payment_summary" data-orderable="false">Payment</th>
                            <th data-column="status_summary" data-name="current_status">Status</th>
                            <th data-column="sync_summary" data-name="last_synced_at">Lifecycle</th>
                            <th data-column="actions" data-orderable="false" data-searchable="false" class="text-end no-sort">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
