@extends('admin.layouts.app')

@php
    $statusColors = [
        'pending' => 'warning',
        'generated' => 'info',
        'partial' => 'primary',
        'complete' => 'success',
        'cancelled' => 'secondary',
    ];
@endphp

@section('page-title', 'Purchase Order '.$purchaseOrder->po_number)
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ url()->previous() }}" class="btn btn-light border">
        <i class="ti ti-arrow-left me-1"></i>Back
    </a>
@endsection

@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="text-muted small">PO Name</div>
                    <div class="fw-semibold">{{ $purchaseOrder->name }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Vendor</div>
                    <div class="fw-semibold">{{ $purchaseOrder->vendor->company_name ?: $purchaseOrder->vendor->name }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Status</div>
                    <span class="badge bg-{{ $statusColors[$purchaseOrder->status] ?? 'secondary' }}">{{ ucfirst($purchaseOrder->status) }}</span>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Created</div>
                    <div>{{ $purchaseOrder->created_at?->format('d M Y, h:i A') }} @if ($purchaseOrder->creator) by {{ $purchaseOrder->creator->name }} @endif</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Approved</div>
                    <div>
                        @if ($purchaseOrder->approved_at)
                            {{ $purchaseOrder->approved_at->format('d M Y, h:i A') }} @if ($purchaseOrder->approver) by {{ $purchaseOrder->approver->name }} @endif
                        @else
                            -
                        @endif
                    </div>
                </div>
                @if ($purchaseOrder->description)
                    <div class="col-12">
                        <div class="text-muted small">Description</div>
                        <div>{{ $purchaseOrder->description }}</div>
                    </div>
                @endif
                @if ($purchaseOrder->remarks)
                    <div class="col-12">
                        <div class="text-muted small">Remarks</div>
                        <div>{{ $purchaseOrder->remarks }}</div>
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
                            <th>Qty</th>
                            <th>Received</th>
                            <th>Pending</th>
                            <th>Price</th>
                            <th>GST %</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchaseOrder->items as $item)
                            <tr>
                                <td>{{ $item->product?->name }}</td>
                                <td>{{ $item->variant?->name }}</td>
                                <td>{{ $item->qty }}</td>
                                <td>{{ $item->received_qty }}</td>
                                <td>{{ $item->pendingQty() }}</td>
                                <td>{{ number_format($item->price, 2) }}</td>
                                <td>{{ number_format($item->gst_rate, 2) }}</td>
                                <td>{{ number_format($item->qty * $item->price, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="7" class="text-end fw-semibold">Freight Charges</td>
                            <td>{{ number_format($purchaseOrder->freight_charges, 2) }}</td>
                        </tr>
                        <tr>
                            <td colspan="7" class="text-end fw-semibold">Loading Charges</td>
                            <td>{{ number_format($purchaseOrder->loading_charges, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
@endsection
