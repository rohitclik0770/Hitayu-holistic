@extends('admin.layouts.app')

@section('page-title', 'Warehouses')
@section('page-subtitle', '')

@section('page-actions')
    @if (user_can('masters.warehouse'))
        <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#warehouseCreateModal">
            <i class="ti ti-plus me-1"></i>Add Warehouse
        </button>
    @endif
@endsection

@section('content')
    <div class="row">
        <x-admin.stat-card label="Warehouses" :value="$stats['total_warehouses']" icon="ti ti-building-warehouse" color="primary" />
        <x-admin.stat-card label="Active" :value="$stats['active_warehouses']" icon="ti ti-circle-check" color="success" />
        <x-admin.stat-card label="Inactive" :value="$stats['inactive_warehouses']" icon="ti ti-circle-x" color="warning" />
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('erp.warehouses.index') }}" class="row g-2 align-items-end">
                <div class="col-lg-6 col-md-8">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Name, code, pickup location, pincode">
                </div>
                <div class="col-lg-4 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-search me-1"></i>Search
                    </button>
                    <a href="{{ route('erp.warehouses.index') }}" class="btn btn-light">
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
                            <th>Name</th>
                            <th>Code</th>
                            <th>Pickup Location</th>
                            <th>Pincode</th>
                            <th>Source</th>
                            <th>Stock lines</th>
                            <th>Active</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $sno = 1; @endphp
                        @foreach ($warehouses as $warehouse)
                            <tr>
                                <td>{{ $sno++ }}</td>
                                <td class="fw-semibold">{{ $warehouse->name }}</td>
                                <td>{{ $warehouse->code }}</td>
                                <td>{{ $warehouse->pickup_location ?: '-' }}</td>
                                <td>{{ $warehouse->pincode ?: '-' }}</td>
                                <td>
                                    <span class="badge bg-{{ $warehouse->source === 'crm' ? 'primary' : 'secondary' }} text-capitalize">
                                        {{ $warehouse->source }}
                                    </span>
                                </td>
                                <td>{{ $warehouse->stocks_count }}</td>
                                <td>
                                    <span class="badge bg-{{ $warehouse->is_active ? 'success' : 'secondary' }}">
                                        {{ $warehouse->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td>
                                    @if (user_can('masters.warehouse'))
                                        <div class="d-flex gap-1">
                                            <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#warehouseEditModal{{ $warehouse->id }}">
                                                <i class="ti ti-edit"></i>
                                            </button>
                                            <form method="POST" action="{{ route('erp.warehouses.destroy', $warehouse) }}" data-confirm="Remove this warehouse?">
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
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    @if (user_can('masters.warehouse'))
        <div class="modal fade" id="warehouseCreateModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <form method="POST" action="{{ route('erp.warehouses.store') }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Add Warehouse</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @include('admin.warehouses.partials.form', ['warehouse' => null])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Save Warehouse</button>
                    </div>
                </form>
            </div>
        </div>

        @foreach ($warehouses as $warehouse)
            <div class="modal fade" id="warehouseEditModal{{ $warehouse->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form method="POST" action="{{ route('erp.warehouses.update', $warehouse) }}" class="modal-content">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Edit Warehouse</h5>
                                <p class="text-muted mb-0">{{ $warehouse->name }}</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @include('admin.warehouses.partials.form', ['warehouse' => $warehouse])
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Update Warehouse</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endif
@endsection
