@extends('admin.layouts.app')

@section('page-title', 'Inventory')
@section('page-subtitle', '')

@section('page-actions')
    {{-- @if ($segment === 'current-stock')
        @if (user_can(['inventory.manage', 'inventory.current_stock', 'inventory.stock_ledger']))
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bulkStockModal">
                <i class="ti ti-database-plus me-1"></i>Add 1000 Stock
            </button>
        @endif
    @endif --}}
    @if ($segment === 'warehouses')
        <form method="POST" action="{{ route('erp.inventory.sync-warehouses') }}">
            @csrf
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

        .inventory-bulk-action {
            border: 1px solid rgba(15, 23, 42, .08);
            border-radius: 8px;
            background: linear-gradient(135deg, rgba(15, 118, 110, .08), rgba(22, 163, 74, .06));
        }

        .inventory-bulk-icon {
            width: 46px;
            height: 46px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            background: #16a34a;
            flex: 0 0 46px;
        }
    </style>

    @if ($segment === 'dashboard')
        @php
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
                            </div>
                        </div>
                    </div>
                    <div class="inventory-kpi-row">
                        <div class="inventory-kpi">
                            <span>Total Stock</span>
                            <h4>{{ number_format($stats['total']) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>Available Stock</span>
                            <h4>{{ number_format($stats['available']) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>Reserved Stock</span>
                            <h4>{{ number_format($stats['reserved']) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>Out Stock</span>
                            <h4>{{ number_format($stats['out']) }}</h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-4">
                <div class="card channel-panel h-100">
                    <div class="card-body">
                        <h5 class="mb-3">Inventory Actions</h5>
                        <div class="inventory-action-list">
                            <a href="{{ route('erp.inventory.index', ['segment' => 'current-stock']) }}">
                                <span><i class="ti ti-packages me-2 text-primary"></i>Current Stock</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'warehouses']) }}">
                                <span><i class="ti ti-building-warehouse me-2 text-success"></i>Warehouses</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'stock-activity']) }}">
                                <span><i class="ti ti-history me-2 text-info"></i>Stock Activity</span>
                                <i class="ti ti-chevron-right"></i>
                            </a>
                            <a href="{{ route('erp.inventory.index', ['segment' => 'stock-audit']) }}">
                                <span><i class="ti ti-clipboard-check me-2 text-warning"></i>Stock Audit</span>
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
                            <a href="{{ route('erp.inventory.index', ['segment' => 'current-stock', 'status' => 'low']) }}">View low stock</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table channel-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th class="text-end">Available</th>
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
                                            <td class="text-end fw-semibold">{{ number_format($row['available_stock']) }}</td>
                                            <td><span class="badge bg-{{ $statusClass }}">{{ str($row['stock_status'])->title() }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="text-center text-muted py-4">No stock alerts right now.</td>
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
                            <a href="{{ route('erp.inventory.index', ['segment' => 'stock-activity']) }}">View all</a>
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
        @if (user_can(['inventory.manage', 'inventory.current_stock', 'inventory.stock_ledger']))
            <div id="crmStockLaunch" class="inventory-bulk-action p-3 p-lg-4 mb-4">
                <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                    <div class="d-flex align-items-center gap-3">
                        <span class="inventory-bulk-icon"><i class="ti ti-database-plus fs-4"></i></span>
                        <div>
                            <h5 class="mb-1">Add Stock to Active Products</h5>
                            <p class="text-muted mb-0">Increase every active product variant by 1000 units and record each update in Stock Activity.</p>
                        </div>
                    </div>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bulkStockModal">
                        <i class="ti ti-plus me-1"></i>Add 1000 Stock
                    </button>
                </div>
            </div>
        @endif

        {{-- <div id="crmStockLaunch" class="card channel-panel mb-4">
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
        </div> --}}

        <div class="card channel-panel mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('erp.inventory.index', 'current-stock') }}" class="row g-2 align-items-end">
                    <div class="col-lg-5 col-md-6">
                        <label class="form-label">Search</label>
                        <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Product, variant or SKU">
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
                        <a href="{{ route('erp.inventory.index', ['segment' => 'current-stock']) }}" class="btn btn-light">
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
                                <th>SKU</th>
                                <th>Warehouses</th>
                                <th class="text-end">Total Stock</th>
                                <th class="text-end">Reserved</th>
                                <th class="text-end">Out</th>
                                <th class="text-end">Available</th>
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
                                    <td class="text-end fw-semibold">{{ number_format($row['total_stock']) }}</td>
                                    <td class="text-end">{{ number_format($row['reserved_stock']) }}</td>
                                    <td class="text-end">{{ number_format($row['out_stock']) }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($row['available_stock']) }}</td>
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
                                    <td colspan="6" class="text-center text-muted py-4">No warehouses are available yet. Use Sync Warehouses to pull Shopify Admin locations.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($segment === 'stock-audit')
        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card channel-panel mb-4">
                    <div class="card-body">
                        <h5 class="mb-3">New Stock Audit</h5>
                        <form method="POST" action="{{ route('erp.inventory.stock-audits.store') }}" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label class="form-label">Warehouse</label>
                                <select name="warehouse_id" class="form-select" required>
                                    <option value="">Select Warehouse</option>
                                    @foreach ($warehouseRows as $warehouse)
                                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" rows="3" class="form-control" placeholder="Cycle count, month-end audit, damaged stock check"></textarea>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="ti ti-plus me-1"></i>Create Audit
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card channel-panel">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                            <h5 class="mb-0">Recent Audits</h5>
                            <span class="badge bg-primary-transparent text-primary">{{ number_format($stockAuditRows->count()) }}</span>
                        </div>
                        <div class="list-group list-group-flush">
                            @forelse ($stockAuditRows as $audit)
                                @php
                                    $auditActive = $activeStockAudit?->id === $audit->id;
                                    $auditClass = $audit->status === 'completed' ? 'success' : 'warning';
                                @endphp
                                <a href="{{ route('erp.inventory.index', ['segment' => 'stock-audit', 'audit_id' => $audit->id]) }}" class="list-group-item list-group-item-action px-0 {{ $auditActive ? 'active' : '' }}">
                                    <div class="d-flex justify-content-between gap-2">
                                        <span class="fw-semibold">{{ $audit->audit_number }}</span>
                                        <span class="badge bg-{{ $auditClass }}{{ $auditActive ? '' : '-transparent text-'.$auditClass }}">{{ str($audit->status)->title() }}</span>
                                    </div>
                                    <div class="{{ $auditActive ? 'text-white-50' : 'text-muted' }} small">
                                        {{ $audit->warehouse?->name ?? 'Warehouse' }} · Variance {{ number_format($audit->variance_quantity) }}
                                    </div>
                                </a>
                            @empty
                                <div class="text-center text-muted py-4">No stock audits yet.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-8">
                @if ($activeStockAudit)
                    @php
                        $isCompletedAudit = $activeStockAudit->status === 'completed';
                        $varianceClass = $activeStockAudit->variance_quantity === 0 ? 'success' : ($activeStockAudit->variance_quantity > 0 ? 'info' : 'danger');
                    @endphp

                    <div class="inventory-kpi-row mb-4">
                        <div class="inventory-kpi">
                            <span>Audit</span>
                            <h4>{{ $activeStockAudit->audit_number }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>System Qty</span>
                            <h4>{{ number_format($activeStockAudit->system_quantity) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>Counted Qty</span>
                            <h4>{{ number_format($activeStockAudit->counted_quantity) }}</h4>
                        </div>
                        <div class="inventory-kpi">
                            <span>Variance</span>
                            <h4 class="text-{{ $varianceClass }}">{{ number_format($activeStockAudit->variance_quantity) }}</h4>
                        </div>
                    </div>

                    <div class="card channel-panel">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-3">
                                <div>
                                    <h5 class="mb-1">{{ $activeStockAudit->warehouse?->name ?? 'Warehouse' }} Count Sheet</h5>
                                    <p class="text-muted mb-0">{{ $isCompletedAudit ? 'Completed '.$activeStockAudit->completed_at?->format('d M Y, h:i A') : 'Enter the physical count for every line before completing.' }}</p>
                                </div>
                                <span class="badge bg-{{ $isCompletedAudit ? 'success' : 'warning' }}">{{ str($activeStockAudit->status)->title() }}</span>
                            </div>

                            <form method="POST" action="{{ route('erp.inventory.stock-audits.update', $activeStockAudit) }}">
                                @csrf
                                @method('PUT')
                                <div class="table-responsive">
                                    <table class="table channel-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>SKU</th>
                                                <th class="text-end">System</th>
                                                <th class="text-end">Counted</th>
                                                <th class="text-end">Variance</th>
                                                <th>Remarks</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($activeStockAuditItems as $item)
                                                @php
                                                    $itemVariance = $item->counted_quantity === null ? null : (int) $item->variance_quantity;
                                                    $itemVarianceClass = $itemVariance === null || $itemVariance === 0 ? 'secondary' : ($itemVariance > 0 ? 'success' : 'danger');
                                                @endphp
                                                <tr>
                                                    <td>
                                                        <div class="fw-semibold">{{ $item->product_name }}</div>
                                                        <div class="text-muted small">{{ $item->variant_name ?: 'Default variant' }}</div>
                                                    </td>
                                                    <td>{{ $item->sku ?: '-' }}</td>
                                                    <td class="text-end fw-semibold">{{ number_format($item->system_quantity) }}</td>
                                                    <td class="text-end" style="min-width: 120px;">
                                                        <input type="number" name="items[{{ $item->id }}][counted_quantity]" value="{{ $item->counted_quantity }}" min="0" max="1000000" class="form-control form-control-sm text-end" @disabled($isCompletedAudit)>
                                                    </td>
                                                    <td class="text-end">
                                                        <span class="badge bg-{{ $itemVarianceClass }}-transparent text-{{ $itemVarianceClass }}">
                                                            {{ $itemVariance === null ? '-' : number_format($itemVariance) }}
                                                        </span>
                                                    </td>
                                                    <td style="min-width: 180px;">
                                                        <input type="text" name="items[{{ $item->id }}][remarks]" value="{{ $item->remarks }}" class="form-control form-control-sm" @disabled($isCompletedAudit)>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="6" class="text-center text-muted py-4">No active products were found for this audit.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>

                                @unless ($isCompletedAudit)
                                    <div class="d-flex justify-content-end gap-2 mt-3">
                                        <button type="submit" class="btn btn-light">
                                            <i class="ti ti-device-floppy me-1"></i>Save Counts
                                        </button>
                                    </div>
                                @endunless
                            </form>

                            @unless ($isCompletedAudit)
                                <form method="POST" action="{{ route('erp.inventory.stock-audits.complete', $activeStockAudit) }}" class="d-flex justify-content-end mt-2">
                                    @csrf
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-check me-1"></i>Complete Audit
                                    </button>
                                </form>
                            @endunless
                        </div>
                    </div>
                @else
                    <div class="card channel-panel">
                        <div class="card-body text-center text-muted py-5">
                            Create a stock audit to start counting warehouse stock.
                        </div>
                    </div>
                @endif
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
                        <a href="{{ route('erp.inventory.index', ['segment' => 'stock-activity']) }}" class="btn btn-light">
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

    @if ($segment === 'current-stock' && user_can(['inventory.manage', 'inventory.current_stock', 'inventory.stock_ledger']))
        <div class="modal fade" id="bulkStockModal" tabindex="-1" aria-labelledby="bulkStockModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('erp.inventory.bootstrap-crm-stock') }}">
                        @csrf
                        <input type="hidden" name="quantity" value="1000">
                        <input type="hidden" name="mode" value="increment">

                        <div class="modal-header">
                            <h5 class="modal-title" id="bulkStockModalLabel">Add 1000 Stock</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="d-flex gap-3">
                                <span class="inventory-bulk-icon"><i class="ti ti-packages fs-4"></i></span>
                                <div>
                                    <p class="mb-2">This will add <strong>1000 units</strong> to every active product variant.</p>
                                    <p class="text-muted mb-0">A stock ledger entry will be created for each updated variant so the change remains auditable.</p>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">
                                <i class="ti ti-check me-1"></i>Confirm Add Stock
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

@endsection
