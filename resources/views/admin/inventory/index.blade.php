@extends('admin.layouts.app')

@section('page-title', 'Inventory')
@section('page-subtitle', '')

@section('page-actions')
    @include('admin.partials.channel-filter-action', [
        'action' => route('erp.inventory.index', $segment),
        'selectId' => 'inventoryChannelFilter',
        'selectedChannelId' => $selectedChannelId,
        'channelOptions' => $channelOptions,
        'hiddenFields' => [
            'search' => $filters['search'] ?? '',
            'status' => $filters['status'] ?? '',
        ],
    ])
    <form method="POST" action="{{ route('erp.inventory.sync-stock') }}">
        @csrf
        <button type="submit" class="btn btn-primary">
            <i class="ti ti-refresh me-1"></i>Sync Stock
        </button>
    </form>
@endsection

@section('content')
    @include('admin.partials.channel-dashboard-styles')

    <style>
        .inventory-status {
            min-width: 86px;
        }

        .inventory-product {
            min-width: 260px;
        }

        .inventory-mini-grid {
            display: grid;
            gap: 14px;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        }

        .inventory-mini-card {
            border: 1px solid rgba(15, 23, 42, .08);
            border-radius: 14px;
            padding: 16px;
            background: #fff;
        }
    </style>

    <div class="row g-4 mb-4">
        <div class="col-xl-5">
            <div class="card channel-hero h-100" style="--channel-start:#0f766e;--channel-end:#16a34a">
                <div class="card-body d-flex align-items-center gap-4">
                    <div class="channel-hero-icon"><i class="ti ti-building-warehouse"></i></div>
                    <div>
                        <p class="mb-1 opacity-75">Hitayu Inventory</p>
                        <h2 class="text-white mb-2">{{ number_format($stats['available']) }} ready to sell</h2>
                        <span>{{ number_format($stats['on_hand']) }} CRM stock &middot; {{ number_format($stats['reserved']) }} order hold</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="row g-3">
                @foreach ([
                    ['Products', 'products', 'ti ti-package'],
                    ['Variants', 'variants', 'ti ti-versions'],
                    ['Low Stock', 'low_stock', 'ti ti-alert-triangle'],
                    ['Out of Stock', 'out_of_stock', 'ti ti-alert-circle'],
                ] as [$label, $key, $icon])
                    <div class="col-6 col-lg-3">
                        <div class="card channel-stat h-100">
                            <div class="card-body">
                                <div class="channel-stat-icon"><i class="{{ $icon }}"></i></div>
                                <h3>{{ number_format($stats[$key]) }}</h3>
                                <span class="text-muted">{{ $label }}</span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    @if ($segment === 'dashboard')
        <div class="row g-4 mb-4">
            <div class="col-xl-8">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                            <div>
                                <h5 class="mb-1">Inventory Health</h5>
                            </div>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'current-stock', 'channel_id' => $selectedChannelId]) }}" class="btn btn-sm btn-outline-primary">
                                <i class="ti ti-packages me-1"></i>Open Stock
                            </a>
                        </div>
                        <div class="inventory-mini-grid">
                            @foreach ([
                                ['Channel Stock', $stockRows->sum('channel_stock'), 'ti ti-building-store', 'primary'],
                                ['CRM Stock', $stats['on_hand'], 'ti ti-stack-2', 'success'],
                                ['Order Hold', $stats['reserved'], 'ti ti-lock', 'warning'],
                                ['Ready to Sell', $stats['available'], 'ti ti-circle-check', 'info'],
                            ] as [$label, $value, $icon, $color])
                                <div class="inventory-mini-card">
                                    <span class="avatar avatar-lg rounded-3 bg-{{ $color }} bg-opacity-10 text-{{ $color }} mb-3">
                                        <i class="{{ $icon }} fs-3"></i>
                                    </span>
                                    <h3 class="mb-1">{{ number_format($value) }}</h3>
                                    <span class="text-muted">{{ $label }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-4">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0">Stock Alerts</h5>
                            <span class="badge bg-warning-transparent text-warning">{{ number_format($stats['low_stock'] + $stats['out_of_stock']) }} alerts</span>
                        </div>
                        <div class="d-flex justify-content-between border-bottom py-3">
                            <span class="text-muted">Low Stock</span>
                            <strong>{{ number_format($stats['low_stock']) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between border-bottom py-3">
                            <span class="text-muted">Out of Stock</span>
                            <strong>{{ number_format($stats['out_of_stock']) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between py-3">
                            <span class="text-muted">Stock Lines</span>
                            <strong>{{ number_format($stats['variants']) }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-xl-12">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                            <h5 class="mb-0">Stock Attention</h5>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'current-stock', 'status' => 'low', 'channel_id' => $selectedChannelId]) }}">View low stock</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table channel-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Channel</th>
                                        <th class="text-end">Ready</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($stockRows->whereIn('stock_status', ['low', 'out'])->take(8) as $row)
                                        @php
                                            $statusClass = $row['stock_status'] === 'out' ? 'danger' : 'warning';
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="fw-semibold">{{ $row['product']?->name ?? $row['variant']->name ?? 'Product' }}</div>
                                                <div class="text-muted small">{{ $row['sku'] ?: '-' }}</div>
                                            </td>
                                            <td>{{ $row['channel']?->displayName() ?? 'Unassigned' }}</td>
                                            <td class="text-end fw-semibold">{{ number_format($row['available_to_promise']) }}</td>
                                            <td><span class="badge bg-{{ $statusClass }}">{{ str($row['stock_status'])->title() }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">No stock alerts right now.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($segment === 'current-stock')
        <div class="card channel-panel mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('erp.inventory.index', 'current-stock') }}" class="row g-2 align-items-end">
                    <div class="col-lg-5 col-md-6">
                        <label class="form-label">Search</label>
                        <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Product, variant or SKU">
                        @if ($selectedChannelId)
                            <input type="hidden" name="channel_id" value="{{ $selectedChannelId }}">
                        @endif
                    </div>
                    <div class="col-lg-3 col-md-4">
                        <label class="form-label">Stock Status</label>
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="healthy" @selected($filters['status'] === 'healthy')>Healthy</option>
                            <option value="low" @selected($filters['status'] === 'low')>Low Stock</option>
                            <option value="out" @selected($filters['status'] === 'out')>Out of Stock</option>
                        </select>
                    </div>
                    <div class="col-lg-4 col-md-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="ti ti-search me-1"></i>Search
                        </button>
                        <a href="{{ route('erp.inventory.index', ['segment' => 'current-stock', 'channel_id' => $selectedChannelId]) }}" class="btn btn-light">
                            <i class="ti ti-refresh me-1"></i>Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card channel-panel">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">Hitayu Current Stock</h5>
                    <span class="badge bg-primary-transparent text-primary">{{ number_format($stockRows->count()) }} stock lines</span>
                </div>
                <div class="table-responsive">
                    <table class="table channel-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="inventory-product">Product</th>
                                <th>Channel</th>
                                <th>SKU</th>
                                <th class="text-end">Channel Stock</th>
                                <th class="text-end">CRM Stock</th>
                                <th class="text-end">Order Hold</th>
                                <th class="text-end">Ready to Sell</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($stockRows as $row)
                                @php
                                    $statusClass = match ($row['stock_status']) {
                                        'healthy' => 'success',
                                        'low' => 'warning',
                                        'out' => 'danger',
                                        default => 'secondary',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $row['product']?->name ?? $row['variant']->name ?? 'Product' }}</div>
                                        <div class="text-muted small">{{ $row['variant']->name ?: 'Default variant' }}</div>
                                    </td>
                                    <td>{{ $row['channel']?->displayName() ?? 'Unassigned' }}</td>
                                    <td>{{ $row['sku'] ?: '-' }}</td>
                                    <td class="text-end">{{ number_format($row['channel_stock']) }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($row['on_hand']) }}</td>
                                    <td class="text-end">{{ number_format($row['reserved']) }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($row['available_to_promise']) }}</td>
                                    <td>
                                        <span class="badge bg-{{ $statusClass }} inventory-status">
                                            {{ str($row['stock_status'])->replace('_', ' ')->title() }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No Hitayu products are available for inventory yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

@endsection
