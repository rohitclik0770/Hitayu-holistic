@extends('admin.layouts.app')

@section('page-title', 'MRN - Material Receipt Note')
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ route('erp.mrn.product-wise') }}" class="btn btn-light border">
        <i class="ti ti-report-analytics me-1"></i>Product Wise Report
    </a>
@endsection

@section('content')
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Material Receipt Note</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable">
                    <thead class="thead-light">
                        <tr>
                            <th>MRN Date</th>
                            <th>PO ID</th>
                            <th>Vendor Name</th>
                            <th>Invoice Date</th>
                            <th>Material Received Date</th>
                            <th>Description</th>
                            <th>PO Qty</th>
                            <th>Received Qty</th>
                            <th>Pending Qty</th>
                            <th>User</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($mrns as $mrn)
                            <tr>
                                <td>{{ $mrn->created_at?->format('d M Y') }}</td>
                                <td>{{ $mrn->purchaseOrder->po_number ?? '-' }}</td>
                                <td>{{ $mrn->vendor->company_name ?: $mrn->vendor->name }}</td>
                                <td>{{ $mrn->invoice_date?->format('d M Y') }}</td>
                                <td>{{ $mrn->received_date?->format('d M Y') }}</td>
                                <td>{{ $mrn->remarks ?: '-' }}</td>
                                <td>{{ $mrn->po_qty }}</td>
                                <td>{{ $mrn->po_received_qty }}</td>
                                <td>{{ $mrn->po_pending_qty }}</td>
                                <td>{{ $mrn->creator->name ?? '-' }}</td>
                                <td>
                                    <a href="{{ route('erp.mrn.show', $mrn) }}" class="btn btn-sm btn-light border">
                                        <i class="ti ti-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">No data available in table</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
