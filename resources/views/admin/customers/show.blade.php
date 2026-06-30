@extends('admin.layouts.app')

@section('page-title', 'Customer 360')
@section('page-subtitle', ($customer->name ?: 'Customer').' / complete orders, calls, payments, complaints and shipment history.')

@section('page-actions')
    <a href="{{ route('customers') }}" class="btn btn-light">
        <i class="ti ti-arrow-left me-1"></i>Customers
    </a>
    @if ($customer->phone)
        <a href="{{ route('ecommerce.calling-queue', ['search' => $customer->phone]) }}" class="btn btn-outline-primary">
            <i class="ti ti-phone-call me-1"></i>Call Desk
        </a>
    @endif
@endsection

@section('content')
    @php
        $money = fn ($amount) => 'Rs '.number_format((float) $amount, 2);
        $address = $customer->addresses->first();
        $addressLine = collect([$address?->address1, $address?->address2, $address?->city, $address?->state, $address?->pincode])->filter()->join(', ');
    @endphp

    <style>
        .customer-360-hero {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            background: #fff;
        }

        .customer-360-avatar {
            width: 54px;
            height: 54px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #edf4ff;
            color: #1f5eff;
            font-weight: 700;
            font-size: 20px;
        }

        .customer-360-panel {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            background: #fff;
        }

        .customer-360-tabs .nav-link {
            border: 0;
            color: #526075;
            font-weight: 600;
        }

        .customer-360-tabs .nav-link.active {
            color: #1f5eff;
            background: #edf4ff;
            border-radius: 8px;
        }

        .timeline-dot {
            width: 10px;
            height: 10px;
            border-radius: 999px;
            background: #1f5eff;
            margin-top: 6px;
        }
    </style>

    <div class="customer-360-hero p-3 mb-3">
        <div class="d-flex flex-wrap gap-3 align-items-start justify-content-between">
            <div class="d-flex gap-3">
                <span class="customer-360-avatar">{{ str($customer->name ?: 'C')->substr(0, 1)->upper() }}</span>
                <div>
                    <h4 class="mb-1">{{ $customer->name ?: 'Customer' }}</h4>
                    <div class="text-muted">{{ $customer->phone ?: '-' }} · {{ $customer->email ?: '-' }}</div>
                    <div class="text-muted small mt-1">{{ $addressLine ?: 'No default address captured' }}</div>
                    <div class="mt-2">
                        @foreach (collect($customer->tags ?? [])->take(5) as $tag)
                            <span class="badge bg-light text-dark border">{{ $tag }}</span>
                        @endforeach
                        @if ($customer->shopify_customer_id)
                            <span class="badge bg-success-subtle text-success border">Shopify {{ $customer->shopify_customer_id }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="text-end">
                <div class="text-muted small">Last Interaction</div>
                <div class="fw-semibold">{{ $metrics['last_interaction']?->format('d M Y, h:i A') ?? '-' }}</div>
                <div class="text-muted small mt-2">Preferred Language</div>
                <div class="fw-semibold">{{ $metrics['preferred_language'] }}</div>
            </div>
        </div>
    </div>

    <div class="row">
        <x-admin.stat-card label="Total Orders" :value="$metrics['total_orders']" icon="ti ti-shopping-cart" color="primary" />
        <x-admin.stat-card label="Lifetime Value" :value="$money($metrics['lifetime_value'])" icon="ti ti-currency-rupee" color="success" />
        <x-admin.stat-card label="Pending Payments" :value="$metrics['pending_payments']" icon="ti ti-credit-card" color="warning" />
        <x-admin.stat-card label="Open Complaints" :value="$metrics['open_complaints']" icon="ti ti-message-report" color="danger" />
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="customer-360-panel p-3 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-1">AI Insights</h5>
                        <p class="text-muted small mb-0">Operational signals generated from customer history.</p>
                    </div>
                    <span class="badge bg-{{ $insights['risk'] === 'Low' ? 'success' : 'warning' }}">{{ $insights['risk'] }} Risk</span>
                </div>
                <div class="mt-3">
                    <div class="text-muted small">Sentiment</div>
                    <div class="fw-semibold">{{ $insights['sentiment'] }}</div>
                </div>
                <div class="mt-3">
                    <div class="text-muted small">Pending Amount</div>
                    <div class="fw-semibold">{{ $money($insights['pending_amount']) }}</div>
                </div>
                <div class="alert alert-light border mt-3 mb-0">{{ $insights['recommendation'] }}</div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="customer-360-panel p-3 h-100">
                <h5 class="mb-3">Recent Activity</h5>
                @forelse ($activities->take(6) as $activity)
                    <div class="d-flex gap-2 mb-3">
                        <span class="timeline-dot"></span>
                        <div>
                            <div class="fw-semibold">{{ $activity['type'] }} · {{ $activity['label'] }}</div>
                            <div class="text-muted small">{{ $activity['meta'] }} · {{ $activity['time']?->format('d M Y, h:i A') ?? '-' }}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-muted mb-0">No activity available.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <ul class="nav customer-360-tabs gap-2 mb-3" role="tablist">
                @foreach (['overview' => 'Overview', 'orders' => 'Orders', 'calls' => 'Calls', 'payments' => 'Payments', 'complaints' => 'Complaints', 'shipments' => 'Shipments', 'activities' => 'Activities'] as $tab => $label)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link @if ($loop->first) active @endif" data-bs-toggle="tab" data-bs-target="#customer-{{ $tab }}" type="button">{{ $label }}</button>
                    </li>
                @endforeach
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="customer-overview">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <h6>Contact</h6>
                            <p class="mb-1"><strong>Phone:</strong> {{ $customer->phone ?: '-' }}</p>
                            <p class="mb-1"><strong>Email:</strong> {{ $customer->email ?: '-' }}</p>
                            <p class="mb-0"><strong>Address:</strong> {{ $addressLine ?: '-' }}</p>
                        </div>
                        <div class="col-md-6">
                            <h6>Customer Signals</h6>
                            <p class="mb-1"><strong>Calls:</strong> {{ $metrics['total_calls'] }}</p>
                            <p class="mb-1"><strong>Orders:</strong> {{ $metrics['total_orders'] }}</p>
                            <p class="mb-0"><strong>Open complaints:</strong> {{ $metrics['open_complaints'] }}</p>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="customer-orders">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Order</th><th>Status</th><th>Payment</th><th>Total</th><th>Ordered</th></tr></thead>
                            <tbody>
                                @forelse ($customer->orders as $order)
                                    <tr>
                                        <td><a href="{{ route('orders.show', $order) }}">{{ $order->order_number }}</a></td>
                                        <td>{{ str($order->status?->value ?? $order->status)->replace('_', ' ')->title() }}</td>
                                        <td>{{ str($order->payment_status?->value ?? $order->payment_status)->replace('_', ' ')->title() }}</td>
                                        <td>{{ $money($order->grand_total) }}</td>
                                        <td>{{ $order->ordered_at?->format('d M Y') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No orders.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="customer-calls">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Reference</th><th>Status</th><th>Outcome</th><th>Agent</th><th>Started</th></tr></thead>
                            <tbody>
                                @forelse ($customer->ivrCalls as $call)
                                    <tr>
                                        <td>{{ $call->call_reference ?: '-' }}</td>
                                        <td>{{ str($call->status ?: 'received')->replace('_', ' ')->title() }}</td>
                                        <td>{{ str($call->outcome ?: '-')->replace('_', ' ')->title() }}</td>
                                        <td>{{ $call->assignee?->name ?? '-' }}</td>
                                        <td>{{ $call->started_at?->format('d M Y, h:i A') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No calls.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="customer-payments">
                    <h6 class="mb-2">Payment Links</h6>
                    <div class="table-responsive mb-3">
                        <table class="table align-middle">
                            <thead><tr><th>Order</th><th>Status</th><th>Amount</th><th>Due</th><th>Reminder</th><th>Link</th></tr></thead>
                            <tbody>
                                @forelse ($paymentLinks as $link)
                                    <tr>
                                        <td>{{ $link->order?->order_number ?? '-' }}</td>
                                        <td>{{ str($link->status)->replace('_', ' ')->title() }}</td>
                                        <td>{{ $money($link->amount) }}</td>
                                        <td>{{ $link->due_at?->format('d M Y') ?? '-' }}</td>
                                        <td>
                                            {{ $link->reminder_stage ? str($link->reminder_stage)->replace('_', ' ')->title() : 'Not sent' }}
                                            @if ($link->last_reminder_sent_at)
                                                <div class="text-muted small">{{ $link->last_reminder_sent_at->format('d M Y, h:i A') }}</div>
                                            @endif
                                        </td>
                                        <td><a href="{{ $link->url }}" target="_blank">Open</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-muted text-center">No payment links.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <h6 class="mb-2">Collected Payments</h6>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Order</th><th>Provider</th><th>Status</th><th>Amount</th><th>Paid At</th></tr></thead>
                            <tbody>
                                @forelse ($payments as $payment)
                                    <tr>
                                        <td>{{ $payment['order']->order_number }}</td>
                                        <td>{{ str($payment['provider'])->title() }}</td>
                                        <td>{{ str($payment['status']?->value ?? $payment['status'])->replace('_', ' ')->title() }}</td>
                                        <td>{{ $money($payment['amount']) }}</td>
                                        <td>{{ $payment['paid_at']?->format('d M Y, h:i A') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No payment records.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="customer-complaints">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Lead</th><th>Source</th><th>Status</th><th>Assignee</th><th>Last Remark</th></tr></thead>
                            <tbody>
                                @forelse ($customer->leads as $lead)
                                    <tr>
                                        <td><a href="{{ route('leads.show', $lead) }}">{{ $lead->lead_number }}</a></td>
                                        <td>{{ \App\Models\Lead::SOURCES[$lead->source] ?? str($lead->source)->title() }}</td>
                                        <td>{{ \App\Models\Lead::STATUSES[$lead->status] ?? str($lead->status)->title() }}</td>
                                        <td>{{ $lead->assignee?->name ?? '-' }}</td>
                                        <td>{{ $lead->last_remark ?: '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No complaints or leads.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="customer-shipments">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Order</th><th>AWB</th><th>Courier</th><th>Status</th><th>Updated</th></tr></thead>
                            <tbody>
                                @forelse ($shipments as $shipment)
                                    <tr>
                                        <td>{{ $shipment->order?->order_number ?? '-' }}</td>
                                        <td>{{ $shipment->awb_code ?: '-' }}</td>
                                        <td>{{ $shipment->courier_name ?: '-' }}</td>
                                        <td>{{ str($shipment->current_status?->value ?? $shipment->current_status)->replace('_', ' ')->title() }}</td>
                                        <td>{{ $shipment->current_status_at?->format('d M Y, h:i A') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No shipments.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="customer-activities">
                    @forelse ($activities as $activity)
                        <div class="d-flex gap-2 mb-3">
                            <span class="timeline-dot"></span>
                            <div>
                                <div class="fw-semibold">{{ $activity['type'] }} · {{ $activity['label'] }}</div>
                                <div class="text-muted small">{{ $activity['meta'] }} · {{ $activity['time']?->format('d M Y, h:i A') ?? '-' }}</div>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No activity available.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
