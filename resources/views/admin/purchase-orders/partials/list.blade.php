@php
    $statusColors = [
        'pending' => 'warning',
        'generated' => 'info',
        'partial' => 'primary',
        'complete' => 'success',
        'cancelled' => 'secondary',
    ];
@endphp

<div class="table-responsive">
    <table class="table datatable" data-dt-empty-text="No purchase orders found.">
        <thead class="thead-light">
            <tr>
                <th>PO Date</th>
                <th>PO ID</th>
                <th>Name</th>
                <th>Vendor Name</th>
                <th>No of Items</th>
                <th>PO Qty</th>
                <th>Received Qty</th>
                <th>Pending Qty</th>
                <th>User Name</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($purchaseOrders as $row)
                @php $po = $row['po']; @endphp
                <tr>
                    <td>{{ $po->created_at?->format('d M Y') }}</td>
                    <td><a href="{{ route('erp.purchase-orders.show', $po) }}">{{ $po->po_number }}</a></td>
                    <td>{{ $po->name }}</td>
                    <td>{{ $po->vendor->company_name ?: $po->vendor->name }}</td>
                    <td>{{ $row['item_count'] }}</td>
                    <td>{{ $row['total_qty'] }}</td>
                    <td>{{ $row['received_qty'] }}</td>
                    <td>{{ $row['pending_qty'] }}</td>
                    <td>{{ $po->creator->name ?? '-' }}</td>
                    <td><span class="badge bg-{{ $statusColors[$po->status] ?? 'secondary' }}">{{ ucfirst($po->status) }}</span></td>
                    <td>
                        <div class="d-flex gap-1">
                            <a href="{{ route('erp.purchase-orders.show', $po) }}" class="btn btn-sm btn-light border">
                                <i class="ti ti-eye"></i>
                            </a>
                            @if ($po->status === 'pending' && user_can('inventory.po.pending'))
                                <form method="POST" action="{{ route('erp.purchase-orders.approve', $po) }}" data-confirm="Approve this purchase order?">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-success" title="Approve"><i class="ti ti-check"></i></button>
                                </form>
                                <form method="POST" action="{{ route('erp.purchase-orders.cancel', $po) }}" data-confirm="Cancel this purchase order?">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-danger" title="Cancel"><i class="ti ti-x"></i></button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
