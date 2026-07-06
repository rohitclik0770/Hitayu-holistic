@php
    $defaultTaxIncluded = $defaults['tax_included'];
    $defaultGstRate = $defaults['gst_rate'];
@endphp

<div class="product-editor" data-product-editor data-next-index="{{ $variants->count() }}">
    <section class="product-editor-section">
        <div class="product-editor-section__head">
            <span class="product-editor-icon"><i class="ti ti-package"></i></span>
            <div>
                <h6>Product Profile</h6>
                <p>Core catalog details visible to CRM users and synced channels.</p>
            </div>
        </div>
        <div class="row g-3">
            <div class="col-lg-6">
                <label class="form-label">Product Name</label>
                <input type="text" name="name" class="form-control" value="{{ old('name', $product?->name) }}" required>
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label">Product SKU</label>
                <input type="text" name="sku" class="form-control" value="{{ old('sku', $product?->sku) }}">
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label">Status</label>
                <select name="status" class="form-select" required>
                    @foreach (['active' => 'Active', 'draft' => 'Draft', 'deleted' => 'Deleted'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $product?->status ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label">Vendor</label>
                <input type="text" name="vendor" class="form-control" value="{{ old('vendor', $product?->vendor) }}">
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label">Product Type</label>
                <input type="text" name="product_type" class="form-control" value="{{ old('product_type', $product?->product_type) }}">
            </div>
            <div class="col-lg-6">
                <label class="form-label">Image URL</label>
                <input type="url" name="image_url" class="form-control" value="{{ old('image_url', $product?->image_url) }}">
            </div>
            <div class="col-12">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-control" rows="2">{{ old('description', $product?->description) }}</textarea>
            </div>
        </div>
    </section>

    <section class="product-editor-section mt-3">
        <div class="product-editor-section__head product-editor-section__head--split">
            <div class="d-flex align-items-start gap-2">
                <span class="product-editor-icon"><i class="ti ti-receipt-tax"></i></span>
                <div>
                    <h6>Variant Commercials</h6>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" data-add-variant>
                <i class="ti ti-plus me-1"></i>Add Variant
            </button>
        </div>

        <div class="product-variant-list" data-variant-list>
            @foreach ($variants as $index => $variant)
                @php
                    $variantKey = $variant?->id ?? 'new_'.$index;
                    $variantTaxIncluded = $variant?->tax_included ?? $defaultTaxIncluded;
                @endphp
                <div class="product-variant-card" data-variant-row>
                    <input type="hidden" name="variants[{{ $variantKey }}][id]" value="{{ $variant?->id }}">
                    <input type="hidden" name="variants[{{ $variantKey }}][remove]" value="0" data-remove-input>
                    <div class="product-variant-card__head">
                        <div>
                            <strong>{{ $variant?->name ?: 'New variant' }}</strong>
                            <span>{{ $variant?->sku ?: 'SKU pending' }}</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-light border" data-remove-variant aria-label="Remove variant">
                            <i class="ti ti-trash"></i>
                        </button>
                    </div>
                    <div class="row g-2">
                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label">Variant</label>
                            <input type="text" name="variants[{{ $variantKey }}][name]" class="form-control" value="{{ $variant?->name }}" placeholder="Variant name">
                        </div>
                        <div class="col-xl-2 col-lg-4 col-md-6">
                            <label class="form-label">SKU</label>
                            <input type="text" name="variants[{{ $variantKey }}][sku]" class="form-control" value="{{ $variant?->sku }}" placeholder="SKU">
                        </div>
                        <div class="col-xl-2 col-lg-4 col-md-6">
                            <label class="form-label">HSN</label>
                            <input type="text" name="variants[{{ $variantKey }}][hsn_code]" class="form-control" value="{{ $variant?->hsn_code ?? $product?->hsn_code }}" placeholder="30049011">
                        </div>
                        <div class="col-xl-2 col-lg-4 col-md-6">
                            <label class="form-label">Price</label>
                            <input type="number" step="0.01" min="0" name="variants[{{ $variantKey }}][price]" class="form-control" value="{{ $variant?->price }}" placeholder="0.00">
                        </div>
                        <div class="col-xl-1 col-lg-4 col-md-6">
                            <label class="form-label">GST %</label>
                            <input type="number" step="0.01" min="0" max="100" name="variants[{{ $variantKey }}][gst_rate]" class="form-control" value="{{ $variant?->gst_rate ?? $defaultGstRate }}" placeholder="5">
                        </div>
                        <div class="col-xl-1 col-lg-4 col-md-6">
                            <label class="form-label">Mode</label>
                            <select name="variants[{{ $variantKey }}][tax_included]" class="form-select">
                                <option value="0" @selected(! $variantTaxIncluded)>Excl</option>
                                <option value="1" @selected($variantTaxIncluded)>Incl</option>
                            </select>
                        </div>
                        <div class="col-xl-1 col-lg-4 col-md-6">
                            <label class="form-label">Weight</label>
                            <input type="number" step="0.001" min="0" name="variants[{{ $variantKey }}][weight]" class="form-control" value="{{ $variant?->weight }}" placeholder="Kg">
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <template data-variant-template>
            <div class="product-variant-card" data-variant-row>
                <input type="hidden" name="variants[__INDEX__][id]" value="">
                <input type="hidden" name="variants[__INDEX__][remove]" value="0" data-remove-input>
                <div class="product-variant-card__head">
                    <div>
                        <strong>New variant</strong>
                        <span>SKU pending</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-light border" data-remove-variant aria-label="Remove variant">
                        <i class="ti ti-trash"></i>
                    </button>
                </div>
                <div class="row g-2">
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <label class="form-label">Variant</label>
                        <input type="text" name="variants[__INDEX__][name]" class="form-control" placeholder="Variant name">
                    </div>
                    <div class="col-xl-2 col-lg-4 col-md-6">
                        <label class="form-label">SKU</label>
                        <input type="text" name="variants[__INDEX__][sku]" class="form-control" placeholder="SKU">
                    </div>
                    <div class="col-xl-2 col-lg-4 col-md-6">
                        <label class="form-label">HSN</label>
                        <input type="text" name="variants[__INDEX__][hsn_code]" class="form-control" placeholder="30049011">
                    </div>
                    <div class="col-xl-2 col-lg-4 col-md-6">
                        <label class="form-label">Price</label>
                        <input type="number" step="0.01" min="0" name="variants[__INDEX__][price]" class="form-control" placeholder="0.00">
                    </div>
                    <div class="col-xl-1 col-lg-4 col-md-6">
                        <label class="form-label">GST %</label>
                        <input type="number" step="0.01" min="0" max="100" name="variants[__INDEX__][gst_rate]" class="form-control" value="{{ $defaultGstRate }}" placeholder="5">
                    </div>
                    <div class="col-xl-1 col-lg-4 col-md-6">
                        <label class="form-label">Mode</label>
                        <select name="variants[__INDEX__][tax_included]" class="form-select">
                            <option value="0" @selected(! $defaultTaxIncluded)>Excl</option>
                            <option value="1" @selected($defaultTaxIncluded)>Incl</option>
                        </select>
                    </div>
                    <div class="col-xl-1 col-lg-4 col-md-6">
                        <label class="form-label">Weight</label>
                        <input type="number" step="0.001" min="0" name="variants[__INDEX__][weight]" class="form-control" placeholder="Kg">
                    </div>
                </div>
            </div>
        </template>
    </section>
</div>
