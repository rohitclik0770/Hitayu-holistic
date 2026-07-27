@extends('admin.layouts.app')

@section('page-title', 'Purchase Return '.$purchaseReturn->return_number)
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ route('erp.purchase-returns.index') }}" class="btn btn-light border challan-no-print">
        <i class="ti ti-arrow-left me-1"></i>Back
    </a>
@endsection

@section('content')
    @php
        $rows = $purchaseReturn->items->map(function ($item): array {
            $qty = (int) $item->qty;
            $price = (float) ($item->mrnItem?->price ?? 0);
            $gstRate = (float) ($item->mrnItem?->purchaseOrderItem?->gst_rate ?? $item->variant?->gst_rate ?? $item->product?->gst_rate ?? 0);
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
        'documentTitle' => 'Purchase Return Challan',
        'vendor' => $purchaseReturn->vendor,
        'details' => [
            'Return No' => $purchaseReturn->return_number,
            'Return Date' => $purchaseReturn->return_date?->format('d-m-Y'),
            'Against MRN' => $purchaseReturn->mrn?->mrn_number,
            'Invoice No' => $purchaseReturn->mrn?->invoice_no,
            'Invoice Date' => $purchaseReturn->mrn?->invoice_date?->format('d-m-Y'),
            'Warehouse' => $purchaseReturn->mrn?->warehouse?->name,
            'Remarks' => $purchaseReturn->remarks,
        ],
        'rows' => $rows,
    ])
@endsection
