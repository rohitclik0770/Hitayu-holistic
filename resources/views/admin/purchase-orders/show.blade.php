@extends('admin.layouts.app')

@section('page-title', 'Purchase Order '.$purchaseOrder->po_number)
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ url()->previous() }}" class="btn btn-light border challan-no-print">
        <i class="ti ti-arrow-left me-1"></i>Back
    </a>
@endsection

@section('content')
    @php
        $rows = $purchaseOrder->items->map(function ($item): array {
            $qty = (int) $item->qty;
            $price = (float) $item->price;
            $gstRate = (float) $item->gst_rate;
            $subtotal = $qty * $price;
            $gstAmount = $subtotal * $gstRate / 100;

            return [
                'description' => $item->product?->name ?: 'Product',
                'sku' => $item->variant?->sku ?: $item->product?->sku,
                'variant' => $item->variant?->name ?: 'Default',
                'price' => $price,
                'qty' => $qty,
                'subtotal' => $subtotal,
                'gst_rate' => $gstRate,
                'gst_amount' => $gstAmount,
                'total' => $subtotal + $gstAmount,
            ];
        });
    @endphp

    @include('admin.partials.challan', [
        'documentTitle' => 'Purchase Order Challan',
        'vendor' => $purchaseOrder->vendor,
        'details' => [
            'PO No' => $purchaseOrder->po_number,
            'PO Name' => $purchaseOrder->name,
            'Status' => str($purchaseOrder->status)->title(),
            'Created Date' => $purchaseOrder->created_at?->format('d-m-Y'),
            'Approved Date' => $purchaseOrder->approved_at?->format('d-m-Y'),
            'Created By' => $purchaseOrder->creator?->name,
            'Remarks' => $purchaseOrder->remarks,
        ],
        'rows' => $rows,
    ])
@endsection
