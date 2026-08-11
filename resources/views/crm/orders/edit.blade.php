@extends('layout.main')

@section('main-section')
    @push('title')
        <title>Edit {{ $order->order_number }}</title>
    @endpush

    @php
        $address = $order->shippingAddress;
        $oldItems = old('items');
        $formItems = is_array($oldItems) && count($oldItems)
            ? collect($oldItems)
            : $order->items->map(function ($item) use ($order) {
                $shopifyLineItem = collect(data_get($order->raw_payload, 'line_items', []))
                    ->first(fn ($lineItem) => (string) data_get($lineItem, 'id') === (string) $item->shopify_line_item_id);
                $shopifyDiscountTotal = data_get($item->raw_payload, 'total_discount');

                if (! is_numeric($shopifyDiscountTotal) || (float) $shopifyDiscountTotal <= 0) {
                    $shopifyDiscountTotal = collect(data_get($item->raw_payload, 'discount_allocations', []))
                        ->sum(fn ($discount) => (float) data_get($discount, 'amount', 0));
                }

                $orderDiscountTotal = (float) ($order->discount_total ?: data_get($order->raw_payload, 'total_discounts', 0));
                $orderSubtotal = (float) ($order->subtotal ?: data_get($order->raw_payload, 'subtotal_price', data_get($order->raw_payload, 'total_line_items_price', 0)));

                if ((float) $shopifyDiscountTotal <= 0 && $item->shopify_line_item_id && $orderDiscountTotal > 0 && $orderSubtotal > 0) {
                    $shopifyDiscountTotal = round(((float) $item->line_total / $orderSubtotal) * $orderDiscountTotal, 2);
                }

                $gstRate = data_get($item->raw_payload, 'tax_percentage', data_get($item->raw_payload, 'tax_lines.0.rate', 0) * 100);

                if ((float) $gstRate <= 0 && (float) $item->tax_total > 0 && (float) $item->line_total > (float) $item->tax_total) {
                    $gstRate = round(((float) $item->tax_total / ((float) $item->line_total - (float) $item->tax_total)) * 100, 2);
                }

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'shopify_line_item_id' => $item->shopify_line_item_id,
                    'original_shopify_product_id' => data_get($shopifyLineItem, 'product_id'),
                    'original_shopify_variant_id' => data_get($shopifyLineItem, 'variant_id'),
                    'original_product_id' => $item->product_id,
                    'original_product_variant_id' => $item->product_variant_id,
                    'name' => $item->name,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount' => data_get($item->raw_payload, 'discount_percent', 0),
                    'gst_rate' => $gstRate,
                    'tax_included' => (bool) data_get($item->raw_payload, 'tax_included', data_get($order->raw_payload, 'taxes_included', true)),
                    'shopify_discount_total' => $shopifyDiscountTotal,
                    'shopify_tax_total' => $item->tax_total,
                ];
            });
        $variantOptions = $products->flatMap(fn ($product) => $product->variants->map(fn ($variant) => [
            'id' => $variant->id,
            'product_id' => $product->id,
            'label' => trim($product->name.' - '.($variant->name ?: $variant->sku ?: 'Default')),
            'name' => $product->name,
            'variant_name' => $variant->name ?: $variant->sku ?: 'Default',
            'sku' => $variant->sku ?: $product->sku,
            'price' => (float) $variant->price,
            'gst_rate' => (float) ($variant->gst_rate ?? $product->gst_rate ?? 0),
            'tax_included' => (bool) ($variant->tax_included ?? $product->tax_included ?? false),
        ]))->values();
        $productOptions = $products->map(fn ($product) => [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
        ])->values();
        $paidBaselineAmount = $order->paidBaselineAmount();
        $latestPaymentLink = $order->paymentLinks->first();
        $paymentOption = old('payment_action', data_get($order->raw_payload, 'payment_option', 'save_only'));
        $paymentOption = in_array($paymentOption, ['pay_now', 'partial_payment', 'pay_later'], true) ? $paymentOption : 'save_only';
        $partialAmount = old('payment_amount', data_get($order->raw_payload, 'partial_payment_requested_amount', data_get($order->raw_payload, 'partial_paid_amount')));
        $syncShopify = (bool) old('sync_shopify', false);
    @endphp

    <div class="page-wrapper">
        <div class="content">
            <div class="page-header">
                <div class="add-item d-flex">
                    <div class="page-title">
                        <h4 class="fw-bold">Edit {{ $order->order_number }}</h4>
                        <h6>{{ $order->customer?->name ?? 'Guest' }}</h6>
                    </div>
                </div>
                <div class="page-btn d-flex gap-2">
                    <a href="{{ route('orders.show', $order) }}" class="btn btn-light">Cancel</a>
                </div>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('orders.update', $order) }}" id="orderEditForm">
                @csrf
                @method('PUT')

                <div class="row g-3">
                    <div class="col-xl-4">
                        <div class="card">
                            <div class="card-header"><h5 class="mb-0">Customer</h5></div>
                            <div class="card-body row g-3">
                                <div class="col-12">
                                    <label class="form-label">Name</label>
                                    <input type="text" name="customer_name" class="form-control" value="{{ old('customer_name', $order->customer?->name) }}" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="customer_email" class="form-control" value="{{ old('customer_email', $order->customer?->email) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Phone</label>
                                    <input type="text" name="customer_phone" class="form-control" value="{{ old('customer_phone', $order->customer?->phone) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Alt Phone</label>
                                    <input type="text" name="customer_alternate_phone" class="form-control" value="{{ old('customer_alternate_phone', $order->customer?->alternate_phone) }}">
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header"><h5 class="mb-0">Shipping Address</h5></div>
                            <div class="card-body row g-3">
                                <div class="col-12">
                                    <label class="form-label">Address 1</label>
                                    <input type="text" name="address1" class="form-control" value="{{ old('address1', $address?->address1) }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Address 2</label>
                                    <input type="text" name="address2" class="form-control" value="{{ old('address2', $address?->address2) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">City</label>
                                    <input type="text" name="city" class="form-control" value="{{ old('city', $address?->city) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">State</label>
                                    <input type="text" name="state" class="form-control" value="{{ old('state', $address?->state) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Country</label>
                                    <input type="text" name="country" class="form-control" value="{{ old('country', $address?->country ?: 'India') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Pincode</label>
                                    <input type="text" name="pincode" class="form-control" value="{{ old('pincode', $address?->pincode) }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-8">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Items</h5>
                                <button type="button" class="btn btn-sm btn-outline-success" id="addOrderItemBtn">
                                    <i class="ti ti-plus me-1"></i>Add Item
                                </button>
                            </div>
                            <div class="card-body">
                                <div id="orderItems" class="d-grid gap-3">
                                    @foreach ($formItems as $index => $item)
                                        @include('crm.orders.partials.edit-item-row', ['index' => $index, 'item' => $item, 'productOptions' => $productOptions, 'variantOptions' => $variantOptions])
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Payment Action</h5>
                                <span class="badge bg-success d-none" id="paymentPaidBadge">Paid</span>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-success d-none" id="paymentPaidNotice">
                                    This order has no new unpaid amount. Payment actions are disabled.
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-6 col-xl-3">
                                        <label class="border rounded p-3 d-block h-100">
                                            <input type="radio" name="payment_action" value="save_only" class="form-check-input me-1 js-payment-action" @checked($paymentOption === 'save_only')>
                                            <strong>Save Only</strong>
                                            <div class="text-muted small mt-1">Update order details without changing payment intent.</div>
                                        </label>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <label class="border rounded p-3 d-block h-100">
                                            <input type="radio" name="payment_action" value="pay_now" class="form-check-input me-1 js-payment-action" @checked($paymentOption === 'pay_now')>
                                            <strong>Pay Now</strong>
                                            <div class="text-muted small mt-1">Generate and send full payment link.</div>
                                        </label>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <label class="border rounded p-3 d-block h-100" id="partialPaymentCard">
                                            <input type="radio" name="payment_action" value="partial_payment" class="form-check-input me-1 js-payment-action" @checked($paymentOption === 'partial_payment')>
                                            <strong>Partial Payment</strong>
                                            <div class="text-muted small mt-1">Generate and send advance payment link.</div>
                                        </label>
                                    </div>
                                    <div class="col-md-6 col-xl-3">
                                        <label class="border rounded p-3 d-block h-100">
                                            <input type="radio" name="payment_action" value="pay_later" class="form-check-input me-1 js-payment-action" @checked($paymentOption === 'pay_later')>
                                            <strong>Pay Later / COD</strong>
                                            <div class="text-muted small mt-1">Keep payment pending and create delivery handoff.</div>
                                        </label>
                                    </div>
                                </div>

                                @if ($order->shopify_order_id && $shopifyOrderEditSyncEnabled)
                                    <div class="border rounded p-3 mt-3 bg-light">
                                        <label class="form-check mb-0">
                                            <input type="hidden" name="sync_shopify" value="0">
                                            <input type="checkbox" name="sync_shopify" value="1" class="form-check-input" @checked($syncShopify)>
                                            <span class="form-check-label fw-semibold">Sync Order Changes to Shopify</span>
                                        </label>
                                        <div class="text-muted small mt-1">Applies product and quantity changes to the Shopify order without changing payment status.</div>
                                    </div>
                                @endif

                                <div class="row g-3 mt-2 payment-link-panel d-none">
                                    <div class="col-md-4">
                                        <label class="form-label" id="paymentAmountLabel">Payment Amount</label>
                                        <input type="number" name="payment_amount" id="paymentAmountInput" class="form-control" value="{{ $partialAmount ? number_format((float) $partialAmount, 2, '.', '') : '' }}" min="1" step="0.01">
                                        <div class="form-text d-none" id="partialPaymentHelp"></div>
                                    </div>
                                    <div class="col-md-8 d-flex align-items-end">
                                        <label class="form-check">
                                            <input type="hidden" name="send_payment_link" value="0">
                                            <input type="checkbox" name="send_payment_link" value="1" class="form-check-input" checked>
                                            <span class="form-check-label">Send payment link by enabled WhatsApp/SMS/email channels</span>
                                        </label>
                                    </div>
                                    <div class="col-12 d-flex align-items-center gap-2">
                                        <button type="button" class="btn btn-outline-success btn-sm" id="sendPaymentLinkBtn">
                                            <i class="ti ti-send me-1"></i>Send Link
                                        </button>
                                        <div class="small" id="sendPaymentLinkFeedback"></div>
                                    </div>
                                </div>

                                    <div class="row g-3 mt-3">
                                        <div class="col-md-4">
                                            <label class="form-label">Shipping Charges</label>
                                            <input type="number" name="shipping_total" id="shippingTotalInput" class="form-control" value="{{ number_format((float) old('shipping_total', $order->shipping_total ?? 0), 2, '.', '') }}" min="0" step="0.01" readonly>
                                        </div>
                                    </div>

                                <div class="border rounded p-3 mt-3 small bg-light" id="orderPaymentSummary">
                                    <div class="row g-2">
                                        <div class="col-md-3"><strong>Edited Order Total:</strong> Rs. <span id="editedOrderTotal">0.00</span></div>
                                        <div class="col-md-3"><strong>Already Paid:</strong> Rs. <span id="alreadyPaidAmount">0.00</span></div>
                                        <div class="col-md-3"><strong>Cart Discount:</strong> Rs. <span id="cartDiscountAmount">0.00</span></div>
                                        {{-- <div class="col-md-2"><strong>Shipping Charges:</strong> Rs. <span id="shippingChargesAmount">0.00</span></div> --}}
                                        <div class="col-md-3"><strong>Unpaid Balance:</strong> Rs. <span id="unpaidBalanceAmount">0.00</span></div>
                                        </div>
                                        <span class="badge bg-{{ $latestPaymentLink?->statusClass() ?? 'info' }}" id="paymentLinkStatusBadge">{{ $latestPaymentLink?->statusLabel() }}</span>
                                    </div>
                                    <div class="row g-2 mt-2 small">
                                        <div class="col-md-4"><strong>Amount:</strong> {{ $latestPaymentLink?->currency ?: ($order->currency ?: 'INR') }} <span id="paymentLinkAmountText">{{ number_format((float) ($latestPaymentLink?->amount ?? 0), 2) }}</span></div>
                                        <div class="col-md-4"><strong>Status:</strong> <span id="paymentLinkStatusText">{{ $latestPaymentLink ? str($latestPaymentLink->effectiveStatus())->title() : '' }}</span></div>
                                        <div class="col-md-4"><strong>Generated:</strong> <span id="paymentLinkGeneratedText">{{ $latestPaymentLink?->created_at?->format('d M Y h:i A') }}</span></div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2 mt-3">
                                        <a href="{{ $latestPaymentLink?->url }}" target="_blank" class="btn btn-sm btn-outline-success {{ $latestPaymentLink?->canOpenForPayment() ? '' : 'd-none' }}" id="paymentLinkOpenBtn">
                                            <i class="ti ti-link me-1"></i>Open Link
                                        </a>
                                        <button type="submit" form="verifyPayuPaymentForm" class="btn btn-sm btn-outline-primary">
                                            <i class="ti ti-credit-card-check me-1"></i>Verify Payment
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-body">
                                <label class="form-label">Edit Remarks</label>
                                <textarea name="remarks" class="form-control" rows="3">{{ old('remarks', 'Order edited from CRM.') }}</textarea>
                                <div class="d-flex justify-content-end gap-2 mt-3">
                                    <a href="{{ route('orders.show', $order) }}" class="btn btn-light">Cancel</a>
                                    <button type="submit" class="btn btn-success">
                                        <i class="ti ti-device-floppy me-1"></i>Save Order
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
            <form method="POST" action="{{ route('ivr.verify-payu-payment', ['order' => $order->id]) }}" id="verifyPayuPaymentForm">
                @csrf
            </form>
        </div>
    </div>

    <template id="orderItemTemplate">
        @include('crm.orders.partials.edit-item-row', ['index' => '__INDEX__', 'item' => [], 'productOptions' => $productOptions, 'variantOptions' => $variantOptions])
    </template>

    <script>
        (function () {
            const variants = @json($variantOptions->keyBy('id'));
            const commercialRules = @json($commercialRules);
            const collectedAmount = Number.parseFloat(@json($paidBaselineAmount));
            const items = document.getElementById('orderItems');
            const template = document.getElementById('orderItemTemplate');
            const addButton = document.getElementById('addOrderItemBtn');
            const paymentPanel = document.querySelector('.payment-link-panel');
            const paymentAmountInput = document.getElementById('paymentAmountInput');
            const paymentAmountLabel = document.getElementById('paymentAmountLabel');
            const partialHelp = document.getElementById('partialPaymentHelp');
            const partialCard = document.getElementById('partialPaymentCard');
            const paidBadge = document.getElementById('paymentPaidBadge');
            const paidNotice = document.getElementById('paymentPaidNotice');
            const editedOrderTotal = document.getElementById('editedOrderTotal');
            const alreadyPaidAmount = document.getElementById('alreadyPaidAmount');
            const cartDiscountAmount = document.getElementById('cartDiscountAmount');
            const shippingTotalInput = document.getElementById('shippingTotalInput');
            const shippingChargesAmount = document.getElementById('shippingChargesAmount');
            const unpaidBalanceAmount = document.getElementById('unpaidBalanceAmount');
            const orderEditForm = document.getElementById('orderEditForm');
            const sendPaymentLinkBtn = document.getElementById('sendPaymentLinkBtn');
            const sendPaymentLinkFeedback = document.getElementById('sendPaymentLinkFeedback');
            const latestPaymentLinkPanel = document.getElementById('latestPaymentLinkPanel');
            const paymentLinkReference = document.getElementById('paymentLinkReference');
            const paymentLinkStatusBadge = document.getElementById('paymentLinkStatusBadge');
            const paymentLinkAmountText = document.getElementById('paymentLinkAmountText');
            const paymentLinkStatusText = document.getElementById('paymentLinkStatusText');
            const paymentLinkGeneratedText = document.getElementById('paymentLinkGeneratedText');
            const paymentLinkOpenBtn = document.getElementById('paymentLinkOpenBtn');
            let nextIndex = {{ $formItems->count() }};

            function money(value) {
                return Number.parseFloat(value || 0).toFixed(2);
            }

            function rowInput(row) {
                const variantSelect = row.querySelector('.js-order-variant');
                const variant = variants[variantSelect?.value] || {};

                return {
                    productId: String(row.querySelector('.js-order-product')?.value || variant.product_id || ''),
                    variantId: String(variantSelect?.value || ''),
                    sku: String(row.querySelector('.js-order-sku')?.value || ''),
                    quantity: Math.max(1, Number.parseFloat(row.querySelector('input[name$="[quantity]"]')?.value || '1')),
                    price: Math.max(0, Number.parseFloat(row.querySelector('input[name$="[unit_price]"]')?.value || '0')),
                    discount: Math.max(0, Math.min(100, Number.parseFloat(row.querySelector('input[name$="[discount]"]')?.value || '0'))),
                    gstRate: Math.max(0, Number.parseFloat(row.querySelector('.js-order-gst-rate')?.value || '0')),
                    taxIncluded: row.querySelector('.js-order-tax-included')?.value === '1',
                };
            }

            function importedShopifyInput(row) {
                if (row.dataset.shopifyImported !== '1') {
                    return null;
                }

                const input = rowInput(row);
                const originalProductId = String(row.dataset.originalProductId || '');
                const originalVariantId = String(row.dataset.originalVariantId || '');
                const originalSku = String(row.dataset.originalSku || '');
                const productChanged = originalProductId && input.productId && input.productId !== originalProductId;
                const variantChanged = originalVariantId && input.variantId && input.variantId !== originalVariantId;
                const skuChanged = originalSku && input.sku && input.sku !== originalSku;

                if (productChanged || variantChanged || skuChanged) {
                    return null;
                }

                const gross = input.quantity * input.price;
                const lineDiscount = gross * input.discount / 100;
                const cartDiscount = Math.max(0, Number.parseFloat(row.dataset.shopifyDiscountTotal || '0'));
                const tax = Math.max(0, Number.parseFloat(row.dataset.shopifyTaxTotal || '0'));
                const total = Math.max(0, gross - lineDiscount + (input.taxIncluded ? 0 : tax));

                return {input, gross, lineDiscount, cartDiscount, tax, total};
            }

            function itemTax(baseAfterDiscount, gstRate, taxIncluded) {
                if (gstRate <= 0 || baseAfterDiscount <= 0) {
                    return 0;
                }

                return taxIncluded
                    ? baseAfterDiscount - (baseAfterDiscount / (1 + gstRate / 100))
                    : baseAfterDiscount * gstRate / 100;
            }

            function shippingTotalValue() {
                return Math.max(0, Number.parseFloat(shippingTotalInput?.value || '0'));
            }

            function calculateOrderTotal() {
                const rows = Array.from(items.querySelectorAll('.order-edit-item')).map((row) => {
                    const imported = importedShopifyInput(row);

                    if (imported) {
                        return {row, imported};
                    }

                    const input = rowInput(row);
                    const gross = input.quantity * input.price;
                    const itemDiscount = gross * input.discount / 100;
                    const baseAfterItemDiscount = Math.max(0, gross - itemDiscount);

                    return {row, input, gross, itemDiscount, baseAfterItemDiscount};
                });

                const crmRows = rows.filter((row) => !row.imported);
                const discountedSubtotal = crmRows.reduce((total, row) => total + row.baseAfterItemDiscount, 0);
                const commercialPercent = discountedSubtotal < 4000
                    ? Number.parseFloat(commercialRules.discountBelow4000Percent || 0)
                    : Number.parseFloat(commercialRules.discountAbove4000Percent || 0);
                const commercialDiscount = discountedSubtotal * Math.max(0, Math.min(100, commercialPercent)) / 100;
                let remainingCommercialDiscount = commercialDiscount;
                let grandTotal = 0;
                let cartDiscountTotal = 0;

                rows.forEach((row) => {
                    if (row.imported) {
                        grandTotal += row.imported.total;
                        cartDiscountTotal += row.imported.cartDiscount;
                        updateRowBreakdown(row.row, row.imported.gross, row.imported.lineDiscount, row.imported.input.gstRate, row.imported.input.taxIncluded, row.imported.tax, row.imported.total);
                    }
                });

                crmRows.forEach((row, index) => {
                    const allocatedCommercialDiscount = index === crmRows.length - 1
                        ? remainingCommercialDiscount
                        : (discountedSubtotal > 0 ? row.baseAfterItemDiscount / discountedSubtotal * commercialDiscount : 0);
                    remainingCommercialDiscount -= allocatedCommercialDiscount;
                    const totalDiscount = row.itemDiscount + allocatedCommercialDiscount;
                    const taxableBase = Math.max(0, row.gross - totalDiscount);
                    const tax = itemTax(taxableBase, row.input.gstRate, row.input.taxIncluded);
                    const payableTax = row.input.taxIncluded ? 0 : tax;
                    const total = Math.max(0, taxableBase + payableTax);
                    grandTotal += total;
                    updateRowBreakdown(row.row, row.gross, totalDiscount, row.input.gstRate, row.input.taxIncluded, tax, total);
                });

                grandTotal = Math.max(0, grandTotal - cartDiscountTotal) + shippingTotalValue();
                if (cartDiscountAmount) cartDiscountAmount.textContent = money(cartDiscountTotal);

                return Math.max(0, grandTotal);
            }

            function currentOrderTotal() {
                return calculateOrderTotal();
            }

            function updateAllRowBreakdowns() {
                calculateOrderTotal();
            }

            function updateRowBreakdown(row, gross, discount, gstRate, taxIncluded, tax, total) {
                row.querySelector('.js-line-gross').textContent = money(gross);
                row.querySelector('.js-line-discount').textContent = money(discount);
                row.querySelector('.js-line-gst-rate').textContent = money(gstRate);
                row.querySelector('.js-line-tax-mode').textContent = taxIncluded ? 'Incl' : 'Extra';
                row.querySelector('.js-line-tax').textContent = money(tax);
                row.querySelector('.js-line-total').textContent = money(total);
            }

            function legacyCurrentOrderTotal() {
                let discountedSubtotal = 0;

                items.querySelectorAll('.order-edit-item').forEach((row) => {
                    const quantity = Number.parseFloat(row.querySelector('input[name$="[quantity]"]')?.value || '0');
                    const price = Number.parseFloat(row.querySelector('input[name$="[unit_price]"]')?.value || '0');
                    const discount = Math.max(0, Math.min(100, Number.parseFloat(row.querySelector('input[name$="[discount]"]')?.value || '0')));
                    discountedSubtotal += Math.max(0, quantity * price * (1 - discount / 100));
                });

                const commercialPercent = discountedSubtotal < 4000
                    ? Number.parseFloat(commercialRules.discountBelow4000Percent || 0)
                    : Number.parseFloat(commercialRules.discountAbove4000Percent || 0);
                const commercialDiscount = discountedSubtotal * Math.max(0, Math.min(100, commercialPercent)) / 100;

                return Math.max(0, discountedSubtotal - commercialDiscount);
            }

            function syncPaymentAction() {
                const selected = document.querySelector('.js-payment-action:checked')?.value || 'save_only';
                const total = currentOrderTotal();
                const pending = Math.max(0, total - collectedAmount);
                const threshold = Number.parseFloat(commercialRules.partialFullPaymentThreshold || 5000);
                const hasPendingAmount = pending > 0.01;
                const partialAllowed = hasPendingAmount && total < threshold;
                const percent = total >= 4000 && total < threshold
                    ? 50
                    : (total < 3000 ? 30 : Number.parseFloat(commercialRules.partialMinimumBelow4000Percent || 0));
                const minimum = total * Math.max(0, Math.min(100, percent)) / 100;
                const partialRadio = document.querySelector('.js-payment-action[value="partial_payment"]');
                const payNowRadio = document.querySelector('.js-payment-action[value="pay_now"]');
                const payLaterRadio = document.querySelector('.js-payment-action[value="pay_later"]');

                if (editedOrderTotal) editedOrderTotal.textContent = money(total);
                if (alreadyPaidAmount) alreadyPaidAmount.textContent = money(collectedAmount);
                if (shippingChargesAmount) shippingChargesAmount.textContent = money(shippingTotalValue());
                if (unpaidBalanceAmount) unpaidBalanceAmount.textContent = money(pending);

                if (payNowRadio) {
                    payNowRadio.disabled = !hasPendingAmount;
                }

                if (payLaterRadio) {
                    payLaterRadio.disabled = !hasPendingAmount;
                }

                if (partialRadio) {
                    partialRadio.disabled = !partialAllowed;
                    partialCard?.classList.toggle('opacity-50', !partialAllowed);
                }

                if (!hasPendingAmount && ['pay_now', 'partial_payment', 'pay_later'].includes(selected)) {
                    document.querySelector('.js-payment-action[value="save_only"]')?.click();
                    return;
                }

                paidBadge?.classList.toggle('d-none', hasPendingAmount);
                paidNotice?.classList.toggle('d-none', hasPendingAmount);

                if (!partialAllowed && selected === 'partial_payment') {
                    payNowRadio?.click();
                    return;
                }

                const requiresPayment = ['pay_now', 'partial_payment'].includes(selected);
                paymentPanel?.classList.toggle('d-none', !requiresPayment);

                if (!requiresPayment) {
                    resetSendPaymentLinkState();
                }

                if (!paymentAmountInput) return;

                paymentAmountInput.disabled = !['pay_now', 'partial_payment'].includes(selected);
                paymentAmountInput.readOnly = selected === 'pay_now';
                paymentAmountInput.required = selected === 'partial_payment';
                paymentAmountLabel.textContent = selected === 'partial_payment' ? 'Partial Payment Amount' : 'Payment Link Amount';

                if (selected === 'pay_now') {
                    paymentAmountInput.value = money(pending);
                }

                paymentAmountInput.min = selected === 'partial_payment' && minimum > 0 ? money(minimum) : '1';
                partialHelp.classList.toggle('d-none', selected !== 'partial_payment');
                partialHelp.textContent = partialAllowed
                    ? 'Minimum partial payment: Rs. ' + money(minimum) + ' (' + money(percent) + '%). Unpaid balance: Rs. ' + money(pending)
                    : (!hasPendingAmount
                        ? 'No unpaid balance is available for a payment link.'
                        : 'Partial payment is not available for orders of Rs. ' + money(threshold) + ' or above.');
            }

            function refreshRemoveButtons() {
                items.querySelectorAll('.js-remove-order-item').forEach((button) => {
                    button.disabled = items.querySelectorAll('.order-edit-item').length <= 1;
                });
            }

            function initSearchSelect(select) {
                if (!select || !window.jQuery || !jQuery.fn.select2) {
                    return;
                }

                const $select = jQuery(select);

                if ($select.hasClass('select2-hidden-accessible')) {
                    $select.select2('destroy');
                }

                $select.select2({
                    width: '100%',
                    placeholder: select.dataset.placeholder || 'Search',
                    allowClear: true,
                    dropdownParent: $select.closest('.order-edit-item'),
                });
            }

            function filterVariantOptions(row) {
                const productSelect = row.querySelector('.js-order-product');
                const variantSelect = row.querySelector('.js-order-variant');
                const selectedProductId = String(productSelect?.value || '');
                const currentVariantId = String(variantSelect?.value || '');
                let currentStillVisible = false;

                if (!variantSelect) return;

                if (window.jQuery && jQuery.fn.select2 && jQuery(variantSelect).hasClass('select2-hidden-accessible')) {
                    jQuery(variantSelect).select2('destroy');
                }

                variantSelect.innerHTML = '<option value="">Manual item</option>';

                Object.values(variants).forEach((variant) => {
                    if (selectedProductId !== '' && String(variant.product_id || '') !== selectedProductId) {
                        return;
                    }

                    const option = document.createElement('option');
                    option.value = String(variant.id);
                    option.dataset.productId = String(variant.product_id || '');
                    option.textContent = variant.variant_name || variant.sku || variant.label || 'Default';
                    variantSelect.appendChild(option);

                    if (option.value === currentVariantId) {
                        currentStillVisible = true;
                    }
                });

                if (!currentStillVisible) {
                    variantSelect.value = '';
                } else {
                    variantSelect.value = currentVariantId;
                }

                initSearchSelect(variantSelect);
            }

            function bindRow(row) {
                const productSelect = row.querySelector('.js-order-product');
                const variantSelect = row.querySelector('.js-order-variant');
                const nameInput = row.querySelector('.js-order-name');
                const skuInput = row.querySelector('.js-order-sku');
                const priceInput = row.querySelector('.js-order-price');
                const shopifyLineItemInput = row.querySelector('.js-shopify-line-item-id');

                initSearchSelect(productSelect);
                filterVariantOptions(row);

                function applyVariantData(overwriteTextAndPrice) {
                    const data = variants[variantSelect?.value];
                    if (!data) return;
                    if (productSelect && String(productSelect.value || '') !== String(data.product_id || '')) {
                        productSelect.value = data.product_id || '';
                        if (window.jQuery && jQuery.fn.select2) {
                            jQuery(productSelect).trigger('change.select2');
                        }
                    }
                    if (overwriteTextAndPrice) {
                        nameInput.value = data.name || '';
                        skuInput.value = data.sku || '';
                        priceInput.value = Number(data.price || 0).toFixed(2);
                    }
                    if (overwriteTextAndPrice && row.dataset.shopifyImported === '1') {
                        row.dataset.shopifyImported = '0';
                        row.dataset.shopifyDiscountTotal = '0.00';
                        row.dataset.shopifyTaxTotal = '0.00';
                        if (shopifyLineItemInput) {
                            shopifyLineItemInput.value = '';
                        }
                    }
                    if (row.dataset.shopifyImported !== '1') {
                        row.querySelector('.js-order-gst-rate').value = Number(data.gst_rate || 0).toFixed(2);
                        row.querySelector('.js-order-tax-included').value = data.tax_included ? '1' : '0';
                    }
                    syncPaymentAction();
                }

                function applyProductData() {
                    if (variantSelect) {
                        variantSelect.value = '';
                    }

                    filterVariantOptions(row);

                    const visibleVariants = Array.from(variantSelect?.options || []).filter((option) => option.value !== '' && !option.disabled);

                    if (!variantSelect?.value && visibleVariants.length > 0) {
                        variantSelect.value = visibleVariants[0].value;
                    }

                    applyVariantData(true);
                    syncPaymentAction();
                }

                applyVariantData(false);

                if (window.jQuery && jQuery.fn.select2 && variantSelect) {
                    jQuery(variantSelect).on('change.select2Variant select2:select', function () {
                        applyVariantData(true);
                    });
                    jQuery(productSelect).on('change.select2Product select2:select select2:clear', function () {
                        applyProductData();
                    });
                } else {
                    variantSelect?.addEventListener('change', function () {
                        applyVariantData(true);
                    });
                    productSelect?.addEventListener('change', applyProductData);
                }

                row.querySelector('.js-remove-order-item')?.addEventListener('click', function () {
                    if (items.querySelectorAll('.order-edit-item').length <= 1) return;
                    row.remove();
                    refreshRemoveButtons();
                    syncPaymentAction();
                });

                row.querySelectorAll('input, select').forEach((input) => {
                    input.addEventListener('input', syncPaymentAction);
                    input.addEventListener('change', syncPaymentAction);
                });
            }

            function resetSendPaymentLinkState() {
                if (!sendPaymentLinkBtn) return;

                sendPaymentLinkBtn.disabled = false;
                sendPaymentLinkBtn.dataset.sent = '';
                sendPaymentLinkBtn.innerHTML = '<i class="ti ti-send me-1"></i>Send Link';

                if (sendPaymentLinkFeedback) {
                    sendPaymentLinkFeedback.textContent = '';
                    sendPaymentLinkFeedback.className = 'small';
                }
            }

            function showSendLinkFeedback(message, isError) {
                if (!sendPaymentLinkFeedback) return;

                sendPaymentLinkFeedback.textContent = message;
                sendPaymentLinkFeedback.className = 'small ' + (isError ? 'text-danger' : 'text-success');
            }

            function updateLatestPaymentLinkPanel(paymentLink) {
                if (!latestPaymentLinkPanel || !paymentLink) return;

                latestPaymentLinkPanel.classList.remove('d-none');
                if (paymentLinkReference) paymentLinkReference.textContent = paymentLink.reference || '';
                if (paymentLinkAmountText) paymentLinkAmountText.textContent = money(paymentLink.amount);
                if (paymentLinkStatusText) paymentLinkStatusText.textContent = paymentLink.statusText || '';

                if (paymentLinkStatusBadge) {
                    paymentLinkStatusBadge.textContent = paymentLink.statusLabel || '';
                    paymentLinkStatusBadge.className = 'badge bg-' + (paymentLink.statusClass || 'info');
                }

                if (paymentLinkGeneratedText) paymentLinkGeneratedText.textContent = paymentLink.generatedAt || '';

                if (paymentLinkOpenBtn) {
                    if (paymentLink.canOpen && paymentLink.url) {
                        paymentLinkOpenBtn.href = paymentLink.url;
                        paymentLinkOpenBtn.classList.remove('d-none');
                    } else {
                        paymentLinkOpenBtn.classList.add('d-none');
                    }
                }
            }

            if (sendPaymentLinkBtn && orderEditForm) {
                sendPaymentLinkBtn.addEventListener('click', async function () {
                    if (!orderEditForm.reportValidity()) return;

                    sendPaymentLinkBtn.disabled = true;
                    sendPaymentLinkBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending…';

                    try {
                        const response = await fetch(orderEditForm.getAttribute('action'), {
                            method: 'POST',
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            body: new FormData(orderEditForm),
                        });

                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            const errors = data.errors
                                ? Object.values(data.errors).flat().join(' ')
                                : (data.message || 'Unable to send the payment link.');
                            showSendLinkFeedback(errors, true);
                            sendPaymentLinkBtn.disabled = false;
                            sendPaymentLinkBtn.innerHTML = sendPaymentLinkBtn.dataset.sent === '1'
                                ? '<i class="ti ti-rotate me-1"></i>Resend Link'
                                : '<i class="ti ti-send me-1"></i>Send Link';
                            return;
                        }

                        updateLatestPaymentLinkPanel(data.paymentLink);
                        showSendLinkFeedback(data.message || 'Payment link sent successfully.', false);
                        sendPaymentLinkBtn.dataset.sent = '1';
                        sendPaymentLinkBtn.disabled = false;
                        sendPaymentLinkBtn.innerHTML = '<i class="ti ti-rotate me-1"></i>Resend Link';
                    } catch (error) {
                        showSendLinkFeedback('Unable to send the payment link. Please try again.', true);
                        sendPaymentLinkBtn.disabled = false;
                        sendPaymentLinkBtn.innerHTML = sendPaymentLinkBtn.dataset.sent === '1'
                            ? '<i class="ti ti-rotate me-1"></i>Resend Link'
                            : '<i class="ti ti-send me-1"></i>Send Link';
                    }
                });
            }

            addButton?.addEventListener('click', function () {
                const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
                items.insertAdjacentHTML('beforeend', html);
                bindRow(items.lastElementChild);
                refreshRemoveButtons();
                syncPaymentAction();
            });

            document.querySelectorAll('.js-payment-action').forEach((input) => {
                input.addEventListener('change', syncPaymentAction);
            });
            items.querySelectorAll('.order-edit-item').forEach(bindRow);
            refreshRemoveButtons();
            syncPaymentAction();
        })();
    </script>
@endsection
