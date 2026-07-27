@extends('admin.layouts.app')

@section('page-title', 'MRN '.$mrn->mrn_number)
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ route('erp.mrn.index') }}" class="btn btn-light border challan-no-print">
        <i class="ti ti-arrow-left me-1"></i>Back
    </a>
@endsection

@section('content')
    @php
        $rows = $mrn->items->map(function ($item): array {
            $qty = (int) $item->qty;
            $price = (float) $item->price;
            $gstRate = (float) ($item->purchaseOrderItem?->gst_rate ?? $item->variant?->gst_rate ?? $item->product?->gst_rate ?? 0);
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
        'documentTitle' => 'Material Receipt Note',
        'vendor' => $mrn->vendor,
        'details' => [
            'MRN No' => $mrn->mrn_number,
            'Purchase Order' => $mrn->purchaseOrder?->po_number,
            'Invoice No' => $mrn->invoice_no,
            'Invoice Date' => $mrn->invoice_date?->format('d-m-Y'),
            'Received Date' => $mrn->received_date?->format('d-m-Y'),
            'Warehouse' => $mrn->warehouse?->name,
            'Remarks' => $mrn->remarks,
        ],
        'rows' => $rows,
    ])
@endsection
