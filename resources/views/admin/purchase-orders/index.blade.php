@extends('admin.layouts.app')

@php
    $segmentTitles = [
        'generate' => 'Generate PO',
        'pending' => 'Pending Approval',
        'generated' => 'Generating PO',
        'partial' => 'Partial Approved',
        'complete' => 'Full Approved',
        'purchases' => 'Purchases',
    ];
    $segmentPermissions = [
        'generate' => 'inventory.po.generate',
        'pending' => 'inventory.po.pending',
        'generated' => 'inventory.po.generated',
        'partial' => 'inventory.po.partial',
        'complete' => 'inventory.po.complete',
        'purchases' => 'inventory.po.purchases',
    ];
@endphp

@section('page-title', 'Purchase Orders')
@section('page-subtitle', $segmentTitles[$segment] ?? '')

@section('content')
    {{-- <ul class="nav nav-pills mb-3 flex-wrap gap-2">
        @foreach ($segmentTitles as $key => $label)
            @continue(! user_can($segmentPermissions[$key]))
            <li class="nav-item">
                <a href="{{ route('erp.purchase-orders.index', $key) }}" class="nav-link {{ $segment === $key ? 'active' : '' }}">
                    {{ $label }}
                </a>
            </li>
        @endforeach
    </ul> --}}

    @if ($segment === 'generate' && user_can('inventory.po.generate'))
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0">Generate Purchase Order</h5>
            </div>
            <form method="POST" action="{{ route('erp.purchase-orders.store') }}" id="poForm">
                @csrf
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Vendor <span class="text-danger">*</span></label>
                            <select name="vendor_id" id="poVendorSelect" class="form-select" required>
                                <option value="">Select vendor</option>
                                @foreach ($vendors as $vendor)
                                    <option value="{{ $vendor->id }}">{{ $vendor->company_name ?: $vendor->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">PO Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="Enter PO Name" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Description</label>
                            <input type="text" name="description" class="form-control" placeholder="Enter PO Description">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" class="form-control" rows="2"></textarea>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0">Items</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="poAddItemBtn" disabled>
                            <i class="ti ti-plus me-1"></i>Add Item
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0" id="poItemsTable">
                            <thead class="thead-light">
                                <tr>
                                    <th>Product</th>
                                    <th>Variant</th>
                                    <th style="width:110px;">Qty</th>
                                    <th style="width:130px;">Price</th>
                                    <th style="width:110px;">GST %</th>
                                    <th style="width:50px;"></th>
                                </tr>
                            </thead>
                            <tbody id="poItemsBody">
                                <tr id="poItemsEmptyRow">
                                    <td colspan="6" class="text-center text-muted py-3">Select a vendor to add items.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary"><i class="ti ti-send me-1"></i>Submit for Approval</button>
                </div>
            </form>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const vendorSelect = document.getElementById('poVendorSelect');
                const addBtn = document.getElementById('poAddItemBtn');
                const itemsBody = document.getElementById('poItemsBody');
                const emptyRow = document.getElementById('poItemsEmptyRow');
                const poProductsUrlTemplate = "{{ route('erp.vendors.po-products', ['vendor' => '__VENDOR__']) }}";
                let vendorProducts = [];
                let rowIndex = 0;

                function initSelect2(select, placeholder) {
                    if (!window.jQuery || !jQuery.fn.select2) {
                        return;
                    }

                    const $select = jQuery(select);
                    if ($select.hasClass('select2-hidden-accessible')) {
                        $select.select2('destroy');
                    }

                    $select.select2({
                        width: '100%',
                        allowClear: true,
                        placeholder: placeholder || 'Select an option',
                    });
                }

                initSelect2(vendorSelect, 'Select vendor');

                function buildProductOptions(select) {
                    select.innerHTML = '<option value="">Select product</option>' +
                        vendorProducts.map(function (p) {
                            return '<option value="' + p.id + '">' + p.name + '</option>';
                        }).join('');
                    initSelect2(select, 'Select product');
                }

                function buildVariantOptions(select, productId) {
                    const product = vendorProducts.find(function (p) { return String(p.id) === String(productId); });
                    const variants = product ? product.variants : [];
                    select.innerHTML = '<option value="">Select variant</option>' +
                        variants.map(function (v) {
                            const label = v.name + (v.sku ? ' (' + v.sku + ')' : '');
                            return '<option value="' + v.id + '" data-price="' + (v.price ?? 0) + '" data-gst="' + (v.gst_rate ?? 0) + '">' + label + '</option>';
                        }).join('');
                    initSelect2(select, 'Select variant');
                }

                function addRow() {
                    if (!vendorProducts.length) {
                        return;
                    }

                    const index = rowIndex++;
                    if (emptyRow.parentNode) {
                        emptyRow.remove();
                    }

                    const row = document.createElement('tr');
                    row.innerHTML =
                        '<td><select name="items[' + index + '][product_id]" class="form-select po-product-select" required></select></td>' +
                        '<td><select name="items[' + index + '][product_variant_id]" class="form-select po-variant-select" required></select></td>' +
                        '<td><input type="number" min="1" name="items[' + index + '][qty]" class="form-control" value="1" required></td>' +
                        '<td><input type="number" min="0" step="0.01" name="items[' + index + '][price]" class="form-control po-price-input" required></td>' +
                        '<td><input type="number" min="0" max="100" step="0.01" name="items[' + index + '][gst_rate]" class="form-control po-gst-input" value="0"></td>' +
                        '<td><button type="button" class="btn btn-sm btn-light text-danger po-remove-row"><i class="ti ti-x"></i></button></td>';
                    itemsBody.appendChild(row);

                    const productSelect = row.querySelector('.po-product-select');
                    const variantSelect = row.querySelector('.po-variant-select');
                    const priceInput = row.querySelector('.po-price-input');
                    const gstInput = row.querySelector('.po-gst-input');

                    buildProductOptions(productSelect);
                    initSelect2(variantSelect, 'Select variant');

                    jQuery(productSelect).on('change', function () {
                        buildVariantOptions(variantSelect, productSelect.value);
                    });

                    jQuery(variantSelect).on('change', function () {
                        const option = variantSelect.selectedOptions[0];
                        if (option) {
                            priceInput.value = option.dataset.price || 0;
                            gstInput.value = option.dataset.gst || 0;
                        }
                    });

                    row.querySelector('.po-remove-row').addEventListener('click', function () {
                        row.remove();
                        if (!itemsBody.children.length) {
                            itemsBody.appendChild(emptyRow);
                        }
                    });
                }

                addBtn.addEventListener('click', addRow);

                jQuery(vendorSelect).on('change', function () {
                    itemsBody.innerHTML = '';
                    itemsBody.appendChild(emptyRow);
                    vendorProducts = [];
                    addBtn.disabled = true;

                    if (!vendorSelect.value) {
                        return;
                    }

                    fetch(poProductsUrlTemplate.replace('__VENDOR__', vendorSelect.value), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (data) {
                            vendorProducts = data.products || [];
                            addBtn.disabled = vendorProducts.length === 0;
                            emptyRow.querySelector('td').textContent = vendorProducts.length
                                ? 'Click "Add Item" to add a line.'
                                : 'This vendor has no allocated products. Allocate products first.';
                        });
                });
            });
        </script>
    @endif
    @if ($segment === 'purchases' && user_can('inventory.po.mrn'))
        @include('admin.purchase-orders.partials.purchases-form', ['vendors' => $vendors, 'warehouses' => $warehouses])
    @elseif ($segment !== 'generate')
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">{{ $segmentTitles[$segment] ?? 'Purchase Orders' }}</h5>
            </div>
            <div class="card-body p-0">
                @include('admin.purchase-orders.partials.list', ['purchaseOrders' => $purchaseOrders])
            </div>
        </div>
    @endif
@endsection
