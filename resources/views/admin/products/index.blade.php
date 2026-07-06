@extends('admin.layouts.app')

@section('page-title', 'Products')
@section('page-subtitle', '')

@section('page-actions')
    @if (user_can('settings.integrations'))
    <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#productCreateModal">
        <i class="ti ti-plus me-1"></i>Add Product
    </button>
    <form method="POST" action="{{ route('products.sync-shopify') }}">
        @csrf
        <button type="submit" class="btn btn-primary">
            <i class="ti ti-brand-shopify me-1"></i>Sync Shopify Catalog
        </button>
    </form>
    @endif
    {{-- <a href="{{ route('settings.integrations') }}" class="btn btn-outline-primary">
        <i class="ti ti-plug-connected me-1"></i>Integration Settings
    </a> --}}
@endsection

@section('content')
    <style>
        .product-editor-section {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #fff;
            padding: 16px;
        }

        .product-editor-section__head {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 14px;
        }

        .product-editor-section__head--split {
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }

        .product-editor-section__head h6 {
            margin: 0;
            font-weight: 700;
            color: #111827;
        }

        .product-editor-section__head p {
            margin: 2px 0 0;
            color: #667085;
        }

        .product-editor-icon {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #ecfeff;
            color: #0e7490;
            flex: 0 0 38px;
            font-size: 20px;
        }

        .product-variant-list {
            display: grid;
            gap: 10px;
        }

        .product-variant-card {
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            background: #f8fafc;
            padding: 12px;
            transition: border-color .15s ease, box-shadow .15s ease;
        }

        .product-variant-card:focus-within {
            border-color: #38bdf8;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, .15);
        }

        .product-variant-card__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .product-variant-card__head strong {
            display: block;
            color: #111827;
            font-size: 14px;
        }

        .product-variant-card__head span {
            display: block;
            color: #667085;
            font-size: 12px;
        }

        .product-variant-card.is-removing {
            opacity: .5;
            background: #fff1f2;
            border-color: #fecdd3;
        }

        .product-editor .form-label {
            font-size: 12px;
            font-weight: 700;
            color: #344054;
            margin-bottom: 4px;
        }

        @media (max-width: 767.98px) {
            .product-editor-section__head--split {
                align-items: stretch;
                flex-direction: column;
            }
        }
    </style>

    <div class="alert alert-info border-0 shadow-sm">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <strong>Catalog commercial defaults:</strong>
                GST {{ number_format((float) $defaults['gst_rate'], 2) }}%,
                {{ $defaults['tax_included'] ? 'prices include GST' : 'prices exclude GST' }}.
            </div>
            <a href="{{ route('settings.integrations') }}" class="btn btn-sm btn-outline-primary">
                <i class="ti ti-settings me-1"></i>Product Settings
            </a>
        </div>
    </div>

    <div class="row">
        <x-admin.stat-card label="Products" :value="$stats['total_products']" icon="ti ti-package" color="primary" />
        <x-admin.stat-card label="Active" :value="$stats['active_products']" icon="ti ti-circle-check" color="success" />
        <x-admin.stat-card label="Draft" :value="$stats['draft_products']" icon="ti ti-alert-circle" color="warning" />
        <x-admin.stat-card label="Variants" :value="$stats['total_variants']" icon="ti ti-versions" color="info" />
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('products') }}" class="row g-2 align-items-end">
                <div class="col-lg-5 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Name, SKU, HSN, Shopify ID">
                </div>
                <div class="col-lg-3 col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Active</option>
                        <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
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
                            <th>HSN</th>
                            <th>Variants</th>
                            <th>Price Range</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $sno = 1;
                        @endphp
                        @forelse ($products as $product)
                            @php
                                $prices = $product->variants->pluck('price')->filter(fn ($price) => (float) $price > 0);
                                $currency = $product->variants
                                    ->map(fn ($variant) => data_get($variant->meta, 'price.currencyCode'))
                                    ->filter()
                                    ->first() ?? 'INR';
                                $statusClass = match ($product->status) {
                                    'active' => 'success',
                                    'draft' => 'warning',
                                    'deleted' => 'danger',
                                    default => 'secondary',
                                };
                                $primaryHsn = $product->variants->pluck('hsn_code')->filter()->first() ?: $product->hsn_code;
                                $variants = $product->variants
                                    ->map(fn ($variant) => [
                                        'name' => $variant->name ?: 'Default variant',
                                        'sku' => $variant->sku,
                                        'hsn_code' => $variant->hsn_code ?: $product->hsn_code,
                                        'gst_rate' => $variant->gst_rate,
                                        'tax_included' => $variant->tax_included,
                                        'shopify_variant_id' => $variant->shopify_variant_id,
                                        'price' => number_format((float) $variant->price, 2),
                                        'currency' => data_get($variant->meta, 'price.currencyCode') ?: $currency,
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
                                        {{ collect([$product->vendor, $product->product_type])->filter()->join(' / ') ?: ($product->variants->pluck('name')->filter()->unique()->take(2)->join(' / ') ?: 'Default variant') }}
                                    </div>
                                </td>
                                <td><span class="text-muted">{{ $product->shopify_product_id ?: '-' }}</span></td>
                                <td>{{ $product->sku ?: $product->variants->pluck('sku')->filter()->first() ?? '-' }}</td>
                                <td>{{ $primaryHsn ?: '-' }}</td>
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
                                <td>
                                    <span class="badge bg-{{ $statusClass }}">{{ str($product->status)->title() }}</span>
                                </td>
                                <td>{{ $product->updated_at?->format('d M Y, h:i A') ?? '-' }}</td>
                                <td>
                                    @if (user_can('settings.integrations'))
                                        <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#productEditModal{{ $product->id }}">
                                            <i class="ti ti-edit"></i>
                                        </button>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">No products synced yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    @php
        $emptyVariantRows = collect([null]);
    @endphp

    @if (user_can('settings.integrations'))
        <div class="modal fade" id="productCreateModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl">
                <form method="POST" action="{{ route('products.store') }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title">Add Product</h5>
                            <p class="text-muted mb-0">Create CRM catalog products with variant HSN and GST details.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @include('admin.products.partials.commercial-form', ['product' => null, 'variants' => $emptyVariantRows, 'defaults' => $defaults])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Save Product</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @foreach ($products as $product)
        @if (user_can('settings.integrations'))
            <div class="modal fade" id="productEditModal{{ $product->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-xl">
                    <form method="POST" action="{{ route('products.update', $product) }}" class="modal-content">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Edit Product</h5>
                                <p class="text-muted mb-0">{{ $product->name }}</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @include('admin.products.partials.commercial-form', ['product' => $product, 'variants' => $product->variants, 'defaults' => $defaults])
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Update Product</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach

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
                                    <th>HSN</th>
                                    <th>GST</th>
                                    <th>Shopify Variant ID</th>
                                    <th>Price</th>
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
                        cell.colSpan = 8;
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
                            row.appendChild(textCell(variant.hsn_code));
                            row.appendChild(textCell(variant.gst_rate !== null && variant.gst_rate !== undefined && variant.gst_rate !== '' ? `${Number(variant.gst_rate).toFixed(2)}% ${variant.tax_included ? 'Incl' : 'Excl'}` : '-'));
                            row.appendChild(textCell(variant.shopify_variant_id));
                            row.appendChild(textCell(`${variant.currency || 'INR'} ${variant.price || '0.00'}`));
                            row.appendChild(textCell(variant.weight));
                            variantsListElement.appendChild(row);
                        });
                    }

                    bootstrap.Modal.getOrCreateInstance(modalElement).show();
                });
            });

            document.querySelectorAll('[data-product-editor]').forEach(function(editor) {
                const list = editor.querySelector('[data-variant-list]');
                const template = editor.querySelector('[data-variant-template]');
                const addButton = editor.querySelector('[data-add-variant]');

                function refreshVariantTitle(row) {
                    const title = row.querySelector('.product-variant-card__head strong');
                    const subtitle = row.querySelector('.product-variant-card__head span');
                    const nameInput = row.querySelector('input[name$="[name]"]');
                    const skuInput = row.querySelector('input[name$="[sku]"]');

                    if (title) {
                        title.textContent = nameInput?.value?.trim() || 'New variant';
                    }

                    if (subtitle) {
                        subtitle.textContent = skuInput?.value?.trim() || 'SKU pending';
                    }
                }

                function bindRow(row) {
                    row.querySelectorAll('input[name$="[name]"], input[name$="[sku]"]').forEach(function(input) {
                        input.addEventListener('input', function() {
                            refreshVariantTitle(row);
                        });
                    });

                    row.querySelector('[data-remove-variant]')?.addEventListener('click', function() {
                        const idInput = row.querySelector('input[name$="[id]"]');
                        const removeInput = row.querySelector('[data-remove-input]');

                        if (idInput?.value) {
                            const removing = removeInput.value !== '1';
                            removeInput.value = removing ? '1' : '0';
                            row.classList.toggle('is-removing', removing);
                            row.querySelectorAll('input:not([type="hidden"]), select').forEach(function(field) {
                                field.disabled = removing;
                            });
                        } else {
                            row.remove();
                        }
                    });
                }

                editor.querySelectorAll('[data-variant-row]').forEach(bindRow);

                addButton?.addEventListener('click', function() {
                    const index = 'new_' + (Number.parseInt(editor.dataset.nextIndex || '0', 10) + Date.now());
                    editor.dataset.nextIndex = String(Number.parseInt(editor.dataset.nextIndex || '0', 10) + 1);
                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = template.innerHTML.replaceAll('__INDEX__', index).trim();
                    const row = wrapper.firstElementChild;
                    list.appendChild(row);
                    bindRow(row);
                    row.querySelector('input[name$="[name]"]')?.focus();
                });
            });
        });
    </script>
@endsection
