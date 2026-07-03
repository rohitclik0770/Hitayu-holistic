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
            'source_channel' => $filters['source_channel'] ?? '',
        ],
    ])
    @if ($segment === 'current-stock')
        <a href="#crmStockLaunch" class="btn btn-primary">
            <i class="ti ti-database-plus me-1"></i>Set CRM Launch Stock
        </a>
    @endif
    @if ($segment === 'warehouses')
        <form method="POST" action="{{ route('erp.inventory.sync-warehouses') }}">
            @csrf
            @if ($selectedChannelId)
                <input type="hidden" name="channel_id" value="{{ $selectedChannelId }}">
            @endif
            <button type="submit" class="btn btn-outline-primary">
                <i class="ti ti-building-warehouse me-1"></i>Sync Warehouses
            </button>
        </form>
    @endif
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

        .inventory-activity-note {
            max-width: 360px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .inventory-overview {
            border: 1px solid rgba(15, 23, 42, .08);
            border-radius: 8px;
            background: #fff;
        }

        .inventory-overview-main {
            border-radius: 8px;
            padding: 22px;
            color: #fff;
            background: linear-gradient(135deg, #0f766e, #16a34a);
        }

        .inventory-overview-main .avatar {
            background: rgba(255, 255, 255, .18);
            color: #fff;
        }

        .inventory-kpi-row {
            display: grid;
            gap: 12px;
            grid-template-columns: repeat(auto-fit, minmax(155px, 1fr));
        }

        .inventory-kpi {
            border: 1px solid rgba(15, 23, 42, .08);
            border-radius: 8px;
            padding: 14px;
            background: #fff;
        }

        .inventory-kpi span {
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
        }

        .inventory-kpi h4 {
            margin: 6px 0 0;
            color: #0f172a;
            font-size: 24px;
        }

        .inventory-action-list a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 0;
            border-bottom: 1px solid rgba(15, 23, 42, .08);
            color: #0f172a;
            font-weight: 600;
        }

        .inventory-action-list a:last-child {
            border-bottom: 0;
        }
    </style>

    @if ($segment === 'dashboard')
        @php
            $warehouseStock = (int) $warehouseRows->sum(fn ($warehouse) => $warehouse->stocks->sum('quantity'));
            $alertCount = $stats['low_stock'] + $stats['out_of_stock'];
        @endphp

        <div class="row g-4 mb-4">
            <div class="col-xl-8">
                <div class="inventory-overview p-3 h-100">
                    <div class="inventory-overview-main mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="avatar avatar-xl rounded-3"><i class="ti ti-building-warehouse fs-2"></i></span>
                            <div>
                                <p class="mb-1 opacity-75">Hitayu Inventory Control</p>
                                <h2 class="text-white mb-1">{{ number_format($stats['available']) }} ready to sell</h2>
                                {{-- <span>{{ number_format($warehouseStock) }} warehouse stock &middot; {{ number_format($stats['reserved']) }} order hold</span> --}}
                            </div>
                        </div>
                    </div>
                    <div class="inventory-kpi-row">
                        <div class="inventory-kpi">
                            <span>Products / Variants</span>
                            <h4>{{ number_format($stats['products']) }} / {{ number_format($stats['variants']) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>Warehouses</span>
                            <h4>{{ number_format($warehouseRows->count()) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>CRM Stock</span>
                            <h4>{{ number_format($stats['on_hand']) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>Alerts</span>
                            <h4>{{ number_format($alertCount) }}</h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-4">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <h5 class="mb-3">Inventory Actions</h5>
                        <div class="inventory-action-list">
                            <a href="{{ route('erp.inventory.index', ['segment' => 'current-stock', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-packages me-2 text-primary"></i>Current Stock</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'warehouses', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-building-warehouse me-2 text-success"></i>Warehouses</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'stock-activity', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-history me-2 text-info"></i>Stock Activity</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-xl-7">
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
            <div class="col-xl-5">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                            <h5 class="mb-0">Stock Activity</h5>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'stock-activity', 'channel_id' => $selectedChannelId]) }}">View all</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table channel-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Activity</th>
                                        <th class="text-end">Qty</th>
                                        <th>Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($stockLedgerRows->take(8) as $ledger)
                                        @php
                                            $movementClass = $ledger->movement_type === 'credit' ? 'success' : 'danger';
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="fw-semibold">{{ $ledger->product_name }}</div>
                                                <div class="text-muted small inventory-activity-note">{{ $ledger->note ?: $ledger->source_channel }}</div>
                                            </td>
                                            <td class="text-end">
                                                <span class="badge bg-{{ $movementClass }}-transparent text-{{ $movementClass }}">
                                                    {{ $ledger->movement_type === 'credit' ? '+' : '-' }}{{ number_format($ledger->quantity_changed) }}
                                                </span>
                                            </td>
                                            <td class="small text-muted">{{ $ledger->created_at?->format('d M, h:i A') }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="text-center text-muted py-4">No stock activity yet.</td>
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
        <div id="crmStockLaunch" class="card channel-panel mb-4">
            <div class="card-body">
                <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
                    <div>
                        <h5 class="mb-1">CRM Managed Stock</h5>
                        <p class="text-muted mb-0">Set available inventory for every active product variant from CRM and write each change into the stock ledger.</p>
                    </div>
                    <span class="badge bg-success-transparent text-success">IVR Ready</span>
                </div>
                <form method="POST" action="{{ route('erp.inventory.bootstrap-crm-stock') }}" class="row g-3 align-items-end mt-1">
                    @csrf
                    <div class="col-lg-3 col-md-4">
                        <label class="form-label">Availability Per Variant</label>
                        <input type="number" min="0" max="1000000" name="quantity" value="1000" class="form-control" required>
                    </div>
                    <div class="col-lg-6 col-md-8">
                        <label class="form-label">Ledger Source</label>
                        <input type="text" value="CRM Launch Stock - IVR order launch availability" class="form-control" disabled>
                    </div>
                    <div class="col-lg-3 col-md-12">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="ti ti-check me-1"></i>Apply to Active Products
                        </button>
                    </div>
                </form>
            </div>
        </div>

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
                                <th>Warehouses</th>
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
                                    <td>
                                        @forelse ($row['warehouses']->take(2) as $warehouseStock)
                                            <div class="small">
                                                {{ $warehouseStock->warehouse?->name ?? 'Warehouse' }}:
                                                <strong>{{ number_format($warehouseStock->quantity) }}</strong>
                                            </div>
                                        @empty
                                            <span class="text-muted small">No warehouse stock</span>
                                        @endforelse
                                        @if ($row['warehouses']->count() > 2)
                                            <div class="text-muted small">+ {{ $row['warehouses']->count() - 2 }} more</div>
                                        @endif
                                    </td>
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
                                    <td colspan="9" class="text-center text-muted py-4">No Hitayu products are available for inventory yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($segment === 'warehouses')
        <div class="card channel-panel">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <div>
                        <h5 class="mb-1">Warehouse Locations</h5>
                    </div>
                    <span class="badge bg-primary-transparent text-primary">{{ number_format($warehouseRows->count()) }} warehouse{{ $warehouseRows->count() === 1 ? '' : 's' }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table channel-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Warehouse</th>
                                <th>Channel</th>
                                <th>Shopify Location ID</th>
                                <th>Address</th>
                                <th class="text-end">Stock</th>
                                <th class="text-end">Stock Lines</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($warehouseRows as $warehouse)
                                @php
                                    $totalStock = (int) $warehouse->stocks->sum('quantity');
                                    $activeStockLines = $warehouse->stocks->where('quantity', '!=', 0)->count();
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $warehouse->name }}</div>
                                        <div class="text-muted small">{{ $warehouse->code }}</div>
                                    </td>
                                    <td>{{ $warehouse->channel?->displayName() ?? 'Unassigned' }}</td>
                                    <td>{{ $warehouse->shopify_location_id ?: '-' }}</td>
                                    <td>
                                        <div>{{ $warehouse->pickup_location ?: '-' }}</div>
                                        @if ($warehouse->pincode)
                                            <div class="text-muted small">{{ $warehouse->pincode }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold">{{ number_format($totalStock) }}</td>
                                    <td class="text-end">{{ number_format($activeStockLines) }}</td>
                                    <td>
                                        <span class="badge bg-{{ $warehouse->is_active ? 'success' : 'secondary' }}">
                                            {{ $warehouse->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No warehouses are available yet. Use Sync Warehouses to pull Shopify Admin locations.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($segment === 'stock-activity')
        <div class="card channel-panel mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('erp.inventory.index', 'stock-activity') }}" class="row g-2 align-items-end">
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label">Search</label>
                        <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Product, SKU or order reference">
                        @if ($selectedChannelId)
                            <input type="hidden" name="channel_id" value="{{ $selectedChannelId }}">
                        @endif
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label">Source Channel</label>
                        <select name="source_channel" class="form-select">
                            <option value="">All Sources</option>
                            @foreach ($stockLedgerSources as $source)
                                <option value="{{ $source }}" @selected($filters['source_channel'] === $source)>{{ $source }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-4 col-md-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="ti ti-search me-1"></i>Search
                        </button>
                        <a href="{{ route('erp.inventory.index', ['segment' => 'stock-activity', 'channel_id' => $selectedChannelId]) }}" class="btn btn-light">
                            <i class="ti ti-refresh me-1"></i>Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card channel-panel">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">Hitayu Stock Activity</h5>
                    <span class="badge bg-primary-transparent text-primary">{{ number_format($stockLedgerRows->count()) }} recent entries</span>
                </div>
                <div class="table-responsive">
                    <table class="table channel-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Product</th>
                                <th>SKU</th>
                                <th>Source</th>
                                <th>Warehouse</th>
                                <th>Reference</th>
                                <th class="text-end">Previous</th>
                                <th class="text-end">Changed</th>
                                <th class="text-end">Updated</th>
                                <th>Updated By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($stockLedgerRows as $ledger)
                                @php
                                    $movementClass = $ledger->movement_type === 'credit' ? 'success' : 'danger';
                                @endphp
                                <tr>
                                    <td>
                                        <div>{{ $ledger->created_at?->format('d M Y') }}</div>
                                        <div class="text-muted small">{{ $ledger->created_at?->format('h:i A') }}</div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">{{ $ledger->product_name }}</div>
                                        <div class="text-muted small inventory-activity-note">{{ $ledger->note ?: '-' }}</div>
                                    </td>
                                    <td>{{ $ledger->sku ?: '-' }}</td>
                                    <td>{{ $ledger->source_channel }}</td>
                                    <td>{{ $ledger->warehouse?->name ?? '-' }}</td>
                                    <td>
                                        @if ($ledger->order)
                                            <a href="{{ route('orders.show', $ledger->order) }}">{{ $ledger->reference_id ?: $ledger->order->order_number }}</a>
                                        @else
                                            {{ $ledger->reference_id ?: '-' }}
                                        @endif
                                    </td>
                                    <td class="text-end">{{ number_format($ledger->previous_stock) }}</td>
                                    <td class="text-end">
                                        <span class="badge bg-{{ $movementClass }}-transparent text-{{ $movementClass }}">
                                            {{ $ledger->movement_type === 'credit' ? '+' : '-' }}{{ number_format($ledger->quantity_changed) }}
                                        </span>
                                    </td>
                                    <td class="text-end fw-semibold">{{ number_format($ledger->updated_stock) }}</td>
                                    <td>{{ $ledger->user?->name ?? str($ledger->actor_type)->title() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">No stock activity has been recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

@endsection
