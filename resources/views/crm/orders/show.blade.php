@extends('layout.main')

@section('main-section')
    @push('title')
        <title>{{ $order->order_number }}</title>
    @endpush

    @php
        $status = $order->status instanceof \BackedEnum ? $order->status->value : $order->status;
        $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : $order->payment_status;
    @endphp

    @push('styles')
        <style>
            .order-edit-history-timeline {
                position: relative;
            }

            .order-edit-history-item {
                position: relative;
                padding-left: 1.5rem;
                padding-bottom: 1.25rem;
            }

            .order-edit-history-item::before {
                content: "";
                position: absolute;
                left: .35rem;
                top: 1.1rem;
                bottom: 0;
                border-left: 1px solid #dbe4ef;
            }

            .order-edit-history-item:last-child {
                padding-bottom: 0;
            }

            .order-edit-history-item:last-child::before {
                display: none;
            }

            .order-edit-history-dot {
                position: absolute;
                left: 0;
                top: .35rem;
                width: .75rem;
                height: .75rem;
                border-radius: 50%;
                background: #84bd32;
                box-shadow: 0 0 0 4px rgba(132, 189, 50, .14);
            }

            .order-edit-history-metric {
                border: 1px solid #e3eaf2;
                border-radius: 8px;
                padding: .55rem .7rem;
                background: #f8fafc;
            }

            .order-edit-history-metric span {
                display: block;
                color: #667085;
                font-size: .76rem;
            }

            .order-edit-history-change {
                border-left: 3px solid #84bd32;
                background: #fbfdf8;
                padding: .5rem .65rem;
                border-radius: 6px;
            }
        </style>
    @endpush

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
                                                $displayPrice = app(\App\Services\OrderItemPriceDisplayService::class)->forItem($item, $order);
                                            @endphp
                                            <tr>
                                                <td>{{ $item->name }}</td>
                                                <td>{{ $item->sku ?? '-' }}</td>
                                                <td>{{ $item->quantity }}</td>
                                                <td>Rs. {{ number_format($displayPrice['unit_price'], 2) }}</td>
                                                <td>Rs. {{ number_format($displayPrice['discount_total'], 2) }}</td>
                                                <td>
                                                    @if ($displayPrice['gst_rate'] !== null)
                                                        {{ number_format($displayPrice['gst_rate'], 2) }}% {{ $displayPrice['tax_included'] ? 'Incl' : 'Excl' }} / Rs. {{ number_format($displayPrice['tax_total'], 2) }}
                                                    @else
                                                        Rs. {{ number_format($displayPrice['tax_total'], 2) }}
                                                    @endif
                                                </td>
                                                <td>Rs. {{ number_format($displayPrice['total'], 2) }}</td>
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

                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Edit History</h5>
                            <span class="badge bg-light text-dark">{{ $order->editHistories->count() }}</span>
                        </div>
                        <div class="card-body">
                            <div class="order-edit-history-timeline">
                                @forelse ($order->editHistories->sortByDesc('created_at') as $history)
                                    @php
                                        $changes = collect(data_get($history->change_summary, 'items', []));
                                    @endphp
                                    <div class="order-edit-history-item">
                                        <span class="order-edit-history-dot"></span>
                                        <div class="d-flex justify-content-between gap-2">
                                            <div>
                                                <strong>{{ $history->user?->name ?? 'System' }}</strong>
                                                <div class="text-muted small">{{ $history->created_at?->format('d M Y h:i A') }} / {{ str($history->payment_action ?: 'save_only')->replace('_', ' ')->title() }}</div>
                                            </div>
                                            <span class="badge bg-success-subtle text-success">CRM Edit</span>
                                        </div>

                                        <div class="row g-2 mt-2">
                                            <div class="col-6">
                                                <div class="order-edit-history-metric">
                                                    <span>Total</span>
                                                    <strong>Rs. {{ number_format((float) $history->previous_total, 2) }}</strong>
                                                    <i class="ti ti-arrow-right mx-1 text-muted"></i>
                                                    <strong>Rs. {{ number_format((float) $history->new_total, 2) }}</strong>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="order-edit-history-metric">
                                                    <span>Shipping</span>
                                                    <strong>Rs. {{ number_format((float) $history->previous_shipping_total, 2) }}</strong>
                                                    <i class="ti ti-arrow-right mx-1 text-muted"></i>
                                                    <strong>Rs. {{ number_format((float) $history->new_shipping_total, 2) }}</strong>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="order-edit-history-metric">
                                                    <span>Discount</span>
                                                    <strong>Rs. {{ number_format((float) $history->previous_discount_total, 2) }}</strong>
                                                    <i class="ti ti-arrow-right mx-1 text-muted"></i>
                                                    <strong>Rs. {{ number_format((float) $history->new_discount_total, 2) }}</strong>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="order-edit-history-metric">
                                                    <span>GST / Tax</span>
                                                    <strong>Rs. {{ number_format((float) $history->previous_tax_total, 2) }}</strong>
                                                    <i class="ti ti-arrow-right mx-1 text-muted"></i>
                                                    <strong>Rs. {{ number_format((float) $history->new_tax_total, 2) }}</strong>
                                                </div>
                                            </div>
                                        </div>

                                        @if ($history->remarks)
                                            <div class="text-muted small mt-2">{{ $history->remarks }}</div>
                                        @endif

                                        @if ($changes->isNotEmpty())
                                            <div class="d-grid gap-2 mt-2">
                                                @foreach ($changes->take(3) as $change)
                                                    <div class="order-edit-history-change small">
                                                        <strong>{{ str(data_get($change, 'type'))->title() }}:</strong>
                                                        {{ data_get($change, 'name') }}
                                                    </div>
                                                @endforeach
                                                @if ($changes->count() > 3)
                                                    <div class="text-muted small">+{{ $changes->count() - 3 }} more item change(s)</div>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @empty
                                    <p class="text-muted mb-0">No order edits recorded yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
