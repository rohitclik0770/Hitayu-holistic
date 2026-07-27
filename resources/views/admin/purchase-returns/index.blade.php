@extends('admin.layouts.app')

@section('page-title', 'Return Challans')
@section('page-subtitle', '')

@section('content')
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Return Challans</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable">
                    <thead class="thead-light">
                        <tr>
                            <th>Return #</th>
                            <th>Vendor</th>
                            <th>MRN #</th>
                            <th>Return Date</th>
                            <th>Items</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchaseReturns as $return)
                            <tr>
                                <td>{{ $return->return_number }}</td>
                                <td>{{ $return->vendor->company_name ?: $return->vendor->name }}</td>
                                <td>{{ $return->mrn->mrn_number }}</td>
                                <td>{{ $return->return_date?->format('d M Y') }}</td>
                                <td>{{ $return->items->sum('qty') }}</td>
                                <td>
                                    @if (user_can('inventory.purchase_return.challan'))
                                        <a href="{{ route('erp.purchase-returns.show', $return) }}" class="btn btn-sm btn-light border">
                                            <i class="ti ti-eye"></i>
                                        </a>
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
