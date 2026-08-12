@extends('admin.layouts.app')

@section('page-title', $pageTitle ?? 'Orders')
@section('page-subtitle', $pageSubtitle ?? 'Filterable Shopify order intake and fulfillment queue.')

@section('page-actions')
    @include('admin.partials.channel-filter-action', [
        'action' => request()->url(),
        'selectId' => 'ordersChannel',
        'selectedChannelId' => $filters['channel_id'],
        'channelOptions' => $channelOptions,
        'hiddenFields' => [
            'search' => $filters['search'],
            'status' => $filters['status'],
            'payment_status' => $filters['payment_status'],
            'recovery_type' => $filters['recovery_type'],
            'shiprocket_push_status' => $filters['shiprocket_push_status'],
        ],
    ])
    {{-- <a href="{{ route('settings.integrations') }}" class="btn btn-outline-primary">
        <i class="ti ti-plug-connected me-1"></i>Integration Settings
    </a> --}}
@endsection

@section('content')
    @php
        $shiprocketPushSegments = ['confirmed-orders', 'abandoned-orders', 'cod-orders'];
        $showShiprocketPushTabs = in_array(($segment ?? null), $shiprocketPushSegments, true);
        $showCheckoutStage = in_array(($segment ?? null), ['abandoned-orders', 'abandoned-only'], true);
    @endphp

    {{-- <div class="row">
        <x-admin.stat-card label="Orders" :value="$stats['total_orders']" icon="ti ti-shopping-cart" color="primary" />
        <x-admin.stat-card label="Paid" :value="$stats['paid_orders']" icon="ti ti-credit-card" color="success" />
        <x-admin.stat-card label="Payment Pending" :value="$stats['pending_payment']" icon="ti ti-clock" color="warning" />
        <x-admin.stat-card label="Verification" :value="$stats['verification_pending']" icon="ti ti-shield-check" color="info" />
        @if (($segment ?? null) === 'abandoned-orders')
            <x-admin.stat-card label="Recovery Orders" :value="$stats['recovery_orders']" icon="ti ti-shopping-cart-x" color="danger" />
        @endif
    </div> --}}

    @if (($segment ?? null) === 'abandoned-orders')
        <div class="card mb-3">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h6 class="mb-1">Filter by order type</h6>
                </div>
                <div class="btn-group" role="group" aria-label="Recovery type filters">
                    @php
                        $recoveryBaseParams = array_filter([
                            'search' => $filters['search'],
                            'status' => $filters['status'],
                            'payment_status' => $filters['payment_status'],
                            'channel_id' => $filters['channel_id'],
                            'shiprocket_push_status' => $filters['shiprocket_push_status'],
                        ], fn ($value) => $value !== '');
                    @endphp
                    <a href="{{ route('sales.abandoned-orders', $recoveryBaseParams) }}" class="btn {{ $filters['recovery_type'] === '' ? 'btn-primary' : 'btn-outline-primary' }}">
                        <i class="ti ti-list me-1"></i>All
                    </a>
                    <a href="{{ route('sales.abandoned-orders', $recoveryBaseParams + ['recovery_type' => 'abandoned']) }}" class="btn {{ $filters['recovery_type'] === 'abandoned' ? 'btn-danger' : 'btn-outline-danger' }}">
                        <i class="ti ti-shopping-cart-x me-1"></i>Abandoned
                    </a>
                    <a href="{{ route('sales.abandoned-orders', $recoveryBaseParams + ['recovery_type' => 'cod']) }}" class="btn {{ $filters['recovery_type'] === 'cod' ? 'btn-warning' : 'btn-outline-warning' }}">
                        <i class="ti ti-cash me-1"></i>COD
                    </a>
                </div>
            </div>
        </div>
    @endif

    @if ($showShiprocketPushTabs)
        <div class="card mb-3">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h6 class="mb-1">Shiprocket push status</h6>
                </div>
                @php
                    $pushTabParams = array_filter([
                        'search' => $filters['search'],
                        'status' => $filters['status'],
                        'payment_status' => $filters['payment_status'],
                        'recovery_type' => $filters['recovery_type'],
                        'channel_id' => $filters['channel_id'],
                    ], fn ($value) => $value !== '');
                @endphp
                <div class="btn-group" role="group" aria-label="Shiprocket push status filters">
                    <a href="{{ request()->url() }}{{ $pushTabParams === [] ? '' : '?'.http_build_query($pushTabParams) }}" class="btn {{ $filters['shiprocket_push_status'] === '' ? 'btn-success' : 'btn-outline-success' }}">
                        <i class="ti ti-list me-1"></i>All
                    </a>
                    <a href="{{ request()->url() }}?{{ http_build_query($pushTabParams + ['shiprocket_push_status' => 'not_pushed']) }}" class="btn {{ $filters['shiprocket_push_status'] === 'not_pushed' ? 'btn-success' : 'btn-outline-success' }}">
                        <i class="ti ti-clock me-1"></i>Not Pushed
                    </a>
                    <a href="{{ request()->url() }}?{{ http_build_query($pushTabParams + ['shiprocket_push_status' => 'pushed']) }}" class="btn {{ $filters['shiprocket_push_status'] === 'pushed' ? 'btn-success' : 'btn-outline-success' }}">
                        <i class="ti ti-truck-delivery me-1"></i>Pushed
                    </a>
                </div>
            </div>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ request()->url() }}" id="ordersTableFilters" class="row g-2 align-items-end">
                @if (($segment ?? null) === 'abandoned-orders' && $filters['recovery_type'] !== '')
                    <input type="hidden" name="recovery_type" value="{{ $filters['recovery_type'] }}">
                @endif
                @if ($filters['channel_id'] !== '')
                    <input type="hidden" name="channel_id" value="{{ $filters['channel_id'] }}">
                @endif
                @if ($showShiprocketPushTabs && $filters['shiprocket_push_status'] !== '')
                    <input type="hidden" name="shiprocket_push_status" value="{{ $filters['shiprocket_push_status'] }}">
                @endif
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Order, Shopify ID, customer, phone">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Order Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        @foreach ($statusOptions as $status)
                            <option value="{{ $status['value'] }}" @selected($filters['status'] === $status['value'])>{{ $status['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Payment</label>
                    <select name="payment_status" class="form-select">
                        <option value="">All Payment</option>
                        @foreach ($paymentStatusOptions as $paymentStatus)
                            <option value="{{ $paymentStatus['value'] }}" @selected($filters['payment_status'] === $paymentStatus['value'])>{{ $paymentStatus['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-search me-1"></i>Search
                    </button>
                    <a href="{{ request()->url() }}" class="btn btn-light">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable align-middle" data-yajra-url="{{ $dataTableUrl }}" data-yajra-filter-form="#ordersTableFilters" data-dt-order-column="{{ $showCheckoutStage ? 9 : 8 }}" data-dt-order-direction="desc">
                    <thead class="thead-light">
                        <tr>
                            <th data-column="DT_RowIndex" data-orderable="false" data-searchable="false" style="width: 70px;">S.No</th>
                            <th data-column="order_summary" data-name="order_number">Order</th>
                            <th data-column="customer_summary" data-orderable="false">Customer</th>
                            @if ($showCheckoutStage)
                                <th data-column="checkout_stage" data-orderable="false" data-searchable="false">Checkout Stage</th>
                            @endif
                            <th data-column="status_badge" data-name="status">Status</th>
                            <th data-column="payment_badge" data-name="payment_status">Payment</th>
                            <th data-column="shipment_summary" data-orderable="false">Shipment</th>
                            <th data-column="assigned_summary" data-name="assigned_to">Assigned</th>
                            <th data-column="total_summary" data-name="grand_total">Total</th>
                            <th data-column="ordered_summary" data-name="ordered_at">Ordered</th>
                            <th data-column="actions" data-orderable="false" data-searchable="false" class="text-end no-sort" style="width: 210px;">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="partialPaymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" id="partialPaymentForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Send Partial Payment Link</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Partial Amount</label>
                            <input type="number" name="amount" id="partialPaymentAmount" class="form-control" min="1" step="0.01" required>
                            <div class="form-text" id="partialPaymentTotal"></div>
                        </div>
                        <div>
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" class="form-control" rows="3" placeholder="Partial payment link request details."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Generate & Send Link</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="rejectOrderModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" id="rejectOrderForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Rejected by Customer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="4" required placeholder="Reason shared by customer."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Reject Order</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="payuRefundModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" id="payuRefundForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title text-danger">Confirm PayU Refund</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger">
                            This will request a real PayU refund. Confirm the order, amount, and customer details before continuing.
                        </div>
                        <input type="hidden" name="amount" id="payuRefundAmount">
                        <div class="mb-3">
                            <label class="form-label">Refund Amount</label>
                            <input type="text" id="payuRefundAmountLabel" class="form-control" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Type Confirmation</label>
                            <input type="text" name="confirmation" id="payuRefundConfirmation" class="form-control" required autocomplete="off">
                            <div class="form-text">Type exactly: <code id="payuRefundExpected"></code></div>
                        </div>
                        <div>
                            <label class="form-label">Reason / Finance Note</label>
                            <textarea name="remarks" class="form-control" rows="3" required placeholder="Why this PayU refund is being issued."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="payuRefundSubmit" class="btn btn-danger" disabled>Request PayU Refund</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('click', function (event) {
            const partialButton = event.target.closest('.js-order-partial-payment');
            const rejectButton = event.target.closest('.js-order-reject');
            const refundButton = event.target.closest('.js-order-payu-refund');

            if (partialButton) {
                const form = document.getElementById('partialPaymentForm');
                const amount = document.getElementById('partialPaymentAmount');
                form.action = partialButton.dataset.actionUrl;
                amount.max = Math.max(1, Number.parseFloat(partialButton.dataset.orderTotal || '1') - 0.01).toFixed(2);
                amount.value = '';
                document.getElementById('partialPaymentTotal').textContent = 'Order total: ' + partialButton.dataset.orderTotalLabel;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('partialPaymentModal')).show();
            }

            if (rejectButton) {
                const form = document.getElementById('rejectOrderForm');
                form.action = rejectButton.dataset.actionUrl;
                form.querySelector('textarea[name="remarks"]').value = '';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectOrderModal')).show();
            }

            if (refundButton) {
                const form = document.getElementById('payuRefundForm');
                const confirmation = document.getElementById('payuRefundConfirmation');
                const submit = document.getElementById('payuRefundSubmit');
                form.action = refundButton.dataset.actionUrl;
                form.dataset.expectedConfirmation = refundButton.dataset.confirmation;
                form.querySelector('textarea[name="remarks"]').value = 'Refund due after order revision for ' + refundButton.dataset.orderNumber + '.';
                document.getElementById('payuRefundAmount').value = refundButton.dataset.refundAmount;
                document.getElementById('payuRefundAmountLabel').value = refundButton.dataset.refundLabel;
                document.getElementById('payuRefundExpected').textContent = refundButton.dataset.confirmation;
                confirmation.value = '';
                submit.disabled = true;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('payuRefundModal')).show();
            }
        });

        document.getElementById('payuRefundConfirmation')?.addEventListener('input', function () {
            const form = document.getElementById('payuRefundForm');
            document.getElementById('payuRefundSubmit').disabled = this.value.trim() !== form.dataset.expectedConfirmation;
        });
    </script>
@endsection
