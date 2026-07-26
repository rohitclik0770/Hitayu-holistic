@extends('admin.layouts.app')

@section('page-title', 'MRN '.$mrn->mrn_number)
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ route('erp.mrn.index') }}" class="btn btn-light border">
        <i class="ti ti-arrow-left me-1"></i>Back
    </a>
@endsection

@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="text-muted small">Vendor</div>
                    <div class="fw-semibold">{{ $mrn->vendor->company_name ?: $mrn->vendor->name }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Purchase Order</div>
                    <div>{{ $mrn->purchaseOrder->po_number ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Warehouse</div>
                    <div>{{ $mrn->warehouse->name }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Invoice No</div>
                    <div>{{ $mrn->invoice_no }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Invoice Date</div>
                    <div>{{ $mrn->invoice_date?->format('d M Y') }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Received Date</div>
                    <div>{{ $mrn->received_date?->format('d M Y') }}</div>
                </div>
                @if ($mrn->remarks)
                    <div class="col-12">
                        <div class="text-muted small">Remarks</div>
                        <div>{{ $mrn->remarks }}</div>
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
                            <th>Qty Received</th>
                            <th>Qty Returned</th>
                            <th>Price</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($mrn->items as $item)
                            <tr>
                                <td>{{ $item->product?->name }}</td>
                                <td>{{ $item->variant?->name }}</td>
                                <td>{{ $item->qty }}</td>
                                <td>{{ $item->return_qty }}</td>
                                <td>{{ number_format($item->price, 2) }}</td>
                                <td>{{ number_format($item->qty * $item->price, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
