@extends('admin.layouts.app')

@section('page-title', 'MRN Product Wise')
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ route('erp.mrn.index') }}" class="btn btn-light border">
        <i class="ti ti-arrow-left me-1"></i>Back to MRN
    </a>
@endsection

@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('erp.mrn.product-wise') }}" class="row g-2 align-items-end">
                <div class="col-lg-4 col-md-5">
                    <label class="form-label">Vendor</label>
                    <select name="vendor_id" class="form-select">
                        <option value="">All vendors</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}" @selected($filters['vendor_id'] === $vendor->id)>{{ $vendor->company_name ?: $vendor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-4 col-md-5">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Product name or SKU">
                </div>
                <div class="col-lg-4 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><i class="ti ti-search me-1"></i>Search</button>
                    <a href="{{ route('erp.mrn.product-wise') }}" class="btn btn-light"><i class="ti ti-refresh me-1"></i>Reset</a>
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
                            <th>Product</th>
                            <th>Variant</th>
                            <th>SKU</th>
                            <th>Vendor</th>
                            <th>Total Received Qty</th>
                            <th>Last Received</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="fw-semibold">{{ $row->product_name }}</td>
                                <td>{{ $row->variant_name }}</td>
                                <td>{{ $row->sku ?: '-' }}</td>
                                <td>{{ $row->vendor_name }}</td>
                                <td>{{ $row->total_qty }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($row->last_received)->format('d M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
