@extends('admin.layouts.app')

@section('page-title', 'Purchase Return')
@section('page-subtitle', '')

@section('content')
    @if (user_can('inventory.purchase_return.add'))
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0">Add Purchase Return</h5>
            </div>
            <form method="POST" action="{{ route('erp.purchase-returns.store') }}" id="returnForm">
                @csrf
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Vendor <span class="text-danger">*</span></label>
                            <select name="vendor_id" id="returnVendorSelect" class="form-select" required>
                                <option value="">Select vendor</option>
                                @foreach ($vendors as $vendor)
                                    <option value="{{ $vendor->id }}">{{ $vendor->company_name ?: $vendor->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">MRN (Invoice) <span class="text-danger">*</span></label>
                            <select name="mrn_id" id="returnMrnSelect" class="form-select" required disabled>
                                <option value="">Select vendor first</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Return Date <span class="text-danger">*</span></label>
                            <input type="date" name="return_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Remarks</label>
                            <input type="text" name="remarks" class="form-control">
                        </div>
                    </div>

                    <h6>Items</h6>
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0" id="returnItemsTable">
                            <thead class="thead-light">
                                <tr>
                                    <th style="width:50px;"></th>
                                    <th>Product</th>
                                    <th>Returnable Qty</th>
                                    <th style="width:130px;">Return Qty</th>
                                </tr>
                            </thead>
                            <tbody id="returnItemsBody">
                                <tr id="returnItemsEmptyRow">
                                    <td colspan="4" class="text-center text-muted py-3">Select a vendor and MRN to view returnable items.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary"><i class="ti ti-arrow-back-up me-1"></i>Save Purchase Return</button>
                </div>
            </form>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const vendorSelect = document.getElementById('returnVendorSelect');
                const mrnSelect = document.getElementById('returnMrnSelect');
                const itemsBody = document.getElementById('returnItemsBody');
                const emptyRow = document.getElementById('returnItemsEmptyRow');
                const vendorMrnsUrlTemplate = "{{ route('erp.purchase-returns.vendor-mrns', ['vendor' => '__VENDOR__']) }}";
                const mrnItemsUrlTemplate = "{{ route('erp.purchase-returns.mrn-returnable-items', ['mrn' => '__MRN__']) }}";
                let rowIndex = 0;

                function resetItems(message) {
                    itemsBody.innerHTML = '';
                    emptyRow.querySelector('td').textContent = message;
                    itemsBody.appendChild(emptyRow);
                }

                vendorSelect.addEventListener('change', function () {
                    mrnSelect.innerHTML = '<option value="">Loading...</option>';
                    mrnSelect.disabled = true;
                    resetItems('Select a vendor and MRN to view returnable items.');

                    if (!vendorSelect.value) {
                        mrnSelect.innerHTML = '<option value="">Select vendor first</option>';
                        return;
                    }

                    fetch(vendorMrnsUrlTemplate.replace('__VENDOR__', vendorSelect.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            const mrns = data.mrns || [];
                            mrnSelect.innerHTML = '<option value="">Select MRN</option>' +
                                mrns.map(function (m) { return '<option value="' + m.id + '">' + m.mrn_number + ' (Invoice: ' + m.invoice_no + ')</option>'; }).join('');
                            mrnSelect.disabled = mrns.length === 0;
                            if (!mrns.length) {
                                mrnSelect.innerHTML = '<option value="">No returnable receipts for this vendor</option>';
                            }
                        });
                });

                mrnSelect.addEventListener('change', function () {
                    rowIndex = 0;
                    resetItems('Loading items...');

                    if (!mrnSelect.value) {
                        resetItems('Select a vendor and MRN to view returnable items.');
                        return;
                    }

                    fetch(mrnItemsUrlTemplate.replace('__MRN__', mrnSelect.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            const items = (data.items || []).filter(function (item) { return item.returnable_qty > 0; });
                            itemsBody.innerHTML = '';

                            if (!items.length) {
                                resetItems('Nothing available to return for this MRN.');
                                return;
                            }

                            items.forEach(function (item) {
                                const index = rowIndex++;
                                const row = document.createElement('tr');
                                row.innerHTML =
                                    '<td><input type="checkbox" class="form-check-input return-item-toggle" checked></td>' +
                                    '<td>' + item.product_name + (item.variant_name ? ' - ' + item.variant_name : '') + (item.sku ? ' (' + item.sku + ')' : '') +
                                        '<input type="hidden" name="items[' + index + '][mrn_item_id]" value="' + item.id + '"></td>' +
                                    '<td>' + item.returnable_qty + '</td>' +
                                    '<td><input type="number" min="1" max="' + item.returnable_qty + '" name="items[' + index + '][qty]" class="form-control" value="' + item.returnable_qty + '"></td>';
                                itemsBody.appendChild(row);

                                const checkbox = row.querySelector('.return-item-toggle');
                                const qtyInput = row.querySelector('input[type="number"]');
                                checkbox.addEventListener('change', function () {
                                    qtyInput.disabled = !checkbox.checked;
                                    qtyInput.required = checkbox.checked;
                                    if (!checkbox.checked) {
                                        row.querySelector('input[type="hidden"]').disabled = true;
                                    } else {
                                        row.querySelector('input[type="hidden"]').disabled = false;
                                    }
                                });
                            });
                        });
                });
            });
        </script>
    @endif

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Return Challans</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable">
                    <thead class="thead-light">
                        <tr>
                            <th>Return #</th>
                            <th>Vendor</th>
                            <th>MRN #</th>
                            <th>Return Date</th>
                            <th>Items</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchaseReturns as $return)
                            <tr>
                                <td>{{ $return->return_number }}</td>
                                <td>{{ $return->vendor->company_name ?: $return->vendor->name }}</td>
                                <td>{{ $return->mrn->mrn_number }}</td>
                                <td>{{ $return->return_date?->format('d M Y') }}</td>
                                <td>{{ $return->items->sum('qty') }}</td>
                                <td>
                                    @if (user_can('inventory.purchase_return.challan'))
                                        <a href="{{ route('erp.purchase-returns.show', $return) }}" class="btn btn-sm btn-light border">
                                            <i class="ti ti-eye"></i>
                                        </a>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
