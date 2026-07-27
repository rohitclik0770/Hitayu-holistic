@php
    $old = fn (string $field, $default = null) => old($field, $vendor?->{$field} ?? $default);
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Name <span class="text-danger">*</span></label>
        <input type="text" name="name" value="{{ $old('name') }}" class="form-control" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Company Name</label>
        <input type="text" name="company_name" value="{{ $old('company_name') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <label class="form-label">Number <span class="text-danger">*</span></label>
        <input type="text" name="phone" value="{{ $old('phone') }}" class="form-control" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Email</label>
        <input type="email" name="email" value="{{ $old('email') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <label class="form-label">GST Number</label>
        <input type="text" name="gst_number" value="{{ $old('gst_number') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <label class="form-label">Pincode</label>
        <input type="text" name="pincode" value="{{ $old('pincode') }}" class="form-control">
    </div>
    <div class="col-md-12">
        <label class="form-label">Address</label>
        <input type="text" name="address" value="{{ $old('address') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <label class="form-label">City</label>
        <input type="text" name="city" value="{{ $old('city') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <label class="form-label">State</label>
        <input type="text" name="state" value="{{ $old('state') }}" class="form-control">
    </div>
    <div class="col-md-6">
        <div class="form-check form-switch mt-2">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="form-check-input" id="vendorActive{{ $vendor?->id ?? 'new' }}" @checked($old('is_active', true))>
            <label class="form-check-label" for="vendorActive{{ $vendor?->id ?? 'new' }}">Active</label>
        </div>
    </div>
</div>
