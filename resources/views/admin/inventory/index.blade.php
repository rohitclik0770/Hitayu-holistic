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
        <form method="POST" action="{{ route('erp.inventory.sync-stock') }}">
            @csrf
            <button type="submit" class="btn btn-outline-primary">
                <i class="ti ti-refresh me-1"></i>Sync Stock
            </button>
        </form>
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
    @if ($segment === 'current-stock')
        <a href="#manualInventoryForms" class="btn btn-primary">
            <i class="ti ti-adjustments me-1"></i>Adjust Stock
        </a>
    @endif
    @if ($segment === 'warehouses')
        <a href="#manualWarehouseForm" class="btn btn-primary">
            <i class="ti ti-plus me-1"></i>Add Warehouse
        </a>
    @endif
    @if ($segment === 'defective-stock')
        <a href="#defectiveStockForm" class="btn btn-primary">
            <i class="ti ti-alert-triangle me-1"></i>Add Defect/Scrap
        </a>
    @endif
    @if ($segment === 'transfer-stocks')
        <a href="#transferStockForm" class="btn btn-primary">
            <i class="ti ti-arrows-exchange me-1"></i>Transfer Stock
        </a>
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
                            <a href="{{ route('erp.inventory.index', ['segment' => 'defective-stock', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-alert-triangle me-2 text-warning"></i>Defected Stock/Scrap Stock</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'transfer-stocks', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-arrows-exchange me-2 text-primary"></i>Transfer Stocks</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'challans', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-file-invoice me-2 text-success"></i>View Challans</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'vendors', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-user-dollar me-2 text-info"></i>Vendors</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'generate-po', 'channel_id' => $selectedChannelId]) }}">
                                <span><i class="ti ti-file-plus me-2 text-warning"></i>Generate PO</span>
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

        <div id="manualInventoryForms" class="row g-3 mb-4">
            <div class="col-12">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <h5 class="mb-0">Adjust Inventory</h5>
                            <span class="badge bg-primary-transparent text-primary">Ledger</span>
                        </div>
                        <form method="POST" action="{{ route('erp.inventory.stock-adjustments.store') }}" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label class="form-label">Product Variant</label>
                                <select name="product_variant_id" class="form-select" required>
                                    <option value="">Select product</option>
                                    @foreach ($stockRows as $row)
                                        <option value="{{ $row['variant']->id }}" @selected((string) old('product_variant_id') === (string) $row['variant']->id)>
                                            {{ $row['product']?->name ?? $row['variant']->name }} / {{ $row['sku'] ?: 'No SKU' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Warehouse</label>
                                <select name="warehouse_id" class="form-select">
                                    <option value="">Overall CRM stock</option>
                                    @foreach ($warehouseRows as $warehouse)
                                        <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>
                                            {{ $warehouse->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Mode</label>
                                <select name="mode" class="form-select" required>
                                    <option value="set" @selected(old('mode') === 'set')>Set</option>
                                    <option value="increase" @selected(old('mode') === 'increase')>Increase</option>
                                    <option value="decrease" @selected(old('mode') === 'decrease')>Decrease</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Quantity</label>
                                <input type="number" min="0" name="quantity" value="{{ old('quantity') }}" class="form-control" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Reference</label>
                                <input type="text" name="reference_id" value="{{ old('reference_id') }}" class="form-control" placeholder="GRN, audit, correction">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label">Note</label>
                                <input type="text" name="note" value="{{ old('note') }}" class="form-control" placeholder="Reason for stock change">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="ti ti-adjustments me-1"></i>Record Adjustment
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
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
        <div id="manualWarehouseForm" class="card channel-panel mb-4">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">Create CRM Warehouse</h5>
                    <span class="badge bg-success-transparent text-success">Manual</span>
                </div>
                <form method="POST" action="{{ route('erp.inventory.warehouses.store') }}" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label">Warehouse Name</label>
                        <input type="text" name="name" value="{{ old('name') }}" class="form-control" required>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label">Code</label>
                        <input type="text" name="code" value="{{ old('code') }}" class="form-control">
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label">Channel</label>
                        <select name="channel_id" class="form-select">
                            <option value="">Unassigned</option>
                            @foreach ($channelOptions as $channel)
                                <option value="{{ $channel->id }}" @selected((string) old('channel_id', $selectedChannelId) === (string) $channel->id)>
                                    {{ $channel->displayName() }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label">Pickup Location</label>
                        <input type="text" name="pickup_location" value="{{ old('pickup_location') }}" class="form-control">
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label">Pincode</label>
                        <input type="text" name="pincode" value="{{ old('pincode') }}" class="form-control" maxlength="6">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">
                            <i class="ti ti-building-warehouse me-1"></i>Create Warehouse
                        </button>
                    </div>
                </form>
            </div>
        </div>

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

    @if ($segment === 'defective-stock')
        <div id="defectiveStockForm" class="card channel-panel mb-4">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">Add Defect/Scrap Stock</h5>
                    <span class="badge bg-warning-transparent text-warning">Stock Report</span>
                </div>
                <form method="POST" action="{{ route('erp.inventory.defective-stock.store') }}" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label">Product Variant</label>
                        <select name="product_variant_id" class="form-select" required>
                            <option value="">Select product</option>
                            @foreach ($stockRows as $row)
                                <option value="{{ $row['variant']->id }}" @selected((string) old('product_variant_id') === (string) $row['variant']->id)>
                                    {{ $row['product']?->name ?? $row['variant']->name }} / {{ $row['sku'] ?: 'No SKU' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label">Warehouse</label>
                        <select name="warehouse_id" class="form-select" required>
                            <option value="">Select warehouse</option>
                            @foreach ($warehouseRows as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>
                                    {{ $warehouse->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label">Quantity</label>
                        <input type="number" min="1" name="quantity" value="{{ old('quantity') }}" class="form-control" required>
                    </div>
                    <div class="col-lg-3 col-md-8">
                        <label class="form-label">Reference</label>
                        <input type="text" name="reference_id" value="{{ old('reference_id') }}" class="form-control" placeholder="Audit, QC, return">
                    </div>
                    <div class="col-lg-9 col-md-8">
                        <label class="form-label">Reason</label>
                        <input type="text" name="reason" value="{{ old('reason') }}" class="form-control" required>
                    </div>
                    <div class="col-lg-3 col-md-4">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="ti ti-alert-triangle me-1"></i>Record Scrap
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card channel-panel">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">Defected Stock/Scrap Stock</h5>
                    <span class="badge bg-primary-transparent text-primary">{{ number_format($defectiveRows->count()) }} entries</span>
                </div>
                <div class="table-responsive">
                    <table class="table channel-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Product</th>
                                <th>SKU</th>
                                <th>Warehouse</th>
                                <th class="text-end">Qty</th>
                                <th>Reason</th>
                                <th>Reference</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($defectiveRows as $ledger)
                                <tr>
                                    <td>
                                        <div>{{ $ledger->created_at?->format('d M Y') }}</div>
                                        <div class="text-muted small">{{ $ledger->created_at?->format('h:i A') }}</div>
                                    </td>
                                    <td class="fw-semibold">{{ $ledger->product_name }}</td>
                                    <td>{{ $ledger->sku ?: '-' }}</td>
                                    <td>{{ $ledger->warehouse?->name ?? '-' }}</td>
                                    <td class="text-end"><span class="badge bg-danger-transparent text-danger">-{{ number_format($ledger->quantity_changed) }}</span></td>
                                    <td class="inventory-activity-note">{{ $ledger->note ?: '-' }}</td>
                                    <td>{{ $ledger->reference_id ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No defective or scrap stock has been recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($segment === 'transfer-stocks')
        <div id="transferStockForm" class="card channel-panel mb-4">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">Transfer Stocks</h5>
                    <a href="{{ route('erp.inventory.index', ['segment' => 'challans', 'channel_id' => $selectedChannelId]) }}" class="btn btn-sm btn-outline-primary">
                        <i class="ti ti-file-invoice me-1"></i>View Challans
                    </a>
                </div>
                <form method="POST" action="{{ route('erp.inventory.transfers.store') }}" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label">Product Variant</label>
                        <select name="product_variant_id" class="form-select" required>
                            <option value="">Select product</option>
                            @foreach ($stockRows as $row)
                                <option value="{{ $row['variant']->id }}" @selected((string) old('product_variant_id') === (string) $row['variant']->id)>
                                    {{ $row['product']?->name ?? $row['variant']->name }} / {{ $row['sku'] ?: 'No SKU' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label">From Warehouse</label>
                        <select name="from_warehouse_id" class="form-select" required>
                            <option value="">Select</option>
                            @foreach ($warehouseRows as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((string) old('from_warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label">To Warehouse</label>
                        <select name="to_warehouse_id" class="form-select" required>
                            <option value="">Select</option>
                            @foreach ($warehouseRows as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((string) old('to_warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label">Quantity</label>
                        <input type="number" min="1" name="quantity" value="{{ old('quantity') }}" class="form-control" required>
                    </div>
                    <div class="col-lg-2 col-md-8">
                        <label class="form-label">Note</label>
                        <input type="text" name="note" value="{{ old('note') }}" class="form-control">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">
                            <i class="ti ti-arrows-exchange me-1"></i>Transfer Stock
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card channel-panel">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">Recent Transfers</h5>
                    <span class="badge bg-primary-transparent text-primary">{{ number_format($transferRows->count()) }} ledger entries</span>
                </div>
                <div class="table-responsive">
                    <table class="table channel-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Product</th>
                                <th>Warehouse</th>
                                <th>Reference</th>
                                <th class="text-end">Qty</th>
                                <th>Movement</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transferRows as $ledger)
                                <tr>
                                    <td>{{ $ledger->created_at?->format('d M Y, h:i A') }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $ledger->product_name }}</div>
                                        <div class="text-muted small">{{ $ledger->sku ?: '-' }}</div>
                                    </td>
                                    <td>{{ $ledger->warehouse?->name ?? '-' }}</td>
                                    <td>{{ $ledger->reference_id ?: '-' }}</td>
                                    <td class="text-end">{{ number_format($ledger->quantity_changed) }}</td>
                                    <td>
                                        <span class="badge bg-{{ $ledger->movement_type === 'credit' ? 'success' : 'danger' }}-transparent text-{{ $ledger->movement_type === 'credit' ? 'success' : 'danger' }}">
                                            {{ $ledger->movement_type === 'credit' ? 'In' : 'Out' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No stock transfer has been recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($segment === 'challans')
        <div class="card channel-panel">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">View Challans</h5>
                    <span class="badge bg-primary-transparent text-primary">{{ number_format($challanRows->count()) }} challans</span>
                </div>
                <div class="table-responsive">
                    <table class="table channel-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Challan</th>
                                <th>Date</th>
                                <th>Product</th>
                                <th>From</th>
                                <th>To</th>
                                <th class="text-end">Qty</th>
                                <th>Created By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($challanRows as $challan)
                                <tr>
                                    <td class="fw-semibold">{{ $challan['reference_id'] }}</td>
                                    <td>{{ $challan['created_at']?->format('d M Y, h:i A') }}</td>
                                    <td>
                                        <div>{{ $challan['product_name'] ?: '-' }}</div>
                                        <div class="text-muted small">{{ $challan['sku'] ?: '-' }}</div>
                                    </td>
                                    <td>{{ $challan['from_warehouse'] ?: '-' }}</td>
                                    <td>{{ $challan['to_warehouse'] ?: '-' }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($challan['quantity']) }}</td>
                                    <td>{{ $challan['created_by'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No transfer challans are available yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($segment === 'vendors')
        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <h5 class="mb-3">Add Vendor</h5>
                        <form method="POST" action="{{ route('erp.inventory.vendors.store') }}" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label class="form-label">Vendor Name</label>
                                <input type="text" name="name" value="{{ old('name') }}" class="form-control" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Company</label>
                                <input type="text" name="company" value="{{ old('company') }}" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" value="{{ old('phone') }}" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" value="{{ old('email') }}" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">GST</label>
                                <input type="text" name="gst_number" value="{{ old('gst_number') }}" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="3">{{ old('address') }}</textarea>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="ti ti-device-floppy me-1"></i>Save Vendor
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-xl-8">
                <div class="card channel-panel">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                            <h5 class="mb-0">Vendor Product Assignment</h5>
                            <span class="badge bg-primary-transparent text-primary">{{ number_format($vendorRows->count()) }} vendors</span>
                        </div>
                        <div class="accordion" id="vendorAssignmentAccordion">
                            @forelse ($vendorRows as $vendor)
                                @php
                                    $assignedByVariant = $vendor->productAssignments->keyBy('product_variant_id');
                                @endphp
                                <div class="accordion-item">
                                    <h2 class="accordion-header" id="vendorHeading{{ $vendor->id }}">
                                        <button class="accordion-button {{ $loop->first ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#vendorCollapse{{ $vendor->id }}">
                                            <span class="fw-semibold">{{ $vendor->company ?: $vendor->name }}</span>
                                            <span class="ms-2 text-muted small">{{ $vendor->name }}</span>
                                            <span class="ms-auto badge bg-success-transparent text-success">{{ $vendor->productAssignments->count() }} assigned</span>
                                        </button>
                                    </h2>
                                    <div id="vendorCollapse{{ $vendor->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}" data-bs-parent="#vendorAssignmentAccordion">
                                        <div class="accordion-body">
                                            <form method="POST" action="{{ route('erp.inventory.vendors.products', $vendor) }}">
                                                @csrf
                                                @method('PUT')
                                                <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                                                    <table class="table channel-table align-middle mb-0">
                                                        <thead>
                                                            <tr>
                                                                <th style="width: 50px;"></th>
                                                                <th>Product Variant</th>
                                                                <th>SKU</th>
                                                                <th style="width: 150px;">Purchase Price</th>
                                                                <th style="width: 110px;">GST %</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @forelse ($productVariantRows as $variant)
                                                                @php
                                                                    $assignment = $assignedByVariant->get($variant->id);
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <input type="checkbox" name="product_variant_ids[]" value="{{ $variant->id }}" @checked($assignment)>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-semibold">{{ $variant->product?->name ?? 'Product' }}</div>
                                                                        <div class="text-muted small">{{ $variant->name ?: 'Default variant' }}</div>
                                                                    </td>
                                                                    <td>{{ $variant->sku ?: $variant->product?->sku ?: '-' }}</td>
                                                                    <td>
                                                                        <input type="number" step="0.01" min="0" name="purchase_prices[{{ $variant->id }}]" value="{{ old('purchase_prices.'.$variant->id, $assignment?->purchase_price ?? $variant->price) }}" class="form-control">
                                                                    </td>
                                                                    <td>
                                                                        <input type="number" step="0.01" min="0" max="100" name="gst_rates[{{ $variant->id }}]" value="{{ old('gst_rates.'.$variant->id, $assignment?->gst_rate ?? 0) }}" class="form-control">
                                                                    </td>
                                                                </tr>
                                                            @empty
                                                                <tr>
                                                                    <td colspan="5" class="text-center text-muted py-4">No product variants are available.</td>
                                                                </tr>
                                                            @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <div class="mt-3">
                                                    <button type="submit" class="btn btn-primary">
                                                        <i class="ti ti-check me-1"></i>Update Assignment
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="text-center text-muted py-4">No vendors have been created yet.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if (in_array($segment, ['generate-po', 'pending-approval', 'generating-po', 'purchases', 'mrn', 'partial-approved', 'full-approved', 'mrn-product-wise'], true))
        @php
            $poTitles = [
                'generate-po' => 'Generate PO',
                'pending-approval' => 'Pending Approval',
                'generating-po' => 'Generating PO',
                'purchases' => 'Purchases',
                'mrn' => 'MRN',
                'partial-approved' => 'Partial Approved',
                'full-approved' => 'Full Approved',
                'mrn-product-wise' => 'MRN Product Wise',
            ];
        @endphp
        @if ($segment === 'generate-po')
            <div class="card channel-panel mb-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
                        <h5 class="mb-0">Generate PO</h5>
                        <a href="{{ route('erp.inventory.index', 'vendors') }}" class="btn btn-sm btn-outline-primary">
                            <i class="ti ti-user-dollar me-1"></i>Vendors
                        </a>
                    </div>
                    <form method="POST" id="purchaseOrderForm" action="{{ route('erp.inventory.purchase-orders.store') }}">
                        @csrf
                        <input type="hidden" name="prod_list" id="poProductList">
                        <div class="row g-3">
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Vendor</label>
                                <select name="vendor_id" id="poVendorId" class="form-select" required>
                                    <option value="">Select Vendor</option>
                                    @foreach ($vendorRows as $vendor)
                                        <option value="{{ $vendor->id }}" data-products-url="{{ route('erp.inventory.vendors.products.index', $vendor) }}">
                                            {{ $vendor->company ?: $vendor->name }}{{ $vendor->company ? ' ('.$vendor->name.')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">PO Name</label>
                                <input type="text" name="name" value="{{ old('name') }}" class="form-control" placeholder="Enter PO Name">
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label">Description</label>
                                <input type="text" name="description" value="{{ old('description') }}" class="form-control" placeholder="Enter PO Description">
                            </div>
                        </div>
                        <hr>
                        <div class="table-responsive">
                            <table class="table channel-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th colspan="3">
                                            <label class="form-label">Product Variant</label>
                                            <select id="poProductVariantId" class="form-select">
                                                <option value="">Select product variant</option>
                                            </select>
                                        </th>
                                        <th style="width: 140px;">
                                            <label class="form-label">Qty</label>
                                            <input type="number" id="poQty" min="1" step="1" value="1" class="form-control">
                                        </th>
                                        <th style="width: 150px;">
                                            <label class="form-label">Price</label>
                                            <input type="number" id="poPrice" step="0.01" min="0" class="form-control" placeholder="Enter price">
                                        </th>
                                        <th style="width: 110px;">
                                            <button class="btn btn-primary mt-4" type="button" id="poAddProduct">Add</button>
                                        </th>
                                    </tr>
                                    <tr>
                                        <th style="width: 70px;">S.No</th>
                                        <th colspan="2">Product Variant</th>
                                        <th>Qty</th>
                                        <th>Price</th>
                                        <th>GST</th>
                                        <th>Total</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="poLineRows">
                                    <tr data-empty-row>
                                        <td colspan="8" class="text-center text-muted py-4">No products added.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="text-center mt-3">
                            <button type="submit" class="btn btn-warning">
                                <i class="ti ti-device-floppy me-1"></i>Submit
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div class="row">
            <x-admin.stat-card label="Pending PO" :value="$purchaseOrderStats['pending']" icon="ti ti-clock" color="warning" />
            <x-admin.stat-card label="Generated PO" :value="$purchaseOrderStats['generated']" icon="ti ti-file-check" color="primary" />
            <x-admin.stat-card label="Partial MRN" :value="$purchaseOrderStats['partial']" icon="ti ti-progress" color="info" />
            <x-admin.stat-card label="Complete MRN" :value="$purchaseOrderStats['complete']" icon="ti ti-circle-check" color="success" />
        </div>

        <div class="card channel-panel">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
                    <h5 class="mb-0">{{ $poTitles[$segment] }}</h5>
                    <span class="badge bg-primary-transparent text-primary">{{ number_format($purchaseOrderRows->count()) }} records</span>
                </div>
                <div class="table-responsive">
                    <table class="table channel-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>PO</th>
                                <th>Vendor</th>
                                <th>Items</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Received</th>
                                <th class="text-end">Total</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($purchaseOrderRows as $po)
                                @php
                                    $totalQty = (int) $po->items->sum('quantity');
                                    $receivedQty = (int) $po->items->sum('received_quantity');
                                    $statusClass = match ($po->status) {
                                        'pending' => 'warning',
                                        'generated' => 'primary',
                                        'partial' => 'info',
                                        'complete' => 'success',
                                        default => 'secondary',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $po->po_number }}</div>
                                        <div class="text-muted small">{{ $po->name ?: $po->created_at?->format('d M Y') }}</div>
                                    </td>
                                    <td>
                                        <div>{{ $po->vendor?->company ?: $po->vendor?->name }}</div>
                                        <div class="text-muted small">{{ $po->vendor?->company ? $po->vendor?->name : '' }}</div>
                                    </td>
                                    <td>
                                        @foreach ($po->items->take(2) as $item)
                                            <div class="small">{{ $item->product_name }} / {{ $item->variant_name ?: 'Default variant' }}</div>
                                        @endforeach
                                        @if ($po->items->count() > 2)
                                            <div class="text-muted small">+{{ $po->items->count() - 2 }} more</div>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ number_format($totalQty) }}</td>
                                    <td class="text-end">{{ number_format($receivedQty) }}</td>
                                    <td class="text-end">{{ number_format((float) $po->grand_total, 2) }}</td>
                                    <td><span class="badge bg-{{ $statusClass }}">{{ str($po->status)->title() }}</span></td>
                                    <td>
                                        @if ($po->status === 'pending')
                                            <form method="POST" action="{{ route('erp.inventory.purchase-orders.generate', $po) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-primary">Generate</button>
                                            </form>
                                        @elseif (in_array($segment, ['generating-po', 'purchases', 'mrn'], true) && in_array($po->status, ['generated', 'partial'], true))
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#poReceive{{ $po->id }}">MRN</button>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                </tr>
                                @if (in_array($segment, ['generating-po', 'purchases', 'mrn'], true) && in_array($po->status, ['generated', 'partial'], true))
                                    <tr class="collapse" id="poReceive{{ $po->id }}">
                                        <td colspan="8">
                                            <form method="POST" action="{{ route('erp.inventory.purchase-orders.receive', $po) }}">
                                                @csrf
                                                <div class="table-responsive">
                                                    <table class="table table-sm mb-3">
                                                        <thead>
                                                            <tr>
                                                                <th>Product Variant</th>
                                                                <th class="text-end">Ordered</th>
                                                                <th class="text-end">Received</th>
                                                                <th style="width: 170px;">Receive Qty</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach ($po->items as $item)
                                                                @php
                                                                    $remaining = max(0, (int) $item->quantity - (int) $item->received_quantity);
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <div class="fw-semibold">{{ $item->product_name }}</div>
                                                                        <div class="text-muted small">{{ $item->variant_name ?: 'Default variant' }} / {{ $item->sku ?: '-' }}</div>
                                                                    </td>
                                                                    <td class="text-end">{{ number_format($item->quantity) }}</td>
                                                                    <td class="text-end">{{ number_format($item->received_quantity) }}</td>
                                                                    <td>
                                                                        <input type="number" min="0" max="{{ $remaining }}" name="received_quantities[{{ $item->id }}]" value="{{ $remaining }}" class="form-control form-control-sm" @disabled($remaining === 0)>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <button type="submit" class="btn btn-sm btn-success">
                                                    <i class="ti ti-package-import me-1"></i>Receive Stock
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No purchase orders found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if ($segment === 'generate-po')
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const vendorSelect = document.getElementById('poVendorId');
                    const productSelect = document.getElementById('poProductVariantId');
                    const qtyInput = document.getElementById('poQty');
                    const priceInput = document.getElementById('poPrice');
                    const lineRows = document.getElementById('poLineRows');
                    const listInput = document.getElementById('poProductList');
                    const form = document.getElementById('purchaseOrderForm');
                    const lines = [];

                    function money(value) {
                        return Number(value || 0).toFixed(2);
                    }

                    function total(line) {
                        const subtotal = Number(line.qty) * Number(line.price);
                        return subtotal + ((subtotal * Number(line.gst)) / 100);
                    }

                    function syncRows() {
                        lineRows.innerHTML = '';

                        if (!lines.length) {
                            lineRows.innerHTML = '<tr data-empty-row><td colspan="8" class="text-center text-muted py-4">No products added.</td></tr>';
                            return;
                        }

                        lines.forEach(function(line, index) {
                            const row = document.createElement('tr');
                            row.innerHTML = `
                                <td>${index + 1}</td>
                                <td colspan="2">
                                    <div class="fw-semibold">${line.name}</div>
                                    <div class="text-muted small">${line.sku || '-'}</div>
                                </td>
                                <td><input type="number" min="1" step="1" class="form-control form-control-sm po-line-qty" data-index="${index}" value="${line.qty}"></td>
                                <td><input type="number" min="0" step="0.01" class="form-control form-control-sm po-line-price" data-index="${index}" value="${line.price}"></td>
                                <td>${money(line.gst)}</td>
                                <td>${money(total(line))}</td>
                                <td><button type="button" class="btn btn-sm btn-danger po-line-remove" data-index="${index}"><i class="ti ti-trash"></i></button></td>
                            `;
                            lineRows.appendChild(row);
                        });
                    }

                    vendorSelect?.addEventListener('change', function() {
                        const url = vendorSelect.selectedOptions[0]?.dataset.productsUrl;
                        productSelect.innerHTML = '<option value="">Select product variant</option>';
                        priceInput.value = '';
                        lines.splice(0, lines.length);
                        syncRows();

                        if (!url) {
                            return;
                        }

                        fetch(url, { headers: { 'Accept': 'application/json' } })
                            .then(response => response.json())
                            .then(products => {
                                products.forEach(function(product) {
                                    const option = document.createElement('option');
                                    option.value = product.variant_id;
                                    option.textContent = product.name + (product.sku ? ` / ${product.sku}` : '');
                                    option.dataset.productId = product.product_id;
                                    option.dataset.variantId = product.variant_id;
                                    option.dataset.price = product.purchase_price;
                                    option.dataset.gst = product.gst_rate;
                                    option.dataset.name = product.name;
                                    option.dataset.sku = product.sku || '';
                                    productSelect.appendChild(option);
                                });
                            });
                    });

                    productSelect?.addEventListener('change', function() {
                        priceInput.value = productSelect.selectedOptions[0]?.dataset.price || '';
                    });

                    document.getElementById('poAddProduct')?.addEventListener('click', function() {
                        const selected = productSelect.selectedOptions[0];
                        const variantId = Number(productSelect.value);
                        const qty = Number(qtyInput.value);
                        const price = Number(priceInput.value);

                        if (!variantId || qty < 1 || price <= 0) {
                            alert('Select a product variant, quantity, and price.');
                            return;
                        }

                        if (lines.some(line => line.variant_id === variantId)) {
                            alert('Product variant already exists in this PO.');
                            return;
                        }

                        lines.push({
                            product_id: Number(selected.dataset.productId),
                            variant_id: variantId,
                            name: selected.dataset.name,
                            sku: selected.dataset.sku,
                            qty,
                            price,
                            gst: Number(selected.dataset.gst || 0),
                        });

                        syncRows();
                    });

                    lineRows?.addEventListener('input', function(event) {
                        const index = Number(event.target.dataset.index);

                        if (!Number.isInteger(index) || !lines[index]) {
                            return;
                        }

                        if (event.target.classList.contains('po-line-qty')) {
                            lines[index].qty = Math.max(1, Number(event.target.value || 1));
                        }

                        if (event.target.classList.contains('po-line-price')) {
                            lines[index].price = Math.max(0, Number(event.target.value || 0));
                        }

                        syncRows();
                    });

                    lineRows?.addEventListener('click', function(event) {
                        const button = event.target.closest('.po-line-remove');

                        if (!button) {
                            return;
                        }

                        lines.splice(Number(button.dataset.index), 1);
                        syncRows();
                    });

                    form?.addEventListener('submit', function(event) {
                        if (!vendorSelect.value || !lines.length) {
                            event.preventDefault();
                            alert('Select vendor and add at least one product variant.');
                            return;
                        }

                        listInput.value = JSON.stringify(lines);
                    });
                });
            </script>
        @endif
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
