@extends('admin.layouts.app')

@section('page-title', 'IVR Calling Queue')
@section('page-subtitle', '')

@section('page-actions')
    <form method="POST" action="{{ route('ivr.availability') }}" class="d-flex gap-2 align-items-center">
        @csrf
        @php
            $myIvrProfile = auth()->user()?->ivrAgentProfile;
            $available = (bool) ($myIvrProfile?->is_available ?? false);
        @endphp
        <input type="hidden" name="is_available" value="{{ $available ? 0 : 1 }}">
        <input type="text" name="executive_number" class="form-control form-control-sm" placeholder="Your IVR number" value="{{ $myIvrProfile?->executive_number }}" style="width: 170px;">
        <button type="submit" class="btn btn-{{ $available ? 'success' : 'outline-primary' }}">
            <i class="ti ti-headset me-1"></i>{{ $available ? 'Available' : 'Go Available' }}
        </button>
    </form>
@endsection

@section('content')
    @include('admin.partials.channel-dashboard-styles')

    <style>
        .ivr-stat-card {
            border: 1px solid #e7edf5;
            border-radius: 8px;
            background: #ffffff;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        }

        .ivr-stat-card .card-body {
            min-height: 86px;
            padding: 14px;
        }

        .ivr-stat-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 8px;
            color: #ffffff;
            font-size: 20px;
            flex-shrink: 0;
        }

        .ivr-stat-card p {
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.25;
        }

        .ivr-stat-card h5 {
            color: #0f172a;
            font-size: 20px;
            line-height: 1.1;
        }

        .ivr-stat-card small {
            color: #94a3b8;
            font-size: 11px;
        }

        .ivr-product-panel {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            background: #fbfcff;
            padding: 16px;
        }

        .ivr-availability-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 38px;
            padding: 8px 12px;
            border-radius: 6px;
            background: #fff;
            border: 1px solid #e9edf5;
            font-weight: 600;
        }

        .ivr-availability-pill.available {
            color: #0f8a4b;
            border-color: #bfe8d3;
            background: #f0fbf5;
        }

        .ivr-availability-pill.unavailable {
            color: #b42318;
            border-color: #ffd0ca;
            background: #fff5f3;
        }

        .ivr-form-section {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            padding: 16px;
            background: #ffffff;
        }

        .ivr-form-section + .ivr-form-section {
            margin-top: 16px;
        }

        .ivr-section-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }

        .ivr-section-title h6 {
            margin: 0;
            font-weight: 700;
        }

        .ivr-product-row {
            border: 1px solid #eef1f6;
            border-radius: 8px;
            padding: 12px;
            background: #fbfcff;
        }

        .ivr-product-row .form-label {
            margin-bottom: .35rem;
            font-size: .88rem;
            font-weight: 600;
        }

        .ivr-product-row .ivr-product-controls {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            flex-wrap: wrap;
        }

        .ivr-product-row .ivr-product-controls .ivr-availability-pill {
            min-width: 130px;
            flex: 1 1 auto;
        }

        .ivr-product-row .ivr-remove-product {
            min-width: 0;
            padding: 0.55rem 0.8rem;
        }

        @media (max-width: 991.98px) {
            .ivr-product-row .ivr-product-controls {
                flex-direction: column;
                align-items: stretch;
            }
        }

        .ivr-action-panel {
            border: 1px solid #dbe7ff;
            border-radius: 8px;
            padding: 12px;
            background: #f7fbff;
        }

        .ivr-step-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .ivr-step-title span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            color: #ffffff;
            background: #9dc83e;
            font-size: 12px;
            font-weight: 700;
        }

        .ivr-action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
        }

        .ivr-action-card {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            min-height: 82px;
            padding: 14px;
            border: 1px solid #dfe6f1;
            border-radius: 8px;
            background: #ffffff;
            cursor: pointer;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
        }

        .ivr-action-card:hover,
        .ivr-action-card:has(input:checked) {
            border-color: #9dc83e;
            background: #fbfff1;
            box-shadow: 0 0 0 3px rgba(157, 200, 62, 0.12);
        }

        .ivr-action-card input {
            margin-top: 3px;
        }

        .ivr-action-card strong {
            display: block;
            color: #0f172a;
            line-height: 1.25;
        }

        .ivr-action-card small {
            display: block;
            margin-top: 4px;
            color: #64748b;
            line-height: 1.35;
        }

        @media (max-width: 575.98px) {
            .ivr-action-grid {
                grid-template-columns: 1fr;
            }
        }

        .ivr-form-section {
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }

        .ivr-section-title h6 {
            color: #0f172a;
        }

        .ivr-product-row {
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .ivr-product-row:focus-within {
            border-color: #9dc83e;
            box-shadow: 0 0 0 3px rgba(157, 200, 62, 0.12);
        }

        .ivr-product-row .select2-container {
            width: 100% !important;
        }

        .call-action-modal .select2-container {
            width: 100% !important;
        }

        .call-action-modal .select2-dropdown {
            z-index: 1060;
        }

        .ivr-order-products {
            border: 1px solid #e5ebf3;
            border-radius: 8px;
            background: #fbfcff;
        }

        .ivr-order-products__summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 12px 14px;
        }

        .ivr-order-products__meta {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .ivr-order-products__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), .08);
            font-size: 18px;
            flex-shrink: 0;
        }

        .ivr-order-products__title {
            color: #0f172a;
            font-weight: 700;
            line-height: 1.25;
        }

        .ivr-order-products__hint {
            color: #64748b;
            font-size: 12px;
            line-height: 1.35;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 760px;
        }

        .ivr-products-toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .ivr-products-toggle .ti-chevron-down {
            transition: transform 0.2s ease;
        }

        .ivr-products-toggle[aria-expanded="true"] .ti-chevron-down {
            transform: rotate(180deg);
        }

        .ivr-collapse-toggle .ti-chevron-down {
            transition: transform 0.18s ease;
        }

        .ivr-rotated {
            transform: rotate(180deg) !important;
        }

        .ivr-products-table-wrap {
            border-top: 1px solid #e5ebf3;
            padding: 0 14px 14px;
        }

        .ivr-products-table {
            background: #ffffff;
        }

        .ivr-products-table th {
            color: #475569;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .ivr-products-table td {
            vertical-align: middle;
        }

        @media (max-width: 767.98px) {
            .ivr-order-products__summary {
                align-items: flex-start;
                flex-direction: column;
            }

            .ivr-order-products__hint {
                max-width: 100%;
            }
        }

        .ivr-filter-card {
            border-color: #e5ebf3;
            border-radius: 8px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }

        .ivr-filter-card .card-body {
            padding: 24px 26px;
        }

        .ivr-filter-card .form-label {
            color: #0f172a;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .ivr-filter-card .form-select,
        .ivr-filter-btn {
            min-height: 46px;
        }

        .ivr-filter-form {
            display: grid;
            grid-template-columns: minmax(190px, 0.85fr) minmax(190px, 0.85fr) minmax(150px, 0.65fr) minmax(150px, 0.65fr) max-content;
            gap: 12px;
            align-items: end;
        }

        .ivr-filter-field {
            min-width: 0;
        }

        .ivr-filter-actions {
            display: flex;
            align-items: center;
            flex-wrap: nowrap;
            gap: 8px;
            justify-content: flex-end;
        }

        .ivr-filter-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 6px;
            font-weight: 700;
            line-height: 1.1;
            padding: 0 14px;
            white-space: nowrap;
        }

        .ivr-filter-btn--primary {
            min-width: 108px;
        }

        .ivr-filter-btn--muted {
            color: #334155;
            background: #f8fafc;
            border-color: #eef2f7;
        }

        .ivr-filter-btn--muted:hover {
            color: #0f172a;
            background: #eef2f7;
            border-color: #e2e8f0;
        }

        .ivr-filter-btn--wide {
            min-width: 108px;
        }

        @media (max-width: 991.98px) {
            .ivr-filter-form {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .ivr-filter-actions {
                grid-column: 1 / -1;
                flex-wrap: wrap;
                justify-content: flex-start;
            }
        }

        @media (max-width: 767.98px) {
            .ivr-filter-form {
                grid-template-columns: 1fr;
            }

            .ivr-filter-actions {
                grid-column: auto;
            }
        }

        @media (max-width: 575.98px) {
            .ivr-filter-btn {
                flex: 1 1 calc(50% - 6px);
            }

            .ivr-filter-btn--wide {
                min-width: 0;
            }
        }
    </style>

    @php
        $summary = $summary ?? [];
        $summaryCards = [
            ['Queue Calls', $summary['queue_calls'] ?? 0, 'Open calls', 'ti ti-phone-call', 'bg-primary'],
            ['Missed', $summary['missed'] ?? 0, 'Filtered calls', 'ti ti-phone-off', 'bg-danger'],
            ['Answered', $summary['answered'] ?? 0, 'Filtered calls', 'ti ti-phone-check', 'bg-success'],
            ['Handled', $summary['handled'] ?? 0, 'Filtered calls', 'ti ti-circle-check', 'bg-info'],
            ['Payment pending', $summary['payment_pending'] ?? 0, 'Orders unpaid', 'ti ti-hourglass-low', 'bg-warning'],
            ['Payment Done', $summary['payment_done'] ?? 0, 'Paid / partial', 'ti ti-circle-check-filled', 'bg-success'],
            ['Pay Later', $summary['pay_later'] ?? 0, 'COD actions', 'ti ti-clock-dollar', 'bg-warning'],
            ['Payment Link generated', $summary['payment_link_generated'] ?? 0, 'Pay now / partial', 'ti ti-credit-card', 'bg-primary'],
            ['Follow up', $summary['follow_up'] ?? 0, 'Follow-up actions', 'ti ti-calendar-time', 'bg-secondary'],
            ['Cancelled', $summary['cancelled'] ?? 0, 'Cancelled calls', 'ti ti-circle-x', 'bg-danger'],
            ['Executives', $summary['available_executives'] ?? 0, 'Available now', 'ti ti-user-check', 'bg-teal'],
        ];
    @endphp

    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-2 mb-3 ivr-queue-summary">
        @foreach ($summaryCards as [$label, $value, $hint, $icon, $color])
            <div class="col d-flex">
                <div class="card ivr-stat-card w-100">
                    <div class="card-body d-flex align-items-center gap-2">
                        <span class="ivr-stat-icon {{ $color }}"><i class="{{ $icon }}"></i></span>
                        <div class="min-w-0">
                            <p class="mb-1">{{ $label }}</p>
                            <h5 class="mb-0">{{ number_format($value) }}</h5>
                            <small>{{ $hint }}</small>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card mb-3 ivr-filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('ecommerce.calling-queue') }}" class="ivr-filter-form">
                <div class="ivr-filter-field">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        @if (request()->routeIs('ecommerce.calling-queue'))
                            <option value="queue_calls" @selected($filters['status'] === '' || $filters['status'] === 'queue_calls')>Queue Calls</option>
                        @else
                            <option value="" @selected($filters['status'] === '')>All Calls</option>
                        @endif
                        <option value="queue_calls" @selected($filters['status'] === 'queue_calls')>Queue Calls</option>
                        <option value="missed" @selected($filters['status'] === 'missed')>Missed</option>
                        <option value="answered" @selected($filters['status'] === 'answered')>Answered</option>
                        <option value="handled" @selected($filters['status'] === 'handled')>Handled</option>
                        <option value="payment_pending" @selected($filters['status'] === 'payment_pending')>Payment pending</option>
                        <option value="payment_done" @selected($filters['status'] === 'payment_done')>Payment Done</option>
                        <option value="pay_later" @selected($filters['status'] === 'pay_later')>Pay Later</option>
                        <option value="payment_link_generated" @selected($filters['status'] === 'payment_link_generated')>Payment Link generated</option>
                        <option value="follow_up" @selected($filters['status'] === 'follow_up')>Follow up</option>
                        <option value="cancelled" @selected($filters['status'] === 'cancelled')>Cancelled</option>
                    </select>
                </div>
                <div class="ivr-filter-field">
                    <label class="form-label">Executive</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">All Executives</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected($filters['assigned_to'] == $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ivr-filter-field">
                    <label class="form-label">Date From</label>
                    <input type="date" name="date_from" class="form-control" value="{{ $filters['date_from'] }}">
                </div>
                <div class="ivr-filter-field">
                    <label class="form-label">Date To</label>
                    <input type="date" name="date_to" class="form-control" value="{{ $filters['date_to'] }}">
                </div>
                <div class="ivr-filter-actions">
                    <button type="submit" class="btn btn-primary ivr-filter-btn ivr-filter-btn--primary">
                        <i class="ti ti-filter me-1"></i>Apply
                    </button>
                    <a href="{{ route('ecommerce.calling-queue') }}" class="btn btn-light ivr-filter-btn ivr-filter-btn--muted">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                    <a href="{{ route('ecommerce.calling-queue', array_filter(['status' => 'follow_up', 'assigned_to' => $filters['assigned_to'] ?: null, 'date_from' => now()->toDateString(), 'date_to' => now()->toDateString()])) }}"
                        class="btn btn-{{ $filters['status'] === 'follow_up' && $filters['date_from'] === now()->toDateString() && $filters['date_to'] === now()->toDateString() ? 'primary' : 'outline-primary' }} ivr-filter-btn ivr-filter-btn--wide"
                        title="Today Followups">
                        <i class="ti ti-calendar-time me-1"></i>Today
                    </a>
                    @if (user_can('users.permissions'))
                        <button type="button" class="btn btn-outline-primary ivr-filter-btn" data-bs-toggle="modal" data-bs-target="#ivrAgentModal">
                            <i class="ti ti-users-plus me-1"></i>Executives
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- <div class="alert alert-info d-flex align-items-start gap-2">
        <i class="ti ti-webhook fs-20 mt-1"></i>
        <div>
            <div><strong>IVR Webhook:</strong> Share this URL with the IVR provider.</div>
            <code>{{ url('/webhook') }}?mobileno=#CNUM#&Time=#START#&VMN=#VMN#&END=#END#&DURATION=#DURATION#&EXENO=#EXENO#&RFN=#RFN#&STAT=#STAT#&REC=#REC#</code>
        </div>
    </div> --}}

    <div class="row g-3">
        @forelse ($calls as $call)
            @php
                $customer = $call->customer;
                $order = $call->order ?: $customer?->orders?->first();
                $paymentAction = $call->actions->whereIn('action', ['pay_now', 'partial_payment'])->last();
                $paymentLink = $paymentAction?->paymentLink ?: $call->actions->pluck('paymentLink')->filter()->last();
                $paymentStatusValue = $order?->payment_status instanceof \BackedEnum
                    ? $order->payment_status->value
                    : (string) ($order?->payment_status ?? 'pending');
                $addressLocked = in_array($paymentStatusValue, ['paid', 'authorized'], true);
                $paymentOption = (string) data_get($order?->raw_payload, 'payment_option', $paymentAction?->action);
                $isPartialPayment = in_array($paymentOption, ['partial_payment', 'pay_partial'], true) || $paymentAction?->action === 'partial_payment';
                $paymentLinkAmount = (float) ($paymentLink?->amount ?? data_get($order?->raw_payload, 'payment_link_amount', 0));
                $partialAmount = (float) data_get($order?->raw_payload, 'partial_paid_amount', data_get($order?->raw_payload, 'partial_payment_requested_amount', $isPartialPayment ? $paymentLinkAmount : 0));
                $balanceAmount = (float) data_get($order?->raw_payload, 'balance_amount', $isPartialPayment && $order ? max(0, (float) $order->grand_total - $partialAmount) : 0);
                $paymentBadge = match (true) {
                    $paymentStatusValue === 'paid' => ['Paid', 'success'],
                    $paymentStatusValue === 'authorized' => ['Partially Paid', 'info'],
                    $isPartialPayment && $paymentLink => ['Partial Link Generated', 'warning text-dark'],
                    $paymentLink => ['Full Link Generated', 'primary'],
                    $paymentOption === 'cod' => ['COD Pending', 'warning text-dark'],
                    default => [str($paymentStatusValue ?: 'pending')->replace('_', ' ')->title()->toString(), 'secondary'],
                };
                $isHandled = (bool) $call->handled_at;
                $statusColor = $isHandled ? 'success' : ($call->assigned_to ? 'primary' : 'warning');
                $orderItems = $order?->items ?? collect();
                $orderItemCount = $orderItems->count();
                $orderQuantity = $orderItems->sum('quantity');
                $firstOrderItem = $orderItems->first();
                $productsCollapseId = 'callProducts'.$call->id;
                $displayedCallTime = ($call->started_at ?: $call->created_at)?->timezone(config('app.timezone'));
            @endphp
            <div class="col-12">
                <div class="card mb-0">
                    <div class="card-body">
                        <div class="row g-3 align-items-start">
                            <div class="col-xl-3 col-md-6">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-{{ $statusColor }}">{{ $isHandled ? 'Handled' : ($call->assigned_to ? 'Assigned' : 'Unassigned') }}</span>
                                    <span class="text-muted small">{{ $displayedCallTime?->format('d M Y, h:i A') }}</span>
                                </div>
                                <h5 class="mb-1">{{ $call->customer_number ?: 'Unknown Number' }}</h5>
                                <div class="text-muted small">Ref: {{ $call->call_reference ?: '-' }}</div>
                                <div class="text-muted small">Status: {{ str($call->status instanceof \BackedEnum ? $call->status->value : ($call->status ?: 'received'))->replace('_', ' ')->title() }}</div>
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <div class="fw-semibold">{{ $customer?->name ?? 'New customer' }}</div>
                                <div class="text-muted small">{{ $customer?->email ?: 'Email not available' }}</div>
                                <div class="text-muted small">{{ $customer?->phone ?: $call->customer_number }}</div>
                                <div class="mt-2">
                                    <span class="badge bg-light text-dark border">{{ $customer?->orders?->count() ?? 0 }} previous order{{ ($customer?->orders?->count() ?? 0) === 1 ? '' : 's' }}</span>
                                </div>
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <div class="fw-semibold">Executive</div>
                                <div>{{ $call->assignee?->name ?? 'No available executive' }}</div>
                                @if ($call->fallbackFrom)
                                    <div class="text-warning small">Fallback from {{ $call->fallbackFrom->name }}</div>
                                @endif
                                <div class="text-muted small">Executive No: {{ $call->executive_number ?: '-' }}</div>
                                <div class="text-muted small">Virtual No: {{ $call->virtual_number ?: '-' }}</div>
                            </div>

                            <div class="col-xl-3 col-md-6 text-xl-end">
                                @if ($order)
                                    <div class="mb-2">
                                        <a href="{{ route('orders.show', $order) }}" class="btn btn-sm btn-outline-secondary">
                                            {{ $order->order_number }} / Rs. {{ number_format($order->grand_total, 2) }}
                                        </a>
                                    </div>
                                @endif
                                @if ($paymentLink)
                                    <div class="mb-2">
                                        <a href="{{ $paymentLink->url }}" target="_blank" class="btn btn-sm btn-outline-success">
                                            <i class="ti ti-link me-1"></i>Payment Link
                                        </a>
                                    </div>
                                @endif
                                @if ($order)
                                    <div class="small text-xl-end">
                                        <span class="badge bg-{{ $paymentBadge[1] }}">{{ $paymentBadge[0] }}</span>
                                        @if ($paymentLink)
                                            <div class="text-muted mt-1">
                                                Link: Rs. {{ number_format($paymentLinkAmount, 2) }}
                                                <span class="text-capitalize">({{ str($paymentLink->status instanceof \BackedEnum ? $paymentLink->status->value : $paymentLink->status)->replace('_', ' ') }})</span>
                                            </div>
                                        @endif
                                        @if ($isPartialPayment)
                                            <div class="text-muted">
                                                Partial: Rs. {{ number_format($partialAmount, 2) }}
                                                / Balance: Rs. {{ number_format($balanceAmount, 2) }}
                                            </div>
                                        @endif
                                    </div>
                                @endif
                                @if ($call->recording_file)
                                    <div class="mb-2">
                                        <a href="{{ $call->recording_file }}" target="_blank" class="btn btn-sm btn-light">
                                            <i class="ti ti-player-play me-1"></i>Recording
                                        </a>
                                    </div>
                                @endif
                                @if (user_can(['orders.verify', 'leads.followups.manage', 'leads.cancel']))
                                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#callActionModal{{ $call->id }}">
                                        <i class="ti ti-edit me-1"></i>Handle Call
                                    </button>
                                @endif
                            </div>
                        </div>

                        @php
                            $customerOrders = $customer?->orders?->sortByDesc(fn ($order) => $order->ordered_at)->values() ?? collect();
                            $recentOrders = $customerOrders->take(3);
                            $totalSpent = $customerOrders->sum(fn ($order) => (float) $order->grand_total);
                            $customerAddresses = $customer?->addresses ?? collect();
                            $customerSince = $customer?->created_at?->format('d M Y');
                            $leadStatus = $call->outcome ? str($call->outcome)->replace('_', ' ')->title() : 'New call';
                            $orderShippingAddress = $order?->shippingAddress;
                            $orderStatus = $order?->status instanceof \BackedEnum ? $order->status->value : ($order?->status ?: 'pending');
                            $paymentStatus = $order?->payment_status instanceof \BackedEnum ? $order->payment_status->value : ($order?->payment_status ?: 'pending');
                            $orderSource = $order?->source ?: 'N/A';
                            $orderChannel = $order?->channel?->name ?: 'N/A';
                        @endphp

                        <div class="row g-3 mt-3 ivr-customer-detail-panel">
                            <div class="col-lg-4">
                                <div class="card border-0 shadow-sm h-100">
                                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                        <div>
                                            <h6 class="mb-1">Customer Profile</h6>
                                            <small class="text-muted">Complete customer summary</small>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-{{ $customer?->orders?->count() ? 'success' : 'primary' }}">{{ $customer ? 'Existing' : 'New' }}</span>
                                            <button class="btn btn-sm btn-outline-secondary ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#customerProfileCollapse{{ $call->id }}" aria-expanded="false" aria-controls="customerProfileCollapse{{ $call->id }}">
                                                <i class="ti ti-chevron-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="collapse" id="customerProfileCollapse{{ $call->id }}">
                                        <div class="card-body">
                                            <div class="fw-semibold fs-5">{{ $customer?->name ?? 'Unknown Customer' }}</div>
                                            <div class="text-muted mb-3">{{ $customer?->email ?: 'Email not available' }}</div>
                                            <div class="d-flex flex-wrap gap-2 mb-3">
                                                <span class="badge bg-light border text-dark">Phone: {{ $customer?->phone ?: $call->customer_number }}</span>
                                                @if($customer?->alternate_phone)
                                                    <span class="badge bg-light border text-dark">Alternate: {{ $customer->alternate_phone }}</span>
                                                @endif
                                            </div>
                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <div class="text-muted small">Orders</div>
                                                    <div class="fw-semibold">{{ $customerOrders->count() }}</div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="text-muted small">Total spent</div>
                                                    <div class="fw-semibold">Rs. {{ number_format($totalSpent, 2) }}</div>
                                                </div>
                                            </div>
                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <div class="text-muted small">Customer since</div>
                                                    <div class="fw-semibold">{{ $customerSince ?: '-' }}</div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="text-muted small">Lead status</div>
                                                    <div class="fw-semibold">{{ $leadStatus }}</div>
                                                </div>
                                            </div>
                                            <div class="text-muted small">Reference: {{ $call->call_reference ?: '-' }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="card border-0 shadow-sm h-100">
                                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                        <div>
                                            <h6 class="mb-1">Recent Orders</h6>
                                            <small class="text-muted">Latest customer orders</small>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-primary">{{ $customerOrders->count() }} total</span>
                                            <button class="btn btn-sm btn-outline-secondary ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#recentOrdersCollapse{{ $call->id }}" aria-expanded="false" aria-controls="recentOrdersCollapse{{ $call->id }}">
                                                <i class="ti ti-chevron-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="collapse" id="recentOrdersCollapse{{ $call->id }}">
                                        <div class="card-body">
                                            @if($recentOrders->isEmpty())
                                                <div class="text-muted">No previous orders found for this customer.</div>
                                            @else
                                                <ul class="list-group list-group-flush">
                                                    @foreach($recentOrders as $recentOrder)
                                                        <li class="list-group-item px-0 py-2 border-0">
                                                            <a href="{{ route('orders.show', $recentOrder) }}" class="d-flex justify-content-between align-items-start text-decoration-none text-body">
                                                                <div>
                                                                    <div class="fw-semibold">{{ $recentOrder->order_number }}</div>
                                                                    <div class="text-muted small">{{ $recentOrder->ordered_at?->format('d M Y') ?: '-' }}</div>
                                                                </div>
                                                                <div class="text-end">
                                                                    <div class="badge bg-light text-dark border">Rs. {{ number_format($recentOrder->grand_total, 2) }}</div>
                                                                    <div class="text-muted small mt-1">{{ str($recentOrder->status instanceof \BackedEnum ? $recentOrder->status->value : ($recentOrder->status ?: 'pending'))->replace('_', ' ')->title() }}</div>
                                                                </div>
                                                            </a>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                                @if($customerOrders->count() > 3)
                                                    <div class="text-end mt-2">
                                                        <span class="text-muted small">Showing 3 of {{ $customerOrders->count() }} orders</span>
                                                    </div>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="card border-0 shadow-sm h-100">
                                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                        <div>
                                            <h6 class="mb-1">Addresses</h6>
                                            <small class="text-muted">Customer shipping & billing addresses</small>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-secondary">{{ $customerAddresses->count() }}</span>
                                            <button class="btn btn-sm btn-outline-secondary ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#addressesCollapse{{ $call->id }}" aria-expanded="false" aria-controls="addressesCollapse{{ $call->id }}">
                                                <i class="ti ti-chevron-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="collapse" id="addressesCollapse{{ $call->id }}">
                                        <div class="card-body">
                                            @if($customerAddresses->isEmpty())
                                                <div class="text-muted">No saved addresses for this customer.</div>
                                            @else
                                                @foreach($customerAddresses->take(2) as $address)
                                                    <div class="mb-3">
                                                        <div class="fw-semibold small">{{ ucfirst($address->label ?: 'Address') }}</div>
                                                        <div class="text-muted small">
                                                            {{ $address->address1 }}{{ $address->address2 ? ', '.$address->address2 : '' }}<br>
                                                            {{ $address->city }}, {{ $address->state }} {{ $address->pincode }}
                                                        </div>
                                                    </div>
                                                @endforeach
                                                @if($customerAddresses->count() > 2)
                                                    <div class="text-muted small">Showing 2 of {{ $customerAddresses->count() }} addresses</div>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($order)
                            <div class="card border-0 shadow-sm mt-3">
                                <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                    <div>
                                        <h6 class="mb-1">Order Products</h6>
                                        <small class="text-muted">All line items for this order</small>
                                    </div>
                                        <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-light text-dark border">{{ $orderItemCount }} item{{ $orderItemCount === 1 ? '' : 's' }}</span>
                                        <button class="btn btn-sm btn-outline-secondary ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#orderProductsCollapse{{ $call->id }}" aria-expanded="false" aria-controls="orderProductsCollapse{{ $call->id }}">
                                            <i class="ti ti-chevron-down"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="collapse" id="orderProductsCollapse{{ $call->id }}">
                                    <div class="card-body">
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered mb-0 ivr-products-table">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Item</th>
                                                        <th>SKU</th>
                                                        <th class="text-center">Qty</th>
                                                        <th class="text-end">Unit</th>
                                                        <th class="text-end">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse ($orderItems as $item)
                                                        <tr>
                                                            <td>{{ $item->name }}</td>
                                                            <td>{{ $item->sku ?: '-' }}</td>
                                                            <td class="text-center">{{ $item->quantity }}</td>
                                                            <td class="text-end">Rs. {{ number_format($item->unit_price, 2) }}</td>
                                                            <td class="text-end">Rs. {{ number_format($item->line_total, 2) }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="5" class="text-center text-muted py-3">No products added to this order.</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center text-muted py-5">No IVR calls received yet.</div>
                </div>
            </div>
        @endforelse
    </div>

    <div class="mt-3">
        {{ $calls->links() }}
    </div>
@endsection

@section('modals')
    @php
        $ivrProductCatalog = $productCatalog ?? [];
        $ivrCustomerOptions = $customerOptions ?? [];
    @endphp

    @if (user_can('users.permissions'))
    <div class="modal fade" id="ivrAgentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">IVR Executives</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('ivr.agents.store') }}">
                    @csrf
                    <div class="modal-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label">User</label>
                                <select name="user_id" class="form-select" required>
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Executive Number</label>
                                <input type="text" name="executive_number" class="form-control" placeholder="+91...">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Priority</label>
                                <input type="number" name="priority" class="form-control" value="100" min="1" max="999" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Max Open</label>
                                <input type="number" name="max_open_calls" class="form-control" value="10" min="1" max="100" required>
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_available" value="1" checked>
                                    <label class="form-check-label">On</label>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Executive</th>
                                        <th>Number</th>
                                        <th>Priority</th>
                                        <th>Max Open</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($agents as $agent)
                                        <tr>
                                            <td>{{ $agent->user?->name }}</td>
                                            <td>{{ $agent->executive_number ?: '-' }}</td>
                                            <td>{{ $agent->priority }}</td>
                                            <td>{{ $agent->max_open_calls }}</td>
                                            <td><span class="badge bg-{{ $agent->is_available ? 'success' : 'secondary' }}">{{ $agent->is_available ? 'Available' : 'Offline' }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center text-muted">No IVR executives configured.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Executive</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    @foreach ($calls as $call)
        @php
            $canCreateOrderOutcome = user_can('orders.verify');
            $canFollowUpOutcome = user_can('leads.followups.manage');
            $canCancelOutcome = user_can('leads.cancel');
            $customer = $call->customer;
            $order = $call->order;
            $address = $order?->shippingAddress ?: $customer?->addresses?->first();
            $firstItem = $order?->items?->first();
            $defaultAction = $canCreateOrderOutcome && $firstItem ? 'pay_now' : ($canFollowUpOutcome ? 'follow_up' : ($canCancelOutcome ? 'cancel' : ''));
            $initialItems = $order?->items?->map(fn ($item) => [
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) data_get($item->raw_payload, 'discount_percent', 0),
                'sku' => $item->sku,
            ])->values()->all() ?: [];
        @endphp
        @continue($defaultAction === '')
        <div class="modal fade call-action-modal" id="callActionModal{{ $call->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl">
                <div class="modal-content">
                    <form method="POST" action="{{ route('ivr.calls.actions.store', $call) }}">
                        @csrf
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Handle Call - {{ $call->customer_number ?: 'Unknown Number' }}</h5>
                                <p class="text-muted mb-0">{{ $customer?->name ?? 'New customer' }}{{ $order ? ' / '.$order->order_number : '' }}</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body bg-light">
                            <div class="ivr-form-section">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>1</span>Lead Details</h6>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">Lead Type</label>
                                        <select name="lead_type" class="form-select ivr-lead-type-select" required>
                                            <option value="inquiry">General inquiry</option>
                                            <option value="product_buying" @selected((bool) $firstItem)>Product buying</option>
                                        </select>
                                    </div>
                                    <div class="col-md-9 ivr-query-field">
                                        <label class="form-label">Requirement</label>
                                        <input type="text" name="product_name" class="form-control ivr-product-name-input" value="{{ $firstItem?->name }}" placeholder="Customer requirement or product query">
                                    </div>
                                </div>
                            </div>

                            <div class="ivr-form-section">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>2</span>Customer</h6>
                                </div>
                                <input type="hidden" name="customer_id" class="ivr-customer-id" value="{{ $customer?->id }}">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label">Customer</label>
                                        <select class="form-select ivr-customer-select" data-placeholder="Search existing customer or type a new name / phone / email">
                                            <option value=""></option>
                                            @foreach ($ivrCustomerOptions as $option)
                                                <option value="{{ $option['id'] }}" @selected($customer?->id === $option['id'])>
                                                    {{ trim(($option['name'] ?: 'Customer').' | '.($option['phone'] ?: '-').' | '.($option['email'] ?: '-')) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Customer Name</label>
                                        <input type="text" name="customer_name" class="form-control ivr-customer-name" value="{{ $customer?->name }}" data-shipment-required="1">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">WhatsApp / Phone</label>
                                        <input type="text" name="customer_phone" class="form-control ivr-customer-phone" value="{{ $customer?->phone ?: $call->customer_number }}" data-shipment-required="1" inputmode="tel">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Alternate Number</label>
                                        <input type="text" name="customer_alternate_phone" class="form-control ivr-customer-alternate-phone" value="{{ $customer?->alternate_phone }}" inputmode="tel">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="customer_email" class="form-control ivr-customer-email" value="{{ $customer?->email }}">
                                    </div>
                                </div>
                            </div>

                            @if ($order)
                                <div class="ivr-form-section">
                                    <div class="ivr-section-title">
                                        <h6 class="ivr-step-title"><span>3</span>Order Choice</h6>
                                    </div>
                                    <div class="ivr-action-grid">
                                        <label class="ivr-action-card">
                                            <input type="radio" name="order_mode" class="form-check-input ivr-order-mode-radio" value="existing" checked>
                                            <span>
                                                <strong>Continue {{ $order->order_number }}</strong>
                                                <small>Review and update the order already linked with this call.</small>
                                            </span>
                                        </label>
                                        <label class="ivr-action-card">
                                            <input type="radio" name="order_mode" class="form-check-input ivr-order-mode-radio" value="new">
                                            <span>
                                                <strong>Create New Order</strong>
                                                <small>Keep the customer details, but start with fresh products.</small>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            @else
                                <input type="hidden" name="order_mode" value="new">
                            @endif

                            <div class="ivr-form-section ivr-product-panel d-none">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>{{ $order ? 4 : 3 }}</span>Products To Buy</h6>
                                    <button type="button" class="btn btn-sm btn-outline-primary ivr-add-product">
                                        <i class="ti ti-plus me-1"></i>Add Product
                                    </button>
                                </div>
                                <div class="ivr-product-rows" data-next-index="0">
                                    <script type="application/json" class="ivr-initial-items">@json($initialItems)</script>
                                </div>
                                <div class="d-flex justify-content-end mt-3">
                                    <div class="text-end">
                                        <div class="text-muted small">Subtotal: Rs. <span class="ivr-order-subtotal">0.00</span></div>
                                        <div class="text-muted small">Discount: Rs. <span class="ivr-order-discount">0.00</span></div>
                                        <h5 class="mb-0">Rs. <span class="ivr-order-total">0.00</span></h5>
                                    </div>
                                </div>
                            </div>

                            <div class="ivr-form-section">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>{{ $order ? 5 : 4 }}</span>Delivery Address</h6>
                                    @if ($addressLocked)
                                        <span class="badge bg-success-transparent text-success">Locked after payment</span>
                                    @endif
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Address</label>
                                        <input type="text" name="address1" class="form-control ivr-address1" value="{{ $address?->address1 }}" data-shipment-required="1" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Address 2</label>
                                        <input type="text" name="address2" class="form-control ivr-address2" value="{{ $address?->address2 }}" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">City</label>
                                        <input type="text" name="city" class="form-control ivr-city" value="{{ $address?->city }}" data-shipment-required="1" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">State</label>
                                        <input type="text" name="state" class="form-control ivr-state" value="{{ $address?->state }}" data-shipment-required="1" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label">PIN</label>
                                        <input type="text" name="pincode" class="form-control ivr-pincode" value="{{ $address?->pincode }}" data-shipment-required="1" data-address-field="1" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" @readonly($addressLocked)>
                                    </div>
                                </div>
                            </div>

                            <div class="ivr-form-section">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>{{ $order ? 6 : 5 }}</span>Call Outcome</h6>
                                </div>
                                <div class="row g-3">
                                    <div class="col-12">
                                        <input type="hidden" name="action" class="ivr-action-select" value="{{ $defaultAction }}">
                                        <div class="ivr-action-grid">
                                            @if ($canCreateOrderOutcome)
                                            <label class="ivr-action-card ivr-product-action">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="pay_now" @checked($defaultAction === 'pay_now')>
                                                <span>
                                                    <strong>Create Order & Pay Now</strong>
                                                    <small>Confirm products and send the full payment link.</small>
                                                </span>
                                            </label>
                                            <label class="ivr-action-card ivr-product-action">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="pay_later">
                                                <span>
                                                    <strong>Create Order & Pay Later</strong>
                                                    <small>Confirm products and keep payment pending as COD.</small>
                                                </span>
                                            </label>
                                            <label class="ivr-action-card ivr-product-action">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="partial_payment">
                                                <span>
                                                    <strong>Create Order & Pay Partial</strong>
                                                    <small>Confirm products and collect a partial payment now.</small>
                                                </span>
                                            </label>
                                            @endif
                                            @if ($canFollowUpOutcome)
                                            <label class="ivr-action-card">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="follow_up" @checked($defaultAction === 'follow_up')>
                                                <span>
                                                    <strong>Follow Up With Reminder</strong>
                                                    <small>Schedule the next call without placing an order.</small>
                                                </span>
                                            </label>
                                            @endif
                                            @if ($canCancelOutcome)
                                            <label class="ivr-action-card">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="cancel" @checked($defaultAction === 'cancel')>
                                                <span>
                                                    <strong>Cancel With Remarks</strong>
                                                    <small>Record the cancellation reason against this call/order.</small>
                                                </span>
                                            </label>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-4 ivr-followup-panel">
                                        <label class="form-label">Follow-up Date</label>
                                        <input type="datetime-local" name="followup_at" class="form-control">
                                    </div>
                                    <div class="col-md-4 ivr-payment-panel d-none">
                                        <label class="form-label ivr-amount-label">Payment Link Amount</label>
                                        <input type="number" name="amount" class="form-control ivr-amount-input" value="{{ $order?->grand_total ?? 0 }}" min="1" step="0.01" @disabled(! in_array($defaultAction, ['pay_now', 'partial_payment'], true))>
                                        <div class="form-text ivr-partial-minimum-help d-none"></div>
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label">Remarks</label>
                                        <textarea name="remarks" class="form-control" rows="3" required placeholder="Mandatory remarks for call outcome, customer query, payment commitment or cancellation reason.">{{ $call->remarks }}</textarea>
                                    </div>
                                </div>
                                <div class="ivr-action-panel mt-3">
                                    <div class="small ivr-action-help"></div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save Call Outcome</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

    @php
        $ivrCommercialRules = [
            'partialMinimumPercent' => app(\App\Services\OrderCommercialRulesService::class)->minimumPartialPercent(),
            'discountBelow4000Percent' => (float) app(\App\Services\IntegrationSettingsService::class)->value('order_commercials', 'discount_below_4000_percent', '0'),
            'discountAbove4000Percent' => (float) app(\App\Services\IntegrationSettingsService::class)->value('order_commercials', 'discount_above_4000_percent', '0'),
        ];
    @endphp

    <script>
        window.ivrProductCatalog = @json($ivrProductCatalog);
        window.ivrCustomerOptions = @json($ivrCustomerOptions);
        window.ivrCommercialRules = @json($ivrCommercialRules);

        document.addEventListener('DOMContentLoaded', function () {
            const catalog = window.ivrProductCatalog || [];
            const customers = window.ivrCustomerOptions || [];
            const commercialRules = window.ivrCommercialRules || {};

            jQuery('.collapse[id^="callProducts"]').on('show.bs.collapse hide.bs.collapse', function (event) {
                const isOpening = event.type === 'show';
                const $toggle = jQuery('[data-bs-target="#' + this.id + '"]');

                $toggle.attr('aria-expanded', isOpening ? 'true' : 'false');
                $toggle.find('.ivr-products-toggle-text').text(isOpening ? 'Hide products' : 'View products');
            });

            // Rotate chevrons and update aria-expanded for all collapsible panels created for call details
            jQuery('.collapse[id*="Collapse"]').on('show.bs.collapse hide.bs.collapse', function (event) {
                const isOpening = event.type === 'show';
                const $btn = jQuery('[data-bs-target="#' + this.id + '"]');

                $btn.attr('aria-expanded', isOpening ? 'true' : 'false');
                $btn.find('i.ti-chevron-down').toggleClass('ivr-rotated', isOpening);
            });

            function findProduct(id) {
                return catalog.find((product) => String(product.id) === String(id));
            }

            function findVariant(product, id) {
                return (product?.variants || []).find((variant) => String(variant.id) === String(id));
            }

            function money(value) {
                return Number.parseFloat(value || 0).toFixed(2);
            }

            function orderTotals(subtotal) {
                const discountPercent = subtotal < 4000
                    ? Number.parseFloat(commercialRules.discountBelow4000Percent || 0)
                    : Number.parseFloat(commercialRules.discountAbove4000Percent || 0);
                const discount = Math.min(subtotal, subtotal * Math.max(0, Math.min(100, discountPercent)) / 100);

                return {
                    subtotal,
                    discount,
                    total: Math.max(0, subtotal - discount)
                };
            }

            function setAvailability(row, variant) {
                const status = row.querySelector('.ivr-availability-status');

                if (!status) {
                    return;
                }

                status.classList.remove('available', 'unavailable');

                if (!variant) {
                    status.innerHTML = '<i class="ti ti-info-circle"></i><span>Select variant</span>';
                    return;
                }

                const quantity = Number.parseInt(variant.quantity || 0, 10);

                if (variant.available) {
                    status.classList.add('available');
                    status.innerHTML = '<i class="ti ti-circle-check"></i><span>Available: ' + quantity + '</span>';
                } else {
                    status.classList.add('unavailable');
                    status.innerHTML = '<i class="ti ti-alert-circle"></i><span>Unavailable</span>';
                }
            }

            function syncTotals(form) {
                const grossSubtotal = Array.from(form.querySelectorAll('.ivr-product-row')).reduce((sum, row) => {
                    const quantity = Math.max(1, Number.parseInt(row.querySelector('.ivr-quantity-input')?.value || '1', 10));
                    const price = Number.parseFloat(row.querySelector('.ivr-unit-price-input')?.value || '0');
                    return sum + (quantity * price);
                }, 0);
                const itemDiscountTotal = Array.from(form.querySelectorAll('.ivr-product-row')).reduce((sum, row) => {
                    const quantity = Math.max(1, Number.parseInt(row.querySelector('.ivr-quantity-input')?.value || '1', 10));
                    const price = Number.parseFloat(row.querySelector('.ivr-unit-price-input')?.value || '0');
                    const percent = Math.max(0, Math.min(100, Number.parseFloat(row.querySelector('.ivr-discount-input')?.value || '0')));
                    return sum + Math.round((quantity * price) * (percent / 100) * 100) / 100;
                }, 0);
                const netSubtotal = Math.max(0, grossSubtotal - itemDiscountTotal);
                const totals = orderTotals(netSubtotal);
                const subtotalEl = form.querySelector('.ivr-order-subtotal');
                const discountEl = form.querySelector('.ivr-order-discount');
                const totalEl = form.querySelector('.ivr-order-total');
                const amountInput = form.querySelector('.ivr-amount-input');
                const action = form.querySelector('.ivr-action-select')?.value;
                const totalDiscount = Math.min(grossSubtotal, itemDiscountTotal + totals.discount);
                const finalTotal = Math.max(0, grossSubtotal - totalDiscount);

                if (subtotalEl) {
                    subtotalEl.textContent = money(grossSubtotal);
                }

                if (discountEl) {
                    discountEl.textContent = money(totalDiscount);
                }

                if (totalEl) {
                    totalEl.textContent = money(finalTotal);
                }

                if (amountInput && action !== 'partial_payment') {
                    amountInput.value = money(finalTotal);
                }

                syncPartialMinimum(form);
            }

            function syncPartialMinimum(form) {
                const action = form.querySelector('.ivr-action-select')?.value;
                const amountInput = form.querySelector('.ivr-amount-input');
                const minimumHelp = form.querySelector('.ivr-partial-minimum-help');

                if (!amountInput || !minimumHelp) {
                    return;
                }

                const total = Number.parseFloat(form.querySelector('.ivr-order-total')?.textContent || amountInput.value || '0');
                const percent = Number.parseFloat(commercialRules.partialMinimumPercent || 0);
                const minimumAmount = total * Math.max(0, Math.min(100, percent)) / 100;

                amountInput.min = action === 'partial_payment' && minimumAmount > 0 ? money(minimumAmount) : '1';
                minimumHelp.classList.toggle('d-none', action !== 'partial_payment' || minimumAmount <= 0);
                minimumHelp.textContent = action === 'partial_payment' && minimumAmount > 0
                    ? 'Minimum partial payment: Rs. ' + money(minimumAmount) + ' (' + money(percent) + '%)'
                    : '';
            }

            function syncVariant(row) {
                const product = findProduct(row.querySelector('.ivr-product-select')?.value);
                const variant = findVariant(product, row.querySelector('.ivr-variant-select')?.value);

                row.querySelector('.ivr-product-name-input').value = product?.name || '';
                row.querySelector('.ivr-sku-input').value = variant?.sku || product?.sku || '';
                row.querySelector('.ivr-unit-price-input').value = money(variant?.price || 0);

                setAvailability(row, variant);
                syncTotals(row.closest('form'));
            }

            function rebuildVariants(row, selectedVariant = null) {
                const product = findProduct(row.querySelector('.ivr-product-select')?.value);
                const variantSelect = row.querySelector('.ivr-variant-select');
                const variants = product?.variants || [];

                variantSelect.innerHTML = '<option value="">Select variant</option>';
                variantSelect.disabled = variants.length === 0;

                variants.forEach((variant) => {
                    const option = document.createElement('option');
                    option.value = variant.id;
                    option.textContent = variant.name + ' / Rs. ' + money(variant.price) + ' / ' + (variant.available ? 'Available ' + variant.quantity : 'Unavailable');
                    variantSelect.appendChild(option);
                });

                if (product && variants.length === 0) {
                    const option = document.createElement('option');
                    option.value = '';
                    option.textContent = 'No variants found';
                    variantSelect.appendChild(option);
                }

                if (selectedVariant && findVariant(product, selectedVariant)) {
                    variantSelect.value = selectedVariant;
                } else if (variants.length === 1) {
                    variantSelect.value = variants[0].id;
                }

                syncVariant(row);

                if (row.closest('.modal')?.classList.contains('show')) {
                    refreshSelect2(variantSelect, row.closest('form'), { placeholder: 'Search variant' });
                }
            }

            function productOptions(selectedProduct = '') {
                return ['<option value="">Select product</option>'].concat(catalog.map((product) => {
                    const selected = String(product.id) === String(selectedProduct) ? ' selected' : '';
                    return '<option value="' + product.id + '"' + selected + '>' + product.name + '</option>';
                })).join('');
            }

            function initSelect2(select, form, options = {}) {
                if (!window.jQuery || !jQuery.fn.select2 || jQuery(select).hasClass('select2-hidden-accessible')) {
                    return;
                }

                jQuery(select).select2({
                    width: '100%',
                    dropdownParent: jQuery(form.closest('.modal-content')),
                    allowClear: true,
                    ...options
                });
            }

            function refreshSelect2(select, form, options = {}) {
                if (!window.jQuery || !jQuery.fn.select2) {
                    return;
                }

                const $select = jQuery(select);

                if ($select.hasClass('select2-hidden-accessible')) {
                    $select.select2('destroy');
                }

                initSelect2(select, form, options);
            }

            function refreshFormSelect2(form) {
                const customerSelect = form.querySelector('.ivr-customer-select');
                const productPanel = form.querySelector('.ivr-product-panel');

                refreshSelect2(customerSelect, form, {
                    tags: true,
                    placeholder: customerSelect?.dataset.placeholder,
                    createTag: function (params) {
                        const term = jQuery.trim(params.term);

                        if (term === '') {
                            return null;
                        }

                        return { id: 'new:' + term, text: term };
                    }
                });

                if (productPanel?.classList.contains('d-none')) {
                    return;
                }

                form.querySelectorAll('.ivr-product-select').forEach((select) => {
                    refreshSelect2(select, form, { placeholder: 'Search product' });
                });

                form.querySelectorAll('.ivr-variant-select').forEach((select) => {
                    refreshSelect2(select, form, { placeholder: 'Search variant' });
                });
            }

            function bindSelectChange(select, handler) {
                if (window.jQuery) {
                    jQuery(select).off('change.ivrProducts').on('change.ivrProducts', handler);
                    return;
                }

                select.addEventListener('change', handler);
            }

            function inferNewCustomer(form, value) {
                const trimmed = String(value || '').trim();

                form.querySelector('.ivr-customer-id').value = '';
                form.querySelector('.ivr-customer-name').value = '';
                form.querySelector('.ivr-customer-phone').value = '';
                form.querySelector('.ivr-customer-alternate-phone').value = '';
                form.querySelector('.ivr-customer-email').value = '';

                if (trimmed.includes('@')) {
                    form.querySelector('.ivr-customer-email').value = trimmed;
                } else if ((trimmed.match(/\d/g) || []).length >= 8) {
                    form.querySelector('.ivr-customer-phone').value = trimmed;
                } else {
                    form.querySelector('.ivr-customer-name').value = trimmed;
                }
            }

            function fillCustomer(form, customer) {
                form.querySelector('.ivr-customer-id').value = customer.id || '';
                form.querySelector('.ivr-customer-name').value = customer.name || '';
                form.querySelector('.ivr-customer-phone').value = customer.phone || '';
                form.querySelector('.ivr-customer-alternate-phone').value = customer.alternate_phone || '';
                form.querySelector('.ivr-customer-email').value = customer.email || '';

                if (customer.address && !form.querySelector('[data-address-field="1"][readonly]')) {
                    form.querySelector('.ivr-address1').value = customer.address.address1 || '';
                    form.querySelector('.ivr-address2').value = customer.address.address2 || '';
                    form.querySelector('.ivr-city').value = customer.address.city || '';
                    form.querySelector('.ivr-state').value = customer.address.state || '';
                    form.querySelector('.ivr-pincode').value = customer.address.pincode || '';
                }
            }

            function addProductRow(form, values = {}) {
                const container = form.querySelector('.ivr-product-rows');
                const index = Number.parseInt(container.dataset.nextIndex || '0', 10);
                container.dataset.nextIndex = String(index + 1);

                const row = document.createElement('div');
                row.className = 'ivr-product-row mb-2';
                row.innerHTML =
                    '<div class="row g-2 align-items-end">' +
                        '<div class="col-lg-3 col-md-6">' +
                            '<label class="form-label">Product</label>' +
                            '<select name="product_items[' + index + '][product_id]" class="form-select ivr-product-select">' + productOptions(values.product_id || '') + '</select>' +
                            '<input type="hidden" name="product_items[' + index + '][product_name]" class="ivr-product-name-input" value="">' +
                        '</div>' +
                        '<div class="col-lg-3 col-md-6">' +
                            '<label class="form-label">Variant</label>' +
                            '<select name="product_items[' + index + '][product_variant_id]" class="form-select ivr-variant-select"><option value="">Select variant</option></select>' +
                        '</div>' +
                        '<div class="col-lg-1 col-md-2">' +
                            '<label class="form-label">Qty</label>' +
                            '<input type="number" name="product_items[' + index + '][quantity]" class="form-control ivr-quantity-input" value="' + (values.quantity || 1) + '" min="1">' +
                        '</div>' +
                        '<div class="col-lg-2 col-md-3">' +
                            '<label class="form-label">Unit Price</label>' +
                            '<input type="number" name="product_items[' + index + '][unit_price]" class="form-control ivr-unit-price-input" value="' + money(values.unit_price || 0) + '" min="0" step="0.01">' +
                        '</div>' +
                        '<div class="col-lg-1 col-md-2">' +
                            '<label class="form-label">Discount (%)</label>' +
                            '<input type="number" name="product_items[' + index + '][discount]" class="form-control ivr-discount-input" value="' + money(values.discount || 0) + '" min="0" max="100" step="0.01">' +
                        '</div>' +
                        '<div class="col-lg-2 col-md-4 d-flex align-items-center justify-content-between gap-2">' +
                            '<div class="ivr-availability-pill ivr-availability-status flex-shrink-1"><i class="ti ti-info-circle"></i><span>Select variant</span></div>' +
                            '<div class="d-flex align-items-center flex-shrink-0">' +
                                '<input type="hidden" name="product_items[' + index + '][sku]" class="ivr-sku-input" value="' + (values.sku || '') + '">' +
                                '<button type="button" class="btn btn-outline-secondary ivr-remove-product" aria-label="Remove product"><i class="ti ti-trash"></i></button>' +
                            '</div>' +
                        '</div>' +
                    '</div>';

                container.appendChild(row);
                bindSelectChange(row.querySelector('.ivr-product-select'), () => rebuildVariants(row));
                bindSelectChange(row.querySelector('.ivr-variant-select'), () => syncVariant(row));
                row.querySelector('.ivr-quantity-input').addEventListener('input', () => syncTotals(form));
                row.querySelector('.ivr-unit-price-input').addEventListener('input', () => syncTotals(form));
                row.querySelector('.ivr-discount-input').addEventListener('input', () => syncTotals(form));
                row.querySelector('.ivr-remove-product').addEventListener('click', () => {
                    row.remove();
                    if (!container.querySelector('.ivr-product-row')) {
                        addProductRow(form);
                    }
                    syncTotals(form);
                });

                rebuildVariants(row, values.product_variant_id || null);
                if (form.closest('.modal')?.classList.contains('show') && !row.closest('.ivr-product-panel')?.classList.contains('d-none')) {
                    initSelect2(row.querySelector('.ivr-product-select'), form, { placeholder: 'Search product' });
                    initSelect2(row.querySelector('.ivr-variant-select'), form, { placeholder: 'Search variant' });
                }

                syncTotals(form);
            }

            document.querySelectorAll('[id^="callActionModal"] form').forEach((form) => {
                const leadType = form.querySelector('.ivr-lead-type-select');
                const productPanel = form.querySelector('.ivr-product-panel');
                const queryField = form.querySelector('.ivr-query-field');
                const actionSelect = form.querySelector('.ivr-action-select');
                const actionRadios = form.querySelectorAll('.ivr-action-radio');
                const customerSelect = form.querySelector('.ivr-customer-select');
                const productRows = form.querySelector('.ivr-product-rows');
                const orderModeRadios = form.querySelectorAll('.ivr-order-mode-radio');

                function setAction(value) {
                    actionSelect.value = value;
                    actionRadios.forEach((radio) => {
                        radio.checked = radio.value === value;
                    });
                    syncAction();
                }

                function syncLeadType() {
                    const isProductBuying = leadType.value === 'product_buying';
                    productPanel.classList.toggle('d-none', !isProductBuying);
                    queryField.classList.toggle('d-none', isProductBuying);

                    form.querySelectorAll('.ivr-product-action').forEach((card) => {
                        card.classList.toggle('d-none', !isProductBuying);
                        card.querySelector('input').disabled = !isProductBuying;
                    });

                    if (!isProductBuying && ['pay_now', 'pay_later', 'partial_payment'].includes(actionSelect.value)) {
                        setAction('follow_up');
                        return;
                    }

                    if (isProductBuying && !actionSelect.value) {
                        setAction('pay_now');
                        return;
                    }

                    syncAction();

                    if (isProductBuying && form.closest('.modal')?.classList.contains('show')) {
                        form.querySelectorAll('.ivr-product-select').forEach((select) => {
                            refreshSelect2(select, form, { placeholder: 'Search product' });
                        });

                        form.querySelectorAll('.ivr-variant-select').forEach((select) => {
                            refreshSelect2(select, form, { placeholder: 'Search variant' });
                        });
                    }
                }

                function syncAction() {
                    const action = actionSelect.value;
                    const paymentPanel = form.querySelector('.ivr-payment-panel');
                    const followupPanel = form.querySelector('.ivr-followup-panel');
                    const amountLabel = form.querySelector('.ivr-amount-label');
                    const help = form.querySelector('.ivr-action-help');

                    const requiresPayment = ['pay_now', 'partial_payment'].includes(action);
                    const createsDeliveryOrder = ['pay_now', 'partial_payment', 'pay_later'].includes(action);
                    const amountInput = form.querySelector('.ivr-amount-input');

                    paymentPanel.classList.toggle('d-none', !requiresPayment);
                    followupPanel.classList.toggle('d-none', action !== 'follow_up');
                    form.querySelectorAll('[data-shipment-required]').forEach((input) => {
                        input.required = createsDeliveryOrder;
                    });

                    if (amountInput) {
                        amountInput.disabled = !requiresPayment;
                        amountInput.readOnly = action === 'pay_now';
                    }

                    if (amountLabel) {
                        amountLabel.textContent = action === 'partial_payment' ? 'Partial Payment Amount' : 'Payment Link Amount';
                    }

                    const messages = {
                        pay_now: 'Customer and delivery address are required. The linked order will be updated, then a full PayU payment link will be sent through the enabled channels.',
                        partial_payment: 'Customer and delivery address are required. Enter the amount to collect now; the partial payment link will be sent through the enabled channels.',
                        pay_later: 'Customer and delivery address are required. The linked order will be updated and kept as COD with payment pending.',
                        follow_up: 'No order will be placed. Save a follow-up date and remarks.',
                        cancel: 'The linked order will be cancelled with these remarks when an order is attached.'
                    };

                    help.textContent = messages[action] || '';
                    syncTotals(form);
                    syncPartialMinimum(form);
                }

                leadType.addEventListener('change', syncLeadType);
                actionRadios.forEach((radio) => {
                    radio.addEventListener('change', () => {
                        if (radio.checked) {
                            setAction(radio.value);
                        }
                    });
                });
                form.querySelector('.ivr-add-product').addEventListener('click', () => addProductRow(form));

                jQuery(customerSelect).on('change', function () {
                    const value = String(this.value || '');
                    const customer = customers.find((item) => String(item.id) === value);

                    if (customer) {
                        fillCustomer(form, customer);
                    } else if (value.startsWith('new:')) {
                        inferNewCustomer(form, value.slice(4));
                    }
                });

                const initialScript = productRows.querySelector('.ivr-initial-items');
                const initialItems = initialScript ? JSON.parse(initialScript.textContent || '[]') : [];

                function resetProductRows(items = []) {
                    productRows.innerHTML = '';
                    productRows.dataset.nextIndex = '0';

                    if (items.length > 0) {
                        items.forEach((item) => addProductRow(form, item));
                    } else {
                        addProductRow(form);
                    }
                }

                resetProductRows(initialItems);

                orderModeRadios.forEach((radio) => {
                    radio.addEventListener('change', () => {
                        if (!radio.checked) {
                            return;
                        }

                        resetProductRows(radio.value === 'existing' ? initialItems : []);
                    });
                });

                syncLeadType();

                form.closest('.modal')?.addEventListener('shown.bs.modal', () => {
                    refreshFormSelect2(form);
                });
            });
        });
    </script>
@endsection
