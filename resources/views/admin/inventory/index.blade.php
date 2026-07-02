@extends('admin.layouts.app')

@section('page-title', 'Inventory')
@section('page-subtitle', '')

@section('page-actions')
    @include('admin.partials.channel-filter-action', [
        'action' => route('erp.inventory.index'),
        'selectId' => 'inventoryChannelFilter',
        'selectedChannelId' => $selectedChannelId,
        'channelOptions' => $channelOptions,
        'hiddenFields' => [
            'search' => $filters['search'],
            'stock_state' => $filters['stock_state'],
        ],
    ])
    <form method="POST" action="{{ route('products.sync-shopify') }}">
        @csrf
        <button type="submit" class="btn btn-primary">
            <i class="ti ti-refresh me-1"></i>Sync Products
        </button>
    </form>
@endsection

@section('content')
    @php
        $dashboardStats = [
            [
                'label' => 'Sellable Stock',
                'value' => number_format($stats['available_units']).' units',
                'icon' => 'ti ti-package',
                'class' => 'bg-primary bg-gradient',
                'note' => 'Available after reservations',
            ],
            [
                'label' => 'Reserved Stock',
                'value' => number_format($stats['reserved_units']).' units',
                'icon' => 'ti ti-lock-check',
                'class' => 'bg-success bg-gradient',
                'note' => 'Currently held for orders',
            ],
            [
                'label' => 'Open Demand',
                'value' => number_format($stats['committed_units']).' units',
                'icon' => 'ti ti-shopping-cart',
                'class' => 'bg-info bg-gradient',
                'note' => 'Units in active orders',
            ],
            [
                'label' => 'Stock Alerts',
                'value' => number_format($stats['low_stock_skus']).' SKUs',
                'icon' => 'ti ti-alert-triangle',
                'class' => 'bg-danger bg-gradient',
                'note' => 'Critical or low stock',
            ],
        ];
    @endphp

    <div class="row g-3 mb-3">
        @foreach ($dashboardStats as $stat)
            <div class="col-xl-3 col-md-6">
                <div class="card border-0 rounded-4 text-white {{ $stat['class'] }} mb-0">
                    <div class="card-body py-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="avatar avatar-lg rounded-4 bg-white bg-opacity-25 text-white flex-shrink-0">
                                <i class="{{ $stat['icon'] }} fs-2"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="text-white-50 fw-semibold mb-1">{{ $stat['label'] }}</div>
                                <h4 class="text-white mb-1">{{ $stat['value'] }}</h4>
                                <div class="text-white-50 small">{{ $stat['note'] }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-3">
                        <div>
                            <span class="badge bg-primary-subtle text-primary mb-2">Inventory Command Center</span>
                            <h4 class="mb-1">Channel-wise stock assurance</h4>
                        </div>
                        <div class="text-end">
                            <h3 class="mb-0">INR {{ number_format($stats['inventory_value'], 2) }}</h3>
                            <span class="text-muted">Available stock value</span>
                        </div>
                    </div>

                    <div class="row g-3">
                        @forelse ($channelBreakdown as $channel)
                            <div class="col-md-6 col-xl-4">
                                <div class="border rounded p-3 h-100 bg-light">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                        <h6 class="mb-0">{{ $channel['channel'] }}</h6>
                                        <span class="badge bg-white text-muted border">{{ number_format($channel['skus']) }} SKUs</span>
                                    </div>
                                    <div class="d-flex align-items-end justify-content-between">
                                        <div>
                                            <span class="text-muted d-block">Available</span>
                                            <strong class="fs-4">{{ number_format($channel['available']) }}</strong>
                                        </div>
                                        <div class="text-end">
                                            <span class="text-muted d-block">Reserved</span>
                                            <strong>{{ number_format($channel['reserved']) }}</strong>
                                        </div>
                                    </div>
                                    <div class="progress mt-3" role="progressbar" aria-label="Low stock mix">
                                        @php
                                            $lowPercent = $channel['skus'] > 0 ? min(100, round(($channel['low'] / $channel['skus']) * 100)) : 0;
                                        @endphp
                                        <div class="progress-bar bg-danger" style="width: {{ $lowPercent }}%"></div>
                                    </div>
                                    <div class="d-flex justify-content-between mt-2 small text-muted">
                                        <span>{{ number_format($channel['low']) }} low stock</span>
                                        <span>INR {{ number_format($channel['value'], 0) }}</span>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="col-12">
                                <div class="alert alert-light border mb-0">No channel inventory is available yet.</div>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h5 class="mb-0">Recent Movements</h5>
                    <i class="ti ti-activity text-primary fs-4"></i>
                </div>
                <div class="card-body">
                    @forelse ($recentMovements as $movement)
                        <div class="d-flex gap-3 pb-3 mb-3 border-bottom">
                            <span class="avatar avatar-sm rounded-circle bg-{{ $movement->quantity_delta >= 0 ? 'success' : 'danger' }} text-white">
                                <i class="ti ti-{{ $movement->quantity_delta >= 0 ? 'arrow-up' : 'arrow-down' }}"></i>
                            </span>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between gap-2">
                                    <strong>{{ $movement->sku ?: 'No SKU' }}</strong>
                                    <span class="badge bg-light text-dark border">{{ $movement->quantity_delta >= 0 ? '+' : '' }}{{ number_format($movement->quantity_delta) }}</span>
                                </div>
                                <div class="text-muted small">{{ $movement->product_name }}</div>
                                <div class="text-muted small">
                                    {{ str($movement->movement_type)->replace('_', ' ')->title() }}
                                    @if ($movement->warehouse_name)
                                        / {{ $movement->warehouse_name }}
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center text-muted py-4">
                            <i class="ti ti-database-off fs-2 d-block mb-2"></i>
                            Stock ledger movements will appear here.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('erp.inventory.index') }}" class="row g-2 align-items-end">
                <div class="col-lg-5 col-md-6">
                    <label class="form-label">Search Inventory</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Product, SKU, variant, vendor">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Stock Health</label>
                    <select name="stock_state" class="form-select">
                        <option value="">All Health States</option>
                        @foreach (['critical' => 'Critical', 'low' => 'Low Stock', 'reserved' => 'Reserved', 'healthy' => 'Healthy', 'surplus' => 'Surplus'] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['stock_state'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-4 col-md-12 d-flex gap-2">
                    @if ($selectedChannelId)
                        <input type="hidden" name="channel_id" value="{{ $selectedChannelId }}">
                    @endif
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-search me-1"></i>Review
                    </button>
                    <a href="{{ route('erp.inventory.index', ['channel_id' => $selectedChannelId]) }}" class="btn btn-light">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                    <a href="{{ route('products') }}" class="btn btn-outline-primary">
                        <i class="ti ti-box-seam me-1"></i>Products
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <div>
                <h5 class="mb-0">SKU Inventory Position</h5>
                <span class="text-muted small">
                    Showing {{ number_format($inventoryRows->firstItem() ?? 0) }} to {{ number_format($inventoryRows->lastItem() ?? 0) }} of {{ number_format($inventoryRows->total()) }} variants
                </span>
            </div>
            <span class="badge bg-light text-dark border">{{ number_format($stats['total_skus']) }} synced SKUs</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Product</th>
                            <th>Channel</th>
                            <th>SKU</th>
                            <th class="text-end">Shopify Qty</th>
                            <th class="text-end">Ledger Qty</th>
                            <th class="text-end">Reserved</th>
                            <th class="text-end">Open Demand</th>
                            <th class="text-end">Available</th>
                            <th>Health</th>
                            <th>Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inventoryRows as $variant)
                            @php
                                $stateClass = match ($variant->inventory_state) {
                                    'critical' => 'danger',
                                    'low' => 'warning',
                                    'reserved' => 'info',
                                    'surplus' => 'primary',
                                    default => 'success',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($variant->product?->image_url)
                                            <span class="avatar avatar-md">
                                                <img src="{{ $variant->product->image_url }}" alt="{{ $variant->product->name }}" class="rounded" loading="lazy">
                                            </span>
                                        @else
                                            <span class="avatar avatar-md bg-light text-muted rounded">
                                                <i class="ti ti-photo"></i>
                                            </span>
                                        @endif
                                        <div>
                                            <div class="fw-semibold">{{ $variant->product?->name ?? 'Product deleted' }}</div>
                                            <div class="text-muted small">{{ $variant->name ?: $variant->product?->product_type ?: 'Default variant' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $variant->channel?->displayName() ?? 'Unassigned' }}</td>
                                <td>
                                    <span class="fw-semibold">{{ $variant->sku ?: '-' }}</span>
                                    @if ($variant->shopify_variant_id)
                                        <div class="text-muted small">#{{ $variant->shopify_variant_id }}</div>
                                    @endif
                                </td>
                                <td class="text-end">{{ $variant->shopify_quantity === null ? '-' : number_format($variant->shopify_quantity) }}</td>
                                <td class="text-end">{{ number_format($variant->ledger_quantity) }}</td>
                                <td class="text-end">{{ number_format($variant->reserved_quantity) }}</td>
                                <td class="text-end">{{ number_format($variant->committed_quantity) }}</td>
                                <td class="text-end fw-bold">{{ number_format($variant->available_quantity) }}</td>
                                <td>
                                    <span class="badge bg-{{ $stateClass }}">{{ str($variant->inventory_state)->replace('_', ' ')->title() }}</span>
                                </td>
                                <td>{{ $variant->updated_at?->format('d M Y, h:i A') ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-4">No inventory matched the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($inventoryRows->hasPages())
            <div class="card-footer">
                {{ $inventoryRows->links() }}
            </div>
        @endif
    </div>
@endsection
