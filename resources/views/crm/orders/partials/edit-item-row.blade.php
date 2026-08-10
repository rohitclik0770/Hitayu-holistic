@php
    $value = fn (string $key, mixed $default = '') => data_get($item, $key, $default);
    $shopifyLineItemId = $value('shopify_line_item_id');
@endphp

<div class="border rounded p-3 order-edit-item" data-shopify-imported="{{ $shopifyLineItemId ? 1 : 0 }}" data-shopify-discount-total="{{ number_format((float) $value('shopify_discount_total', 0), 2, '.', '') }}" data-shopify-tax-total="{{ number_format((float) $value('shopify_tax_total', 0), 2, '.', '') }}">
    <input type="hidden" name="items[{{ $index }}][id]" value="{{ $value('id') }}">
    <input type="hidden" name="items[{{ $index }}][shopify_line_item_id]" value="{{ $shopifyLineItemId }}">
    <input type="hidden" class="js-order-product" name="items[{{ $index }}][product_id]" value="{{ $value('product_id') }}">
    <input type="hidden" class="js-order-gst-rate" value="{{ number_format((float) $value('gst_rate', 0), 2, '.', '') }}">
    <input type="hidden" class="js-order-tax-included" value="{{ $value('tax_included') ? 1 : 0 }}">
    <div class="row g-2 align-items-end">
        <div class="col-lg-4">
            <label class="form-label">Product Variant</label>
            <select name="items[{{ $index }}][product_variant_id]" class="form-select js-order-variant">
                <option value="">Manual item</option>
                @foreach ($variantOptions as $variant)
                    <option value="{{ $variant['id'] }}" @selected((string) $value('product_variant_id') === (string) $variant['id'])>
                        {{ $variant['label'] }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-lg-4">
            <label class="form-label">Item Name</label>
            <input type="text" name="items[{{ $index }}][name]" class="form-control js-order-name" value="{{ $value('name') }}" required>
        </div>
        <div class="col-lg-2">
            <label class="form-label">SKU</label>
            <input type="text" name="items[{{ $index }}][sku]" class="form-control js-order-sku" value="{{ $value('sku') }}">
        </div>
        <div class="col-lg-2 d-grid">
            <button type="button" class="btn btn-outline-danger js-remove-order-item">
                <i class="ti ti-trash"></i>
            </button>
        </div>
        <div class="col-md-4">
            <label class="form-label">Quantity</label>
            <input type="number" name="items[{{ $index }}][quantity]" class="form-control" value="{{ $value('quantity', 1) }}" min="1" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Unit Price</label>
            <input type="number" name="items[{{ $index }}][unit_price]" class="form-control js-order-price" value="{{ number_format((float) $value('unit_price', 0), 2, '.', '') }}" min="0" step="0.01" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Discount %</label>
            <input type="number" name="items[{{ $index }}][discount]" class="form-control" value="{{ number_format((float) $value('discount', 0), 2, '.', '') }}" min="0" max="100" step="0.01">
        </div>
    </div>
    <div class="row g-2 mt-2 small text-muted order-price-breakdown">
        <div class="col-md-3"><strong>Gross:</strong> Rs. <span class="js-line-gross">0.00</span></div>
        <div class="col-md-3"><strong>Discount:</strong> Rs. <span class="js-line-discount">0.00</span></div>
        <div class="col-md-3"><strong>GST:</strong> <span class="js-line-gst-rate">0.00</span>% <span class="js-line-tax-mode">Extra</span> / Rs. <span class="js-line-tax">0.00</span></div>
        <div class="col-md-3"><strong>Total:</strong> Rs. <span class="js-line-total">0.00</span></div>
    </div>
</div>
