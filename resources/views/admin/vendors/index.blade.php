@extends('admin.layouts.app')

@section('page-title', 'Vendors')
@section('page-subtitle', '')

@section('page-actions')
    @if (user_can('masters.vendor'))
        <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#vendorCreateModal">
            <i class="ti ti-plus me-1"></i>Add Vendor
        </button>
    @endif
@endsection

@section('content')
    <div class="row">
        <x-admin.stat-card label="Vendors" :value="$stats['total_vendors']" icon="ti ti-truck-delivery" color="primary" />
        <x-admin.stat-card label="Active" :value="$stats['active_vendors']" icon="ti ti-circle-check" color="success" />
        <x-admin.stat-card label="Inactive" :value="$stats['inactive_vendors']" icon="ti ti-circle-x" color="warning" />
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('erp.vendors.index') }}" class="row g-2 align-items-end">
                <div class="col-lg-6 col-md-8">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Name, company, phone, email, GST">
                </div>
                <div class="col-lg-4 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-search me-1"></i>Search
                    </button>
                    <a href="{{ route('erp.vendors.index') }}" class="btn btn-light">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable">
                    <thead class="thead-light">
                        <tr>
                            <th style="width: 60px;">S.No</th>
                            <th>Company Name</th>
                            <th>Name</th>
                            <th>Number</th>
                            <th>Email</th>
                            <th>GST</th>
                            <th>Address</th>
                            <th>City</th>
                            <th>State</th>
                            <th>Pincode</th>
                            <th>Products</th>
                            <th>Active</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $sno = 1; @endphp
                        @forelse ($vendors as $vendor)
                            <tr>
                                <td>{{ $sno++ }}</td>
                                <td class="fw-semibold">{{ $vendor->company_name ?: '-' }}</td>
                                <td>{{ $vendor->name }}</td>
                                <td>{{ $vendor->phone }}</td>
                                <td>{{ $vendor->email ?: '-' }}</td>
                                <td>{{ $vendor->gst_number ?: '-' }}</td>
                                <td>{{ $vendor->address ?: '-' }}</td>
                                <td>{{ $vendor->city ?: '-' }}</td>
                                <td>{{ $vendor->state ?: '-' }}</td>
                                <td>{{ $vendor->pincode ?: '-' }}</td>
                                <td>
                                    <a href="{{ route('erp.vendors.products', $vendor) }}" class="btn btn-sm btn-outline-primary">
                                        {{ $vendor->products_count }} allocated
                                    </a>
                                </td>
                                <td>
                                    <span class="badge bg-{{ $vendor->is_active ? 'success' : 'secondary' }}">
                                        {{ $vendor->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td>
                                    @if (user_can('masters.vendor'))
                                        <div class="d-flex gap-1">
                                            <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#vendorEditModal{{ $vendor->id }}">
                                                <i class="ti ti-edit"></i>
                                            </button>
                                            <form method="POST" action="{{ route('erp.vendors.destroy', $vendor) }}" data-confirm="Remove this vendor?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-light border text-danger">
                                                    <i class="ti ti-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="13" class="text-center text-muted py-4">No vendors added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    @if (user_can('masters.vendor'))
        <div class="modal fade" id="vendorCreateModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <form method="POST" action="{{ route('erp.vendors.store') }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Add Vendor</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @include('admin.vendors.partials.form', ['vendor' => null])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Save Vendor</button>
                    </div>
                </form>
            </div>
        </div>

        @foreach ($vendors as $vendor)
            <div class="modal fade" id="vendorEditModal{{ $vendor->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form method="POST" action="{{ route('erp.vendors.update', $vendor) }}" class="modal-content">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Edit Vendor</h5>
                                <p class="text-muted mb-0">{{ $vendor->name }}</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @include('admin.vendors.partials.form', ['vendor' => $vendor])
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Update Vendor</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endif
@endsection
