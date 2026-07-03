@extends('admin.layouts.app')

@section('page-title', 'Products')
@section('page-subtitle', '')

@section('page-actions')
    <a href="#manualProductForm" class="btn btn-outline-primary">
        <i class="ti ti-plus me-1"></i>Add Product
    </a>
    @if (user_can('settings.integrations'))
    <form method="POST" action="{{ route('products.sync-shopify') }}">
        @csrf
        <button type="submit" class="btn btn-primary">
            <i class="ti ti-brand-shopify me-1"></i>Sync Shopify Products
        </button>
    </form>
    @endif
    {{-- <a href="{{ route('settings.integrations') }}" class="btn btn-outline-primary">
        <i class="ti ti-plug-connected me-1"></i>Integration Settings
    </a> --}}
@endsection

@section('content')
    <div class="row">
        <x-admin.stat-card label="Products" :value="$stats['total_products']" icon="ti ti-package" color="primary" />
        <x-admin.stat-card label="Active" :value="$stats['active_products']" icon="ti ti-circle-check" color="success" />
        <x-admin.stat-card label="Unavailable" :value="$stats['unavailable_products']" icon="ti ti-alert-circle" color="warning" />
        <x-admin.stat-card label="Variants" :value="$stats['total_variants']" icon="ti ti-versions" color="info" />
    </div>

    <div id="manualProductForm" class="card mb-3">
        <div class="card-body">
            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
                <h5 class="mb-0">Create Product</h5>
                <span class="badge bg-success-transparent text-success">Manual CRM</span>
            </div>
            <form method="POST" action="{{ route('products.store') }}" class="row g-3">
                @csrf
                <div class="col-lg-4 col-md-6">
                    <label class="form-label">Product Name</label>
                    <input type="text" name="name" value="{{ old('name') }}" class="form-control" required>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Channel</label>
                    <select name="channel_id" class="form-select">
                        <option value="">Unassigned</option>
                        @foreach ($channelOptions as $channel)
                            <option value="{{ $channel->id }}" @selected((string) old('channel_id') === (string) $channel->id)>
                                {{ $channel->displayName() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Variant</label>
                    <input type="text" name="variant_name" value="{{ old('variant_name') }}" class="form-control" placeholder="Default">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">SKU</label>
                    <input type="text" name="sku" value="{{ old('sku') }}" class="form-control">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Product Type</label>
                    <input type="text" name="product_type" value="{{ old('product_type') }}" class="form-control">
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label">Price</label>
                    <input type="number" step="0.01" min="0" name="price" value="{{ old('price') }}" class="form-control">
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label">Weight</label>
                    <input type="number" step="0.01" min="0" name="weight" value="{{ old('weight') }}" class="form-control">
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label">Opening Stock</label>
                    <input type="number" min="0" name="initial_stock" value="{{ old('initial_stock', 0) }}" class="form-control">
                </div>
                <div class="col-lg-4 col-md-6">
                    <label class="form-label">Opening Warehouse</label>
                    <select name="warehouse_id" class="form-select">
                        <option value="">No warehouse split</option>
                        @foreach ($warehouseRows as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>
                                {{ $warehouse->name }}{{ $warehouse->channel ? ' - '.$warehouse->channel->displayName() : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-8 col-md-6">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" value="{{ old('description') }}" class="form-control">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i>Create Product
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('products') }}" class="row g-2 align-items-end">
                <div class="col-lg-5 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Name, SKU, Shopify ID">
                </div>
                <div class="col-lg-3 col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Active</option>
                        <option value="unavailable" @selected($filters['status'] === 'unavailable')>Unavailable</option>
                        <option value="deleted" @selected($filters['status'] === 'deleted')>Deleted</option>
                    </select>
                </div>
                <div class="col-lg-4 col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-search me-1"></i>Search
                    </button>
                    <a href="{{ route('products') }}" class="btn btn-light">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

   <div class="card">
        <div class="card-body p-0">
               <div class="table-responsive">
                    <table class="table datatable">
                    <thead class="thead-light">
                        <tr>
                            <th style="width: 70px;">S.No</th>
                            <th style="width: 88px;">Image</th>
                            <th>Product</th>
                            <th>Shopify ID</th>
                            <th>SKU</th>
                            <th>Variants</th>
                            <th>Price Range</th>
                            <th>Available Qty</th>
                            <th>Status</th>
                            <th>Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $sno = 1;
                        @endphp
                        @forelse ($products as $product)
                            @php
                                $prices = $product->variants->pluck('price')->filter(fn ($price) => (float) $price > 0);
                                $quantity = $product->variants->sum(fn ($variant) => (int) data_get($variant->meta, 'quantity_available', 0));
                                $currency = $product->variants
                                    ->map(fn ($variant) => data_get($variant->meta, 'price.currencyCode'))
                                    ->filter()
                                    ->first() ?? 'INR';
                                $statusClass = match ($product->status) {
                                    'active' => 'success',
                                    'unavailable' => 'warning',
                                    'deleted' => 'danger',
                                    default => 'secondary',
                                };
                                $variants = $product->variants
                                    ->map(fn ($variant) => [
                                        'name' => $variant->name ?: 'Default variant',
                                        'sku' => $variant->sku,
                                        'shopify_variant_id' => $variant->shopify_variant_id,
                                        'price' => number_format((float) $variant->price, 2),
                                        'currency' => data_get($variant->meta, 'price.currencyCode') ?: $currency,
                                        'quantity' => (int) data_get($variant->meta, 'quantity_available', 0),
                                        'weight' => $variant->weight,
                                    ])
                                    ->values();
                            @endphp
                            <tr>
                                <td>{{ $sno++ }}</td>
                                <td>
                                    @if ($product->image_url)
                                        <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="product-master-thumb" loading="lazy">
                                    @else
                                        <span class="product-master-thumb-placeholder"><i class="ti ti-photo"></i></span>
                                    @endif
                                </td>
                                <td class="product-name-cell">
                                    <div class="fw-semibold">{{ $product->name }}</div>
                                    <div class="text-muted small">
                                        {{ $product->product_type ?: ($product->variants->pluck('name')->filter()->unique()->take(2)->join(' / ') ?: 'Default variant') }}
                                    </div>
                                </td>
                                <td><span class="text-muted">{{ $product->shopify_product_id ?: '-' }}</span></td>
                                <td>{{ $product->sku ?: $product->variants->pluck('sku')->filter()->first() ?? '-' }}</td>
                                <td>
                                    <button type="button"
                                        class="btn btn-sm btn-outline-primary view-product-variants"
                                        data-product-name="{{ $product->name }}"
                                        data-variants='@json($variants)'>
                                        {{ $product->variants_count }}
                                    </button>
                                </td>
                                <td>
                                    @if ($prices->isEmpty())
                                        -
                                    @elseif ($prices->min() === $prices->max())
                                        {{ $currency }} {{ number_format((float) $prices->min(), 2) }}
                                    @else
                                        {{ $currency }} {{ number_format((float) $prices->min(), 2) }} - {{ number_format((float) $prices->max(), 2) }}
                                    @endif
                                </td>
                                <td>{{ number_format($quantity) }}</td>
                                <td>
                                    <span class="badge bg-{{ $statusClass }}">{{ str($product->status)->title() }}</span>
                                </td>
                                <td>{{ $product->updated_at?->format('d M Y, h:i A') ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-4">No products synced yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <div class="modal fade" id="productVariantsModal" tabindex="-1" aria-labelledby="productVariantsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content">
                <div class="modal-header align-items-start">
                    <div>
                        <h5 class="modal-title" id="productVariantsModalLabel">Product Variants</h5>
                        <p class="text-muted mb-0" id="productVariantsProductName"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                        <table class="table table-bordered table-hover align-middle mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th style="width: 70px;">S.No</th>
                                    <th>Variant</th>
                                    <th>SKU</th>
                                    <th>Shopify Variant ID</th>
                                    <th>Price</th>
                                    <th>Available Qty</th>
                                    <th>Weight</th>
                                </tr>
                            </thead>
                            <tbody id="productVariantsList"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modalElement = document.getElementById('productVariantsModal');
            const productNameElement = document.getElementById('productVariantsProductName');
            const variantsListElement = document.getElementById('productVariantsList');

            function textCell(value, className = '') {
                const cell = document.createElement('td');
                cell.textContent = value === null || value === undefined || value === '' ? '-' : value;

                if (className) {
                    cell.className = className;
                }

                return cell;
            }

            document.querySelectorAll('.view-product-variants').forEach(function(button) {
                button.addEventListener('click', function() {
                    const productName = button.dataset.productName || '';
                    const variants = JSON.parse(button.dataset.variants || '[]');

                    productNameElement.textContent = productName;
                    variantsListElement.innerHTML = '';

                    if (!variants.length) {
                        const row = document.createElement('tr');
                        const cell = document.createElement('td');
                        cell.colSpan = 7;
                        cell.className = 'text-center text-muted';
                        cell.textContent = 'No variants available.';
                        row.appendChild(cell);
                        variantsListElement.appendChild(row);
                    } else {
                        variants.forEach(function(variant, index) {
                            const row = document.createElement('tr');
                            row.appendChild(textCell(index + 1));
                            row.appendChild(textCell(variant.name, 'fw-medium'));
                            row.appendChild(textCell(variant.sku));
                            row.appendChild(textCell(variant.shopify_variant_id));
                            row.appendChild(textCell(`${variant.currency || 'INR'} ${variant.price || '0.00'}`));
                            row.appendChild(textCell(variant.quantity));
                            row.appendChild(textCell(variant.weight));
                            variantsListElement.appendChild(row);
                        });
                    }

                    bootstrap.Modal.getOrCreateInstance(modalElement).show();
                });
            });
        });
    </script>
@endsection
