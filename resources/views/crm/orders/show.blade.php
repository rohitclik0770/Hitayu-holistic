@extends('layout.main')

@section('main-section')
    @push('title')
        <title>{{ $order->order_number }}</title>
    @endpush

    @php
        $status = $order->status instanceof \BackedEnum ? $order->status->value : $order->status;
        $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : $order->payment_status;
        $taxModes = $order->items
            ->map(fn ($item) => (bool) data_get($item->raw_payload, 'tax_included', data_get($order->raw_payload, 'taxes_included', false)) ? 'Inclusive' : 'Exclusive')
            ->unique()
            ->values();
        $taxModeLabel = $taxModes->count() === 1 ? $taxModes->first() : 'Mixed';
    @endphp

    @push('styles')
        <style>
            .order-edit-history-timeline {
                position: relative;
                display: grid;
                gap: 1rem;
            }

            .order-edit-history-item {
                position: relative;
                padding: 1rem 1rem 1rem 2.25rem;
                border: 1px solid #e6ecf2;
                border-radius: 8px;
                background: #fff;
                box-shadow: 0 1px 2px rgba(16, 24, 40, .04);
            }

            .order-edit-history-item::before {
                content: "";
                position: absolute;
                left: 1.1rem;
                top: 2.35rem;
                bottom: 1rem;
                border-left: 1px dashed #d0d8e2;
            }

            .order-edit-history-dot {
                position: absolute;
                left: .78rem;
                top: 1.15rem;
                width: .7rem;
                height: .7rem;
                border-radius: 50%;
                background: #84bd32;
                box-shadow: 0 0 0 5px rgba(132, 189, 50, .14);
            }

            .order-edit-history-metric {
                border: 1px solid #e3eaf2;
                border-radius: 8px;
                padding: .75rem;
                background: #f9fbfd;
                min-height: 76px;
            }

            .order-edit-history-metric span {
                display: block;
                color: #667085;
                font-size: .76rem;
                margin-bottom: .25rem;
            }

            .order-edit-history-value {
                display: flex;
                align-items: center;
                gap: .45rem;
                flex-wrap: wrap;
                font-weight: 600;
                color: #101828;
            }

            .order-edit-history-change {
                border: 1px solid #e6ecf2;
                background: #fbfdf8;
                padding: .65rem .75rem;
                border-radius: 8px;
            }

            .order-edit-history-remark {
                background: #f8fafc;
                border-radius: 8px;
                padding: .65rem .75rem;
                color: #667085;
            }

            .order-edit-history-meta {
                color: #667085;
                font-size: .82rem;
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

                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="mb-0">Edit History</h5>
                                {{-- <div class="text-muted small"></div> --}}
                            </div>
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
                                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                                            <div>
                                                <div class="fw-semibold">{{ $history->user?->name ?? 'System' }}</div>
                                                <div class="order-edit-history-meta">
                                                    {{ $history->created_at?->format('d M Y h:i A') }}
                                                    <span class="mx-1">/</span>
                                                    {{ str($history->payment_action ?: 'save_only')->replace('_', ' ')->title() }}
                                                </div>
                                            </div>
                                            <span class="badge bg-success-subtle text-success">CRM Edit</span>
                                        </div>

                                        <div class="row g-2 mt-3">
                                            <div class="col-md-3 col-sm-6">
                                                <div class="order-edit-history-metric">
                                                    <span>Total</span>
                                                    <div class="order-edit-history-value">
                                                        Rs. {{ number_format((float) $history->previous_total, 2) }}
                                                        <i class="ti ti-arrow-right text-muted"></i>
                                                        Rs. {{ number_format((float) $history->new_total, 2) }}
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-3 col-sm-6">
                                                <div class="order-edit-history-metric">
                                                    <span>Shipping</span>
                                                    <div class="order-edit-history-value">
                                                        Rs. {{ number_format((float) $history->previous_shipping_total, 2) }}
                                                        <i class="ti ti-arrow-right text-muted"></i>
                                                        Rs. {{ number_format((float) $history->new_shipping_total, 2) }}
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-3 col-sm-6">
                                                <div class="order-edit-history-metric">
                                                    <span>Discount</span>
                                                    <div class="order-edit-history-value">
                                                        Rs. {{ number_format((float) $history->previous_discount_total, 2) }}
                                                        <i class="ti ti-arrow-right text-muted"></i>
                                                        Rs. {{ number_format((float) $history->new_discount_total, 2) }}
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-3 col-sm-6">
                                                <div class="order-edit-history-metric">
                                                    <span>GST / Tax</span>
                                                    <div class="order-edit-history-value">
                                                        Rs. {{ number_format((float) $history->previous_tax_total, 2) }}
                                                        <i class="ti ti-arrow-right text-muted"></i>
                                                        Rs. {{ number_format((float) $history->new_tax_total, 2) }}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        @if ($changes->isNotEmpty())
                                            <div class="row g-2 mt-2">
                                                @foreach ($changes->take(4) as $change)
                                                    <div class="col-md-6">
                                                        <div class="order-edit-history-change small h-100">
                                                            <span class="badge bg-light text-dark me-1">{{ str(data_get($change, 'type'))->title() }}</span>
                                                            {{ data_get($change, 'name') }}
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                            @if ($changes->count() > 4)
                                                <div class="text-muted small mt-2">+{{ $changes->count() - 4 }} more item change(s)</div>
                                            @endif
                                        @endif

                                        @if ($history->remarks)
                                            <div class="order-edit-history-remark small mt-2">{{ $history->remarks }}</div>
                                        @endif
                                    </div>
                                @empty
                                    <p class="text-muted mb-0">No order edits recorded yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Order Summary</h5></div>
                        <div class="card-body">
                            <p><strong>Status:</strong> {{ str($status)->replace('_', ' ')->title() }}</p>
                            <p><strong>Payment:</strong> {{ str($payment)->title() }}</p>
                            <p><strong>Subtotal:</strong> Rs. {{ number_format((float) $order->subtotal, 2) }}</p>
                            <p><strong>Cart Discount:</strong> Rs. {{ number_format((float) $order->discount_total, 2) }}</p>
                            <p><strong>Shipping Charges:</strong> Rs. {{ number_format((float) $order->shipping_total, 2) }}</p>
                            <p><strong>GST / Tax ({{ $taxModeLabel }}):</strong> Rs. {{ number_format((float) $order->tax_total, 2) }}</p>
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
