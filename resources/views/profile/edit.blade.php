@extends('layout.main')

@push('title')
    <title>My Profile</title>
@endpush

@section('main-section')
    @php
        $roleLabel = $user->roles->pluck('label')->filter()->join(', ')
            ?: $user->roles->pluck('name')->filter()->join(', ')
            ?: 'User';
        $profileImage = $user->img ? asset('uploads/users/'.$user->img) : asset('admin/images/avator1.jpg');
        $profileErrors = $errors ?? new \Illuminate\Support\ViewErrorBag;
    @endphp

    <div class="page-wrapper">
        <div class="content">
            <div class="card mb-0">
                <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <h4 class="mb-1">My Profile</h4>
                        <p class="mb-0 text-muted">Update your information</p>
                    </div>
                    <a href="{{ url()->previous() === url()->current() ? route('erp.dashboard') : url()->previous() }}" class="btn btn-light">
                        <i class="ti ti-arrow-left me-1"></i> Back
                    </a>
                </div>

                <div class="card-body">
                    @if (session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif

                    @if ($profileErrors->any())
                        <div class="alert alert-danger">
                            <strong>Could not update profile.</strong>
                            <ul class="mb-0 mt-2">
                                @foreach ($profileErrors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="row g-4">
                            <div class="col-lg-4">
                                <div class="border rounded p-4 h-100 text-center">
                                    <img src="{{ $profileImage }}" alt="{{ $user->name }}" class="rounded-circle mb-4"
                                        style="width: 164px; height: 164px; object-fit: cover;">
                                    <h5 class="mb-1">{{ $user->name }}</h5>
                                    <p class="text-muted mb-4">{{ $roleLabel }}</p>
                                    <hr>
                                    <div class="text-start">
                                        <p class="text-muted mb-1">Joined</p>
                                        <h6 class="mb-0">{{ optional($user->created_at)->format('d M Y') ?: '-' }}</h6>
                                    </div>
                                </div>
                            </div>

                            <div class="col-lg-8">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Name</label>
                                        <input type="text" name="name" class="form-control" value="{{ old('name', $user->name) }}" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="email" class="form-control" value="{{ old('email', $user->email) }}" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Phone</label>
                                        <input type="text" name="phone" class="form-control" value="{{ old('phone', $user->phone) }}">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Role</label>
                                        <input type="text" class="form-control" value="{{ $roleLabel }}" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Current Password</label>
                                        <input type="password" name="current_password" class="form-control" placeholder="Enter current password" autocomplete="current-password">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">New Password</label>
                                        <input type="password" name="new_password" class="form-control" placeholder="Enter new password" autocomplete="new-password">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Profile Image</label>
                                        <input type="file" name="profile_image" class="form-control" accept="image/png,image/jpeg,image/webp">
                                        <small class="text-muted">Accepted: JPG, PNG, WEBP. Max 2 MB.</small>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end gap-2 mt-4">
                                    <a href="{{ url()->previous() === url()->current() ? route('erp.dashboard') : url()->previous() }}" class="btn btn-light">Cancel</a>
                                    <button type="submit" class="btn btn-primary">Save Changes</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
