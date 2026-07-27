<div class="card mb-3">
    <div class="card-header">
        <h5 class="mb-0">Purchases</h5>
    </div>
    <form method="POST" action="{{ route('erp.mrn.store') }}" id="mrnForm">
        @csrf
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label">Vendor <span class="text-danger">*</span></label>
                    <select name="vendor_id" id="mrnVendorSelect" class="form-select" required>
                        <option value="">Select an option</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}">{{ $vendor->company_name ?: $vendor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">PO</label>
                    <select name="purchase_order_id" id="mrnPoSelect" class="form-select" disabled>
                        <option value="">Select vendor first</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Invoice No <span class="text-danger">*</span></label>
                    <input type="text" name="invoice_no" class="form-control" placeholder="Enter Invoice No." required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Invoice Date <span class="text-danger">*</span></label>
                    <input type="date" name="invoice_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Received Material Date <span class="text-danger">*</span></label>
                    <input type="date" name="received_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Description</label>
                    <input type="text" name="remarks" class="form-control" placeholder="Enter Description">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Warehouse <span class="text-danger">*</span></label>
                    <select name="warehouse_id" class="form-select" required>
                        <option value="">Select an option</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="row g-3 align-items-end mb-3 border-top pt-3">
                <div class="col-md-4">
                    <label class="form-label">Product</label>
                    <select id="mrnProductSelect" class="form-select" disabled>
                        <option value="">Select an option</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Variant</label>
                    <select id="mrnVariantSelect" class="form-select" disabled>
                        <option value="">Select an option</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Qty</label>
                    <input type="number" min="1" id="mrnQtyInput" class="form-control" value="1" disabled>
                </div>
                <div class="col-md-3">
                    <label class="form-label d-block">Add</label>
                    <button type="button" class="btn btn-success" id="mrnAddItemBtn" disabled>
                        <i class="ti ti-plus me-1"></i>Add
                    </button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0" id="mrnItemsTable">
                    <thead class="thead-light">
                        <tr>
                            <th style="width:60px;">S.No</th>
                            <th>Product</th>
                            <th style="width:120px;">Actual Qty</th>
                            <th style="width:120px;">Received Qty</th>
                            <th style="width:110px;">Qty</th>
                            <th style="width:50px;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="mrnItemsBody">
                        <tr id="mrnItemsEmptyRow">
                            <td colspan="6" class="text-center text-muted py-3">Select a vendor to receive stock.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end">
            <button type="submit" class="btn btn-primary"><i class="ti ti-package-import me-1"></i>Save</button>
        </div>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const vendorSelect = document.getElementById('mrnVendorSelect');
        const poSelect = document.getElementById('mrnPoSelect');
        const productSelect = document.getElementById('mrnProductSelect');
        const variantSelect = document.getElementById('mrnVariantSelect');
        const qtyInput = document.getElementById('mrnQtyInput');
        const addBtn = document.getElementById('mrnAddItemBtn');
        const itemsBody = document.getElementById('mrnItemsBody');
        const emptyRow = document.getElementById('mrnItemsEmptyRow');
        const openPoUrlTemplate = "{{ route('erp.mrn.vendor-open-purchase-orders', ['vendor' => '__VENDOR__']) }}";
        const poProductsUrlTemplate = "{{ route('erp.vendors.po-products', ['vendor' => '__VENDOR__']) }}";

        let openPurchaseOrders = [];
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

        initSelect2(vendorSelect, 'Select an option');
        initSelect2(poSelect, 'Select vendor first');
        initSelect2(productSelect, 'Select an option');
        initSelect2(variantSelect, 'Select an option');

        function resetItems(message) {
            itemsBody.innerHTML = '';
            emptyRow.querySelector('td').textContent = message;
            itemsBody.appendChild(emptyRow);
        }

        function renumberRows() {
            itemsBody.querySelectorAll('.mrn-row-no').forEach(function (cell, i) {
                cell.textContent = i + 1;
            });
        }

        function setManualControlsEnabled(enabled) {
            productSelect.disabled = !enabled;
            variantSelect.disabled = !enabled;
            qtyInput.disabled = !enabled;
            addBtn.disabled = !enabled;
        }

        function fillProductSelect() {
            productSelect.innerHTML = '<option value="">Select an option</option>' +
                vendorProducts.map(function (p) { return '<option value="' + p.id + '">' + p.name + '</option>'; }).join('');
            variantSelect.innerHTML = '<option value="">Select an option</option>';
            initSelect2(productSelect, 'Select an option');
            initSelect2(variantSelect, 'Select an option');
        }

        jQuery(productSelect).on('change', function () {
            const product = vendorProducts.find(function (p) { return String(p.id) === String(productSelect.value); });
            const variants = product ? product.variants : [];
            variantSelect.innerHTML = '<option value="">Select an option</option>' +
                variants.map(function (v) {
                    return '<option value="' + v.id + '" data-price="' + (v.price ?? 0) + '">' + v.name + (v.sku ? ' (' + v.sku + ')' : '') + '</option>';
                }).join('');
            initSelect2(variantSelect, 'Select an option');
        });

        function addManualRow() {
            if (!productSelect.value || !variantSelect.value) {
                alert('Please select a product and variant.');
                return;
            }

            const product = vendorProducts.find(function (p) { return String(p.id) === String(productSelect.value); });
            const variantOption = variantSelect.selectedOptions[0];
            const qty = parseInt(qtyInput.value, 10) || 1;
            const price = variantOption ? (variantOption.dataset.price || 0) : 0;
            const index = rowIndex++;

            if (emptyRow.parentNode) {
                emptyRow.remove();
            }

            const row = document.createElement('tr');
            row.innerHTML =
                '<td class="mrn-row-no"></td>' +
                '<td>' + product.name + ' - ' + variantOption.textContent +
                    '<input type="hidden" name="items[' + index + '][product_id]" value="' + productSelect.value + '">' +
                    '<input type="hidden" name="items[' + index + '][product_variant_id]" value="' + variantSelect.value + '">' +
                    '<input type="hidden" name="items[' + index + '][price]" value="' + price + '"></td>' +
                '<td class="text-muted text-center">-</td>' +
                '<td class="text-muted text-center">-</td>' +
                '<td><input type="number" min="1" name="items[' + index + '][qty]" class="form-control" value="' + qty + '" required></td>' +
                '<td><button type="button" class="btn btn-sm btn-light text-danger mrn-remove-row"><i class="ti ti-x"></i></button></td>';
            itemsBody.appendChild(row);

            row.querySelector('.mrn-remove-row').addEventListener('click', function () {
                row.remove();
                if (!itemsBody.children.length) {
                    itemsBody.appendChild(emptyRow);
                }
                renumberRows();
            });

            productSelect.value = '';
            variantSelect.innerHTML = '<option value="">Select an option</option>';
            initSelect2(productSelect, 'Select an option');
            initSelect2(variantSelect, 'Select an option');
            qtyInput.value = 1;

            renumberRows();
        }

        function loadPoItems(poId) {
            const po = openPurchaseOrders.find(function (p) { return String(p.id) === String(poId); });
            itemsBody.innerHTML = '';

            if (!po || !po.items.length) {
                resetItems('This purchase order has no pending items.');
                return;
            }

            po.items.forEach(function (item) {
                const index = rowIndex++;
                const row = document.createElement('tr');
                row.innerHTML =
                    '<td class="mrn-row-no"></td>' +
                    '<td>' + item.product_name + (item.variant_name ? ' - ' + item.variant_name : '') + (item.sku ? ' (' + item.sku + ')' : '') +
                        '<input type="hidden" name="items[' + index + '][product_id]" value="' + item.product_id + '">' +
                        '<input type="hidden" name="items[' + index + '][product_variant_id]" value="' + item.product_variant_id + '">' +
                        '<input type="hidden" name="items[' + index + '][purchase_order_item_id]" value="' + item.id + '">' +
                        '<input type="hidden" name="items[' + index + '][price]" value="' + item.price + '"></td>' +
                    '<td class="text-center">' + item.qty + '</td>' +
                    '<td class="text-center">' + item.received_qty + '</td>' +
                    '<td><input type="number" min="1" max="' + item.pending_qty + '" name="items[' + index + '][qty]" class="form-control" value="' + item.pending_qty + '" required></td>' +
                    '<td class="text-muted small text-center">-</td>';
                itemsBody.appendChild(row);
            });

            renumberRows();
        }

        addBtn.addEventListener('click', addManualRow);

        jQuery(poSelect).on('change', function () {
            rowIndex = 0;
            if (poSelect.value) {
                loadPoItems(poSelect.value);
            } else {
                resetItems(vendorProducts.length ? 'Select a product above to add a line.' : 'This vendor has no allocated products.');
            }
        });

        jQuery(vendorSelect).on('change', function () {
            rowIndex = 0;
            openPurchaseOrders = [];
            vendorProducts = [];
            poSelect.innerHTML = '<option value="">No Purchase Order (manual receipt)</option>';
            poSelect.disabled = true;
            initSelect2(poSelect, 'Select vendor first');
            setManualControlsEnabled(false);
            fillProductSelect();
            resetItems('Select a vendor to receive stock.');

            if (!vendorSelect.value) {
                return;
            }

            Promise.all([
                fetch(openPoUrlTemplate.replace('__VENDOR__', vendorSelect.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { return r.json(); }),
                fetch(poProductsUrlTemplate.replace('__VENDOR__', vendorSelect.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { return r.json(); }),
            ]).then(function (results) {
                openPurchaseOrders = results[0].purchase_orders || [];
                vendorProducts = results[1].products || [];

                poSelect.disabled = false;
                openPurchaseOrders.forEach(function (po) {
                    const option = document.createElement('option');
                    option.value = po.id;
                    option.textContent = po.po_number;
                    poSelect.appendChild(option);
                });
                initSelect2(poSelect, 'No Purchase Order (manual receipt)');

                setManualControlsEnabled(vendorProducts.length > 0);
                fillProductSelect();
                resetItems(vendorProducts.length ? 'Select a purchase order to auto-fill pending items, or select a product above to add a line.' : 'This vendor has no open purchase orders or allocated products.');
            });
        });
    });
</script>
