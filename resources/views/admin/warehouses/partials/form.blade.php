@php
    $old = fn (string $field, $default = null) => old($field, $warehouse?->{$field} ?? $default);
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Name <span class="text-danger">*</span></label>
        <input type="text" name="name" value="{{ $old('name') }}" class="form-control" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Code <span class="text-danger">*</span></label>
        <input type="text" name="code" value="{{ $old('code') }}" class="form-control" required>
    </div>
    <div class="col-md-12">
        <label class="form-label">Pickup Location</label>
        <input type="text" name="pickup_location" value="{{ $old('pickup_location') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <label class="form-label">Pincode</label>
        <input type="text" name="pincode" value="{{ $old('pincode') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <div class="form-check form-switch mt-4">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="form-check-input" id="warehouseActive{{ $warehouse?->id ?? 'new' }}" @checked($old('is_active', true))>
            <label class="form-check-label" for="warehouseActive{{ $warehouse?->id ?? 'new' }}">Active</label>
        </div>
    </div>
</div>
