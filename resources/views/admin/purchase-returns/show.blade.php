@extends('admin.layouts.app')

@section('page-title', 'Purchase Return '.$purchaseReturn->return_number)
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ route('erp.purchase-returns.index') }}" class="btn btn-light border">
        <i class="ti ti-arrow-left me-1"></i>Back
    </a>
@endsection

@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">Vendor</div>
                    <div class="fw-semibold">{{ $purchaseReturn->vendor->company_name ?: $purchaseReturn->vendor->name }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Against MRN</div>
                    <div>{{ $purchaseReturn->mrn->mrn_number }} (Invoice: {{ $purchaseReturn->mrn->invoice_no }})</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Return Date</div>
                    <div>{{ $purchaseReturn->return_date?->format('d M Y') }}</div>
                </div>
                @if ($purchaseReturn->remarks)
                    <div class="col-12">
                        <div class="text-muted small">Remarks</div>
                        <div>{{ $purchaseReturn->remarks }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Items</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Product</th>
                            <th>Variant</th>
                            <th>Qty Returned</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchaseReturn->items as $item)
                            <tr>
                                <td>{{ $item->product?->name }}</td>
                                <td>{{ $item->variant?->name }}</td>
                                <td>{{ $item->qty }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
