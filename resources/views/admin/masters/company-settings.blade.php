@extends('admin.layouts.app')

@section('page-title', 'Company Setting')
@section('page-subtitle', 'Manage company details used on challans and purchase documents')

@section('content')
    <style>
        .company-settings-preview {
            border: 1px solid rgba(15, 23, 42, .08);
            border-radius: 8px;
            background: linear-gradient(135deg, rgba(47, 111, 37, .08), rgba(121, 185, 75, .08));
        }

        .company-logo-preview {
            width: 96px;
            height: 96px;
            border: 1px solid rgba(15, 23, 42, .12);
            border-radius: 8px;
            background: #fff;
            object-fit: contain;
            padding: 8px;
        }
    </style>

    <div class="row g-4">
        <div class="col-xl-8">
            <form method="POST" action="{{ route('masters.company-settings.update') }}" enctype="multipart/form-data" class="card">
                @csrf
                @method('PUT')

                <div class="card-header">
                    <h5 class="mb-0">Company Information</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" value="{{ old('name', $settings['name']) }}" class="form-control @error('name') is-invalid @enderror" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Legal Name</label>
                            <input type="text" name="legal_name" value="{{ old('legal_name', $settings['legal_name']) }}" class="form-control @error('legal_name') is-invalid @enderror">
                            @error('legal_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Phone No</label>
                            <input type="text" name="phone" value="{{ old('phone', $settings['phone']) }}" class="form-control @error('phone') is-invalid @enderror">
                            @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Alternate Phone</label>
                            <input type="text" name="alternate_phone" value="{{ old('alternate_phone', $settings['alternate_phone']) }}" class="form-control @error('alternate_phone') is-invalid @enderror">
                            @error('alternate_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" value="{{ old('email', $settings['email']) }}" class="form-control @error('email') is-invalid @enderror">
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Website</label>
                            <input type="url" name="website" value="{{ old('website', $settings['website']) }}" class="form-control @error('website') is-invalid @enderror" placeholder="https://example.com">
                            @error('website')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">GST Number</label>
                            <input type="text" name="gst_number" value="{{ old('gst_number', $settings['gst_number']) }}" class="form-control @error('gst_number') is-invalid @enderror">
                            @error('gst_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">PAN Number</label>
                            <input type="text" name="pan_number" value="{{ old('pan_number', $settings['pan_number']) }}" class="form-control @error('pan_number') is-invalid @enderror">
                            @error('pan_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" value="{{ old('address', $settings['address']) }}" class="form-control @error('address') is-invalid @enderror">
                            @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">City</label>
                            <input type="text" name="city" value="{{ old('city', $settings['city']) }}" class="form-control @error('city') is-invalid @enderror">
                            @error('city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">State</label>
                            <input type="text" name="state" value="{{ old('state', $settings['state']) }}" class="form-control @error('state') is-invalid @enderror">
                            @error('state')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pincode</label>
                            <input type="text" name="pincode" value="{{ old('pincode', $settings['pincode']) }}" class="form-control @error('pincode') is-invalid @enderror">
                            @error('pincode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Country</label>
                            <input type="text" name="country" value="{{ old('country', $settings['country']) }}" class="form-control @error('country') is-invalid @enderror">
                            @error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Bank Details</label>
                            <textarea name="bank_details" rows="3" class="form-control @error('bank_details') is-invalid @enderror">{{ old('bank_details', $settings['bank_details']) }}</textarea>
                            @error('bank_details')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Terms / Footer Note</label>
                            <textarea name="terms" rows="3" class="form-control @error('terms') is-invalid @enderror">{{ old('terms', $settings['terms']) }}</textarea>
                            @error('terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Company Logo</label>
                            <input type="file" name="logo" accept="image/*" class="form-control @error('logo') is-invalid @enderror">
                            @error('logo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            @if ($logoUrl)
                                <div class="form-check">
                                    <input type="checkbox" name="remove_logo" value="1" class="form-check-input" id="removeCompanyLogo">
                                    <label class="form-check-label" for="removeCompanyLogo">Remove current logo</label>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end gap-2">
                    <a href="{{ url()->previous() }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i>Save Company Setting
                    </button>
                </div>
            </form>
        </div>

        <div class="col-xl-4">
            <div class="company-settings-preview p-3 p-lg-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="Company logo" class="company-logo-preview">
                    @else
                        <span class="avatar avatar-xl rounded-3 bg-success text-white"><i class="ti ti-building-store fs-2"></i></span>
                    @endif
                    <div>
                        <h5 class="mb-1">{{ $settings['name'] }}</h5>
                        <p class="text-muted mb-0">{{ $settings['legal_name'] ?: 'Company profile' }}</p>
                    </div>
                </div>
                <div class="small text-muted mb-2">Challan Preview Details</div>
                <div class="bg-white border rounded-2 p-3">
                    <p class="mb-2"><strong>Address:</strong> {{ $addressLine }}</p>
                    <p class="mb-2"><strong>Phone:</strong> {{ $settings['phone'] ?: '-' }}</p>
                    <p class="mb-2"><strong>Email:</strong> {{ $settings['email'] ?: '-' }}</p>
                    <p class="mb-2"><strong>Website:</strong> {{ $settings['website'] ?: '-' }}</p>
                    <p class="mb-0"><strong>GST:</strong> {{ $settings['gst_number'] ?: '-' }}</p>
                </div>
            </div>
        </div>
    </div>
@endsection
