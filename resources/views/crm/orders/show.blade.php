@extends('layout.main')

@section('main-section')
    @push('title')
        <title>{{ $order->order_number }}</title>
    @endpush

    @php
        $status = $order->status instanceof \BackedEnum ? $order->status->value : $order->status;
        $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : $order->payment_status;
    @endphp

    <div class="page-wrapper">
        <div class="content">
            <div class="page-header">
                <div class="add-item d-flex">
                    <div class="page-title">
                        <h4 class="fw-bold">{{ $order->order_number }}</h4>
                        <h6>{{ $order->customer?->name ?? 'Guest' }} / {{ str($status)->replace('_', ' ')->title() }}</h6>
                    </div>
                </div>
                <div class="page-btn">
                    <a href="{{ route('orders') }}" class="btn btn-light">Back</a>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Items</h5></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Item</th>
                                            <th>SKU</th>
                                            <th>Qty</th>
                                            <th>Unit</th>
                                            <th>Discount</th>
                                            <th>GST</th>
                                            <th>Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($order->items as $item)
                                            @php
                                                $rawDiscountTotal = data_get($item->raw_payload, 'total_discount');
                                                $discountTotal = is_numeric($rawDiscountTotal)
                                                    ? round(max(0, (float) $rawDiscountTotal), 2)
                                                    : 0.0;

                                                $lineTotal = (float) $item->line_total;
                                                $gstRate = data_get($item->raw_payload, 'tax_percentage')
                                                    ?? $item->productVariant?->gst_rate
                                                    ?? $item->product?->gst_rate;
                                                $taxIncluded = data_get($item->raw_payload, 'tax_included')
                                                    ?? $item->productVariant?->tax_included
                                                    ?? $item->product?->tax_included
                                                    ?? false;

                                                $savedTaxTotal = round(max(0, (float) $item->tax_total), 2);
                                                $taxableTotal = max(0, $lineTotal - $discountTotal);
                                                $calculatedTaxTotal = is_numeric($gstRate) && (float) $gstRate > 0
                                                    ? ($taxIncluded
                                                        ? round($taxableTotal - ($taxableTotal / (1 + ((float) $gstRate / 100))), 2)
                                                        : round($taxableTotal * (float) $gstRate / 100, 2))
                                                    : 0.0;
                                                $taxTotal = $savedTaxTotal > 0 ? $savedTaxTotal : $calculatedTaxTotal;
                                                $finalItemTotal = max(0, $taxableTotal + ($taxIncluded ? 0 : $taxTotal));
                                            @endphp
                                            <tr>
                                                <td>{{ $item->name }}</td>
                                                <td>{{ $item->sku ?? '-' }}</td>
                                                <td>{{ $item->quantity }}</td>
                                                <td>Rs. {{ number_format($item->unit_price, 2) }}</td>
                                                <td>Rs. {{ number_format($discountTotal, 2) }}</td>
                                                <td>
                                                    @if (is_numeric($gstRate))
                                                        {{ number_format((float) $gstRate, 2) }}% / Rs. {{ number_format($taxTotal, 2) }}
                                                    @else
                                                        Rs. {{ number_format($taxTotal, 2) }}
                                                    @endif
                                                </td>
                                                <td>Rs. {{ number_format($finalItemTotal, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <h5 class="mb-0">Tracking Timeline</h5>
                            @if ($order->shipment)
                                <a href="{{ route('shipments.show', $order->shipment) }}" class="btn btn-sm btn-outline-primary">Shipment Detail</a>
                            @endif
                        </div>
                        <div class="card-body">
                            @forelse ($order->shipment?->trackingEvents ?? [] as $event)
                                <div class="border-start border-2 ps-3 pb-3">
                                    <strong>{{ str($event->status)->replace('_', ' ')->title() }}</strong>
                                    <div class="text-muted small">{{ $event->location ?? 'Location pending' }} / {{ $event->event_time?->format('d M Y h:i A') }}</div>
                                    <div>{{ $event->courier_remark }}</div>
                                </div>
                            @empty
                                <p class="text-muted mb-0">No Shiprocket movements received yet.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Order Summary</h5></div>
                        <div class="card-body">
                            <p><strong>Status:</strong> {{ str($status)->replace('_', ' ')->title() }}</p>
                            <p><strong>Payment:</strong> {{ str($payment)->title() }}</p>
                            <p><strong>Total:</strong> Rs. {{ number_format($order->grand_total, 2) }}</p>
                            <p><strong>Phone:</strong> {{ $order->customer?->phone ?? '-' }}</p>
                            <p class="mb-0"><strong>Address:</strong><br>{{ $order->shippingAddress?->address1 }} {{ $order->shippingAddress?->address2 }}<br>{{ $order->shippingAddress?->city }} {{ $order->shippingAddress?->pincode }}</p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Activity</h5></div>
                        <div class="card-body">
                            @forelse ($order->statusHistories as $history)
                                <div class="border-bottom pb-2 mb-2">
                                    <strong>{{ str($history->to_status)->replace('_', ' ')->title() }}</strong>
                                    <div class="text-muted small">{{ $history->created_at->format('d M Y h:i A') }}</div>
                                    <div>{{ $history->note }}</div>
                                </div>
                            @empty
                                <p class="text-muted mb-0">No status history yet.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
