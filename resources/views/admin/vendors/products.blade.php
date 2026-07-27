@extends('admin.layouts.app')

@section('page-title', 'Allocate Products')
@section('page-subtitle', $vendor->name)

@section('page-actions')
    <a href="{{ route('erp.vendors.index') }}" class="btn btn-light border">
        <i class="ti ti-arrow-left me-1"></i>Back to Vendors
    </a>
@endsection

@section('content')
    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <div>
                <h5 class="mb-0">{{ $vendor->company_name ?: $vendor->name }}</h5>
                <p class="text-muted mb-0 small">Select the products this vendor supplies. Only allocated products can be added to a purchase order for this vendor.</p>
            </div>
            <input type="search" id="vendorProductSearch" class="form-control" style="max-width: 260px;" placeholder="Search products">
        </div>
        <form method="POST" action="{{ route('erp.vendors.products.sync', $vendor) }}">
            @csrf
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 65vh; overflow-y: auto;">
                    <table class="table align-middle mb-0" id="vendorProductTable">
                        <thead class="thead-light" style="position: sticky; top: 0; z-index: 1;">
                            <tr>
                                <th style="width: 50px;">
                                    <input type="checkbox" class="form-check-input" id="vendorProductSelectAll">
                                </th>
                                <th>Product</th>
                                <th>SKU</th>
                                <th>Type</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($products as $product)
                                <tr data-search="{{ strtolower($product->name.' '.$product->sku) }}">
                                    <td>
                                        <input type="checkbox" class="form-check-input vendor-product-checkbox" name="product_id[]" value="{{ $product->id }}"
                                            @checked(in_array($product->id, $allocatedProductIds, true))>
                                    </td>
                                    <td class="fw-semibold">{{ $product->name }}</td>
                                    <td>{{ $product->sku ?: '-' }}</td>
                                    <td>{{ $product->product_type ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">No active products available.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <span class="text-muted small me-auto align-self-center" id="vendorProductCount"></span>
                <button type="submit" class="btn btn-primary">
                    <i class="ti ti-device-floppy me-1"></i>Save Allocation
                </button>
            </div>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const table = document.getElementById('vendorProductTable');
            const searchInput = document.getElementById('vendorProductSearch');
            const selectAll = document.getElementById('vendorProductSelectAll');
            const countLabel = document.getElementById('vendorProductCount');
            const checkboxes = Array.from(table.querySelectorAll('.vendor-product-checkbox'));

            function updateCount() {
                const checked = checkboxes.filter(function (cb) { return cb.checked; }).length;
                countLabel.textContent = checked + ' product(s) selected';
            }

            searchInput.addEventListener('input', function () {
                const term = searchInput.value.trim().toLowerCase();
                table.querySelectorAll('tbody tr[data-search]').forEach(function (row) {
                    row.style.display = row.dataset.search.includes(term) ? '' : 'none';
                });
            });

            selectAll.addEventListener('change', function () {
                checkboxes.forEach(function (cb) {
                    if (cb.closest('tr').style.display !== 'none') {
                        cb.checked = selectAll.checked;
                    }
                });
                updateCount();
            });

            checkboxes.forEach(function (cb) {
                cb.addEventListener('change', updateCount);
            });

            updateCount();
        });
    </script>
@endsection
