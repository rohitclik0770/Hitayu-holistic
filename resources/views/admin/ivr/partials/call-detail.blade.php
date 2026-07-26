<div class="ivr-detail-modal">
    @php
        $id = $call->id ?? uniqid('call');
        $customerOrders = $call->customer?->orders?->sortByDesc(fn ($order) => $order->ordered_at)->values() ?? collect([$call->order])->filter()->values();
        $customerShipments = $customerOrders->map(fn ($order) => $order->shipment)->filter()->values();
        $totalOrderValue = (float) $customerOrders->sum('grand_total');
        $totalPaidValue = (float) $customerOrders->sum(fn ($order) => $order->payments->sum('amount'));
        $latestOrder = $customerOrders->first();
    @endphp

    <style>
        .ivr-detail-modal {
            color: #0f172a;
        }

        .ivr-detail-modal .ivr-detail-panel {
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.06);
        }

        .ivr-detail-modal .ivr-call-hero {
            border: 1px solid rgba(22, 163, 74, 0.14);
            border-radius: 12px;
            background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 58%, #eef6ff 100%);
            padding: 16px;
        }

        .ivr-detail-modal .ivr-call-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #16a34a;
            background: #dcfce7;
            flex: 0 0 auto;
        }

        .ivr-detail-modal .ivr-copy-btn {
            border-color: #dbeafe;
            color: #075985;
            background: #f8fbff;
        }

        .ivr-detail-modal .ivr-copy-btn:hover {
            color: #ffffff;
            background: #0ea5e9;
            border-color: #0ea5e9;
        }

        .ivr-detail-modal .ivr-metric-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            margin-top: 14px;
        }

        .ivr-detail-modal .ivr-metric {
            min-width: 0;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.82);
            padding: 12px;
        }

        .ivr-detail-modal .ivr-metric-label,
        .ivr-detail-modal .ivr-info-label {
            color: #64748b;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .02em;
            text-transform: uppercase;
        }

        .ivr-detail-modal .ivr-metric-value {
            margin-top: 4px;
            color: #0f172a;
            font-size: 16px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .ivr-detail-modal .ivr-section-card {
            border: 1px solid rgba(15, 23, 42, 0.07);
            border-radius: 12px;
            background: #ffffff;
            padding: 16px;
        }

        .ivr-detail-modal .ivr-section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 12px;
        }

        .ivr-detail-modal .ivr-info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .ivr-detail-modal .ivr-info-tile {
            min-width: 0;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 10px;
            background: #f8fafc;
            padding: 11px 12px;
        }

        .ivr-detail-modal .ivr-info-value {
            margin-top: 4px;
            color: #0f172a;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .ivr-detail-modal .ivr-recording-box {
            border: 1px dashed rgba(14, 165, 233, 0.28);
            border-radius: 12px;
            background: #f8fbff;
            padding: 12px;
        }

        .ivr-detail-modal .ivr-timeline {
            position: relative;
            display: grid;
            gap: 12px;
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .ivr-detail-modal .ivr-timeline-item {
            position: relative;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-left: 4px solid #16a34a;
            border-radius: 12px;
            background: #ffffff;
            padding: 14px 14px 14px 16px;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.04);
        }

        .ivr-detail-modal .ivr-empty-state {
            border: 1px dashed rgba(100, 116, 139, 0.26);
            border-radius: 12px;
            background: #f8fafc;
            padding: 22px;
            text-align: center;
        }

        .ivr-detail-modal .ivr-payment-link-card {
            margin-top: 10px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #f8fafc;
            padding: 10px;
        }

        .ivr-detail-modal .ivr-payment-summary {
            display: grid;
            grid-template-columns: minmax(130px, 1fr) minmax(110px, auto) minmax(120px, auto) auto;
            gap: 8px;
            align-items: center;
        }

        .ivr-detail-modal .ivr-payment-summary strong,
        .ivr-detail-modal .ivr-payment-summary span,
        .ivr-detail-modal .ivr-payment-summary a {
            overflow-wrap: anywhere;
        }

        .ivr-detail-modal .ivr-payment-summary a {
            color: #16a34a;
            font-weight: 900;
            text-decoration: none;
        }

        .ivr-detail-modal .ivr-payment-summary a:hover {
            color: #15803d;
            text-decoration: underline;
        }

        .ivr-detail-modal .ivr-payment-details {
            margin-top: 10px;
        }

        .ivr-detail-modal .ivr-payment-details summary {
            width: max-content;
            cursor: pointer;
            color: #16a34a;
            font-size: 12px;
            font-weight: 800;
        }

        .ivr-detail-modal .ivr-payment-link-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
            margin-top: 8px;
        }

        .ivr-detail-modal .ivr-payment-link-field {
            min-width: 0;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 8px;
            background: #fff;
            padding: 7px 9px;
        }

        .ivr-detail-modal .ivr-payment-link-label {
            display: block;
            color: #64748b;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .ivr-detail-modal .ivr-payment-link-value {
            display: block;
            margin-top: 3px;
            color: #0f172a;
            font-size: 12px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        @media (max-width: 991.98px) {
            .ivr-detail-modal .ivr-metric-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .ivr-detail-modal .ivr-payment-summary,
            .ivr-detail-modal .ivr-payment-link-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 575.98px) {
            .ivr-detail-modal .ivr-metric-grid,
            .ivr-detail-modal .ivr-info-grid,
            .ivr-detail-modal .ivr-payment-summary,
            .ivr-detail-modal .ivr-payment-link-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <ul class="nav nav-tabs" id="ivrCallTabs-{{ $id }}" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="call-tab-{{ $id }}" data-bs-toggle="tab" data-bs-target="#call-pane-{{ $id }}" type="button" role="tab" aria-controls="call-pane-{{ $id }}" aria-selected="true">Call</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="order-tab-{{ $id }}" data-bs-toggle="tab" data-bs-target="#order-pane-{{ $id }}" type="button" role="tab" aria-controls="order-pane-{{ $id }}" aria-selected="false">
                Orders
                @if($customerOrders->isNotEmpty())
                    <span class="badge bg-secondary ms-1">{{ $customerOrders->count() }}</span>
                @endif
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="shipment-tab-{{ $id }}" data-bs-toggle="tab" data-bs-target="#shipment-pane-{{ $id }}" type="button" role="tab" aria-controls="shipment-pane-{{ $id }}" aria-selected="false">
                Shipments
                @if($customerShipments->isNotEmpty())
                    <span class="badge bg-secondary ms-1">{{ $customerShipments->count() }}</span>
                @endif
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="history-tab-{{ $id }}" data-bs-toggle="tab" data-bs-target="#history-pane-{{ $id }}" type="button" role="tab" aria-controls="history-pane-{{ $id }}" aria-selected="false">
                History
                @php $history = $callHistory ?? collect(); @endphp
                @if($history->isNotEmpty())
                    <span class="badge bg-secondary ms-1">{{ $history->count() }}</span>
                @endif
            </button>
        </li>
    </ul>

    <div class="tab-content p-3" id="ivrCallTabsContent-{{ $id }}">
        <div class="tab-pane fade show active" id="call-pane-{{ $id }}" role="tabpanel" aria-labelledby="call-tab-{{ $id }}">
            <div class="card border-0 ivr-detail-panel">
                <div class="card-body">
                    @php
                        $status = strtoupper($call->status ?: 'received');
                        $statusText = str($status)->replace('_', ' ')->title();
                        $badgeClass = match(strtolower($status)) {
                            'answered' => 'bg-success',
                            'missed' => 'bg-danger',
                            'failed' => 'bg-warning text-dark',
                            default => 'bg-secondary'
                        };
                    @endphp
                    <div class="ivr-call-hero mb-3">
                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                            <div class="d-flex align-items-start gap-3">
                                <span class="ivr-call-icon"><i class="ti ti-phone-call fs-22"></i></span>
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <h5 class="mb-0">Call Details</h5>
                                        <span class="badge {{ $badgeClass }}">{{ $statusText }}</span>
                                    </div>
                                    <div class="text-muted small mt-1">
                                        Ref:
                                        <span class="fw-semibold text-dark" id="call-ref-{{ $id }}">{{ $call->call_reference ?: 'CALL-'.$id }}</span>
                                        @if($call->call_reference)
                                            <button class="btn btn-sm ivr-copy-btn ms-2 copy-btn" data-target="#call-ref-{{ $id }}" title="Copy">Copy</button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <a href="{{ route('ivr.call.detail', ['ivrCall' => $call->id]) }}" class="btn btn-sm btn-outline-success">
                                <i class="ti ti-external-link me-1"></i>Open Full Page
                            </a>
                        </div>

                        <div class="ivr-metric-grid">
                            <div class="ivr-metric">
                                <div class="ivr-metric-label">Orders</div>
                                <div class="ivr-metric-value">{{ $customerOrders->count() }}</div>
                            </div>
                            <div class="ivr-metric">
                                <div class="ivr-metric-label">Shipments</div>
                                <div class="ivr-metric-value">{{ $customerShipments->count() }}</div>
                            </div>
                            <div class="ivr-metric">
                                <div class="ivr-metric-label">Order Value</div>
                                <div class="ivr-metric-value">Rs. {{ number_format($totalOrderValue, 2) }}</div>
                            </div>
                            <div class="ivr-metric">
                                <div class="ivr-metric-label">Paid Value</div>
                                <div class="ivr-metric-value">Rs. {{ number_format($totalPaidValue, 2) }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 align-items-start">
                        <div class="col-12">
                            <div class="ivr-section-card mb-3">
                                <div class="ivr-section-heading">
                                    <div>
                                        <h6 class="mb-1">Communication</h6>
                                        <div class="text-muted small">Call timing and recording information.</div>
                                    </div>
                                </div>
                                <div class="ivr-info-grid">
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Start</div>
                                        <div class="ivr-info-value">{{ $call->started_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">End</div>
                                        <div class="ivr-info-value">{{ $call->ended_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Duration</div>
                                        <div class="ivr-info-value">{{ $call->duration_seconds ? $call->duration_seconds.'s' : '-' }}</div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Latest Order</div>
                                        <div class="ivr-info-value">{{ $latestOrder?->order_number ?? '-' }}</div>
                                    </div>
                                </div>
                            </div>

                            <div class="ivr-section-card mb-3">
                                <div class="ivr-section-heading">
                                    <div>
                                        <h6 class="mb-1">Recording</h6>
                                        <div class="text-muted small">Audio proof and quick access actions.</div>
                                    </div>
                                </div>
                                @if ($call->recording_file)
                                    <div class="ivr-recording-box">
                                        <audio controls preload="none" class="w-100" id="call-audio-{{ $id }}">
                                            <source src="{{ $call->recording_file }}">
                                            Your browser does not support the audio element.
                                        </audio>
                                        <div class="mt-2 d-flex flex-wrap gap-2">
                                            <a href="{{ $call->recording_file }}" target="_blank" class="btn btn-sm btn-outline-primary"><i class="ti ti-external-link me-1"></i>Open in new tab</a>
                                            <a href="{{ $call->recording_file }}" download class="btn btn-sm btn-outline-secondary"><i class="ti ti-download me-1"></i>Download</a>
                                        </div>
                                    </div>
                                @else
                                    <div class="ivr-empty-state">
                                        <div class="fw-semibold">No recording available</div>
                                        <div class="text-muted small">Recording will appear here once the call audio is available.</div>
                                    </div>
                                @endif
                            </div>

                        </div>

                        <div class="col-12">
                            <div class="ivr-section-card">
                                <div class="ivr-section-heading">
                                    <div>
                                        <h6 class="mb-1">Assignment</h6>
                                        <div class="text-muted small">Executive ownership and routing details.</div>
                                    </div>
                                </div>

                                <div class="ivr-info-grid">
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Assigned To</div>
                                        <div class="ivr-info-value">
                                            <span id="call-assignee-{{ $id }}">{{ $call->assignee?->name ?? 'Unassigned' }}</span>
                                            @if($call->assignee)
                                                <button class="btn btn-sm ivr-copy-btn mt-2 copy-btn" data-target="#call-assignee-{{ $id }}">Copy</button>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Executive No.</div>
                                        <div class="ivr-info-value">
                                            <span id="call-exeno-{{ $id }}">{{ $call->executive_number ?: '-' }}</span>
                                            @if($call->executive_number)
                                                <button class="btn btn-sm ivr-copy-btn mt-2 copy-btn" data-target="#call-exeno-{{ $id }}">Copy</button>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Virtual No.</div>
                                        <div class="ivr-info-value">
                                            <span id="call-vmn-{{ $id }}">{{ $call->virtual_number ?: '-' }}</span>
                                            @if($call->virtual_number)
                                                <button class="btn btn-sm ivr-copy-btn mt-2 copy-btn" data-target="#call-vmn-{{ $id }}">Copy</button>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Assigned At</div>
                                        <div class="ivr-info-value">{{ $call->assigned_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Handled At</div>
                                        <div class="ivr-info-value">{{ $call->handled_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                    </div>
                                    <div class="ivr-info-tile">
                                        <div class="ivr-info-label">Customer History</div>
                                        <div class="ivr-info-value">{{ ($callHistory ?? collect())->count() }} call{{ ($callHistory ?? collect())->count() === 1 ? '' : 's' }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="ivr-section-heading">
                                <div>
                                    <h6 class="mb-1">Actions & Timeline</h6>
                                    <div class="text-muted small">Compact view of payment links, remarks, and call outcomes.</div>
                                </div>
                                <span class="badge bg-light text-dark border">{{ $call->actions->count() }} action{{ $call->actions->count() === 1 ? '' : 's' }}</span>
                            </div>
                            @if ($call->actions->isEmpty())
                                <div class="ivr-empty-state">
                                    <div class="fw-semibold">No actions recorded</div>
                                    <div class="text-muted small">Saved call outcomes will be shown here.</div>
                                </div>
                            @else
                                <ul class="ivr-timeline mb-3">
                                    @foreach ($call->actions as $action)
                                        @php
                                            $paymentLink = $action->paymentLink;
                                            $linkedPayment = null;
                                            if ($paymentLink && $call->order) {
                                                $linkedPayment = $call->order->payments
                                                    ->first(fn ($payment) => (string) $payment->provider_order_id !== '' && (string) $payment->provider_order_id === (string) $paymentLink->link_id);
                                            }
                                            $linkStatusClass = $paymentLink?->statusClass() ?? 'secondary';
                                            $linkStatusLabel = $paymentLink?->statusLabel() ?? null;
                                            $canOpenPaymentLink = $paymentLink?->canOpenForPayment() ?? false;
                                            $paymentLinkOrderId = $paymentLink?->order_id ?: $call->order?->id;
                                            $paymentStatusText = $linkedPayment
                                                ? str($linkedPayment->status instanceof \BackedEnum ? $linkedPayment->status->value : (string) $linkedPayment->status)->replace('_', ' ')->title()
                                                : $paymentLink?->statusLabel();
                                            $isCodAction = $action->action === 'pay_later';
                                            $actionTitle = $isCodAction ? 'Pay Later (COD)' : str($action->action)->replace('_', ' ')->title();
                                        @endphp
                                        <li class="ivr-timeline-item">
                                            <div class="d-flex justify-content-between gap-3 flex-wrap">
                                                <div>
                                                    <strong>{{ $actionTitle }}</strong>
                                                    @if ($isCodAction)
                                                        <span class="badge bg-warning text-dark ms-2">COD</span>
                                                    @endif
                                                    <div class="text-muted small">By {{ $action->user?->name ?? 'System' }} &middot; {{ $action->created_at?->format('d M Y, h:i A') }}</div>
                                                    @if ($action->remarks)
                                                        <div class="mt-1 text-dark small">{{ $action->remarks }}</div>
                                                    @endif
                                                </div>
                                                @if ($action->amount)
                                                    <span class="badge bg-light text-dark border align-self-start">Rs. {{ number_format($action->amount, 2) }}</span>
                                                @endif
                                            </div>

                                            @if ($paymentLink)
                                                <div class="ivr-payment-link-card">
                                                    <div class="ivr-payment-summary">
                                                        <div>
                                                            <span class="ivr-payment-link-label">PayU Txn / Link Ref</span>
                                                            @if ($canOpenPaymentLink)
                                                                <a href="{{ $paymentLink->url }}" target="_blank" rel="noopener" title="Open pending payment link">{{ $paymentLink->providerReference() }}</a>
                                                            @else
                                                                <strong>{{ $paymentLink->providerReference() }}</strong>
                                                            @endif
                                                        </div>
                                                        <div>
                                                            <span class="ivr-payment-link-label">Amount</span>
                                                            <strong>Rs. {{ number_format((float) $paymentLink->amount, 2) }}</strong>
                                                        </div>
                                                        <span class="badge bg-{{ $linkStatusClass }}">{{ $linkStatusLabel }}</span>
                                                        <div class="d-flex gap-2 justify-content-end flex-wrap">
                                                            @if ($canOpenPaymentLink)
                                                                <a href="{{ $paymentLink->url }}" target="_blank" class="btn btn-sm btn-outline-success">Open link</a>
                                                            @else
                                                                <button type="button" class="btn btn-sm btn-light" disabled>Closed</button>
                                                            @endif
                                                            @if (user_can('orders.verify') && $paymentLink->provider === 'payu' && filled($paymentLink->link_id) && $paymentLinkOrderId)
                                                                <form method="POST" action="{{ route('ivr.verify-payu-payment', ['order' => $paymentLinkOrderId]) }}">
                                                                    @csrf
                                                                    <input type="hidden" name="link_id" value="{{ $paymentLink->link_id }}">
                                                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                                                        <i class="ti ti-credit-card-check me-1"></i>Verify
                                                                    </button>
                                                                </form>
                                                            @endif
                                                        </div>
                                                    </div>

                                                    <details class="ivr-payment-details">
                                                        <summary>View transaction details</summary>
                                                        <div class="ivr-payment-link-grid">
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">Generated</span>
                                                                <span class="ivr-payment-link-value">{{ $paymentLink->created_at?->format('d M Y, h:i A') ?? '-' }}</span>
                                                            </div>
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">Expires</span>
                                                                <span class="ivr-payment-link-value">{{ $paymentLink->expires_at?->format('d M Y, h:i A') ?? '-' }}</span>
                                                            </div>
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">Provider</span>
                                                                <span class="ivr-payment-link-value">{{ str($paymentLink->provider)->upper() }}</span>
                                                            </div>
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">Payment Status</span>
                                                                <span class="ivr-payment-link-value">{{ $paymentStatusText ?: '-' }}</span>
                                                            </div>
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">mihpayid</span>
                                                                <span class="ivr-payment-link-value">{{ $linkedPayment?->mihpayid() ?: '-' }}</span>
                                                            </div>
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">Bank Ref No.</span>
                                                                <span class="ivr-payment-link-value">{{ $linkedPayment?->bankReferenceNumber() ?: '-' }}</span>
                                                            </div>
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">Paid At</span>
                                                                <span class="ivr-payment-link-value">{{ $linkedPayment?->paid_at?->format('d M Y, h:i A') ?? $paymentLink->paid_at?->format('d M Y, h:i A') ?? '-' }}</span>
                                                            </div>
                                                            <div class="ivr-payment-link-field">
                                                                <span class="ivr-payment-link-label">Tracking</span>
                                                                <span class="ivr-payment-link-value">{{ $linkedPayment?->trackingSummary() ?: '-' }}</span>
                                                            </div>
                                                        </div>
                                                    </details>
                                                </div>
                                            @elseif ($isCodAction)
                                                <div class="ivr-payment-link-card">
                                                    <div class="ivr-payment-summary">
                                                        <div>
                                                            <span class="ivr-payment-link-label">Payment Mode</span>
                                                            <strong>Cash on Delivery (COD)</strong>
                                                        </div>
                                                        <div>
                                                            <span class="ivr-payment-link-label">Collection Status</span>
                                                            <strong>Pending on Delivery</strong>
                                                        </div>
                                                        <span class="badge bg-warning text-dark">COD Order</span>
                                                        <span class="small text-muted text-end">No online payment link required.</span>
                                                    </div>
                                                </div>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="order-pane-{{ $id }}" role="tabpanel" aria-labelledby="order-tab-{{ $id }}">
            <div class="card border-0">
                <div class="card-body">
                    @if ($customerOrders->isNotEmpty())
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div>
                                <h6 class="mb-1">Customer Orders</h6>
                                <div class="text-muted small">All orders linked with this customer.</div>
                            </div>
                            <span class="badge bg-success">{{ $customerOrders->count() }} order{{ $customerOrders->count() === 1 ? '' : 's' }}</span>
                        </div>

                        <div class="row g-3">
                            @foreach($customerOrders as $customerOrder)
                                @php
                                    $orderStatus = $customerOrder->status instanceof \BackedEnum ? $customerOrder->status->value : (string) ($customerOrder->status ?: 'pending');
                                    $paymentStatus = $customerOrder->payment_status instanceof \BackedEnum ? $customerOrder->payment_status->value : (string) ($customerOrder->payment_status ?: 'pending');
                                    $paidAmount = (float) $customerOrder->payments->sum('amount');
                                    $balanceAmount = max(0, (float) $customerOrder->grand_total - $paidAmount);
                                    $isPartialPaidOrder = $paidAmount > 0 && $balanceAmount > 0;
                                    $address = $customerOrder->shippingAddress;
                                    $isCodOrder = data_get($customerOrder->raw_payload, 'payment_option') === 'cod'
                                        || data_get($customerOrder->raw_payload, 'payment_mode') === 'cod'
                                        || str_contains(strtolower((string) data_get($customerOrder->raw_payload, 'gateway')), 'cod');
                                    $paymentBadgeText = $isCodOrder && $paymentStatus === 'pending'
                                        ? 'COD Pending'
                                        : str($paymentStatus)->replace('_', ' ')->title();
                                @endphp
                                <div class="col-12">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                                            <div>
                                                <div class="fw-bold">{{ $customerOrder->order_number }}</div>
                                                <div class="text-muted small">{{ $customerOrder->ordered_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                            </div>
                                            <div class="text-end">
                                                <div class="badge bg-light text-dark border">Rs. {{ number_format((float) $customerOrder->grand_total, 2) }}</div>
                                                <div class="small text-muted mt-1">{{ str($orderStatus)->replace('_', ' ')->title() }}</div>
                                            </div>
                                        </div>

                                        <div class="d-flex flex-wrap gap-2 mt-2">
                                            <span class="badge {{ $isCodOrder ? 'bg-warning text-dark' : 'bg-primary-transparent text-primary' }}">Payment: {{ $paymentBadgeText }}</span>
                                            @if ($isCodOrder)
                                                <span class="badge bg-light text-dark border">Cash on Delivery</span>
                                            @endif
                                            <span class="badge bg-success-transparent text-success">Paid Rs. {{ number_format($paidAmount, 2) }}</span>
                                            @if ($isPartialPaidOrder)
                                                <span class="badge bg-warning text-dark">Balance COD Rs. {{ number_format($balanceAmount, 2) }}</span>
                                            @endif
                                            <span class="badge bg-secondary-transparent text-secondary">{{ $customerOrder->items->count() }} item{{ $customerOrder->items->count() === 1 ? '' : 's' }}</span>
                                        </div>

                                        <div class="table-responsive mt-3">
                                            <table class="table table-sm table-bordered mb-0">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Item</th>
                                                        <th>SKU</th>
                                                        <th class="text-center">Qty</th>
                                                        <th class="text-end">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse($customerOrder->items as $item)
                                                        @php
                                                            $displayPrice = app(\App\Services\OrderItemPriceDisplayService::class)->forItem($item, $customerOrder);
                                                        @endphp
                                                        <tr>
                                                            <td>{{ $item->name }}</td>
                                                            <td>{{ $item->sku ?: '-' }}</td>
                                                            <td class="text-center">{{ $item->quantity }}</td>
                                                            <td class="text-end">Rs. {{ number_format($displayPrice['total'], 2) }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="4" class="text-center text-muted">No products added.</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="mt-3 small">
                                            <strong>Shipping Address:</strong>
                                            @if($address)
                                                <span class="text-muted">
                                                    {{ $address->address1 }}{{ $address->address2 ? ', '.$address->address2 : '' }},
                                                    {{ $address->city }}, {{ $address->state }} {{ $address->pincode }}
                                                </span>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-muted small">No orders found for this customer.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="shipment-pane-{{ $id }}" role="tabpanel" aria-labelledby="shipment-tab-{{ $id }}">
            <div class="card border-0">
                <div class="card-body">
                    @if ($customerShipments->isNotEmpty())
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div>
                                <h6 class="mb-1">Customer Shipments</h6>
                                <div class="text-muted small">Shipments created for all customer orders.</div>
                            </div>
                            <span class="badge bg-info">{{ $customerShipments->count() }} shipment{{ $customerShipments->count() === 1 ? '' : 's' }}</span>
                        </div>

                        <div class="row g-3">
                            @foreach($customerShipments as $shipment)
                                @php
                                    $shipmentStatus = $shipment->current_status instanceof \BackedEnum ? $shipment->current_status->value : (string) ($shipment->current_status ?: 'not_created');
                                    $shipmentOrder = $customerOrders->firstWhere('id', $shipment->order_id);
                                @endphp
                                <div class="col-12">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                                            <div>
                                                <div class="fw-bold">{{ $shipmentOrder?->order_number ?? 'Order #'.$shipment->order_id }}</div>
                                                <div class="text-muted small">AWB: <span id="shipment-awb-{{ $id }}-{{ $shipment->id }}">{{ $shipment->awb_code ?: '-' }}</span></div>
                                            </div>
                                            <div class="text-end">
                                                <div class="badge bg-light text-dark border">{{ str($shipmentStatus)->replace('_', ' ')->title() }}</div>
                                                <div class="small text-muted mt-1">{{ $shipment->courier_name ?: 'Courier pending' }}</div>
                                            </div>
                                        </div>

                                        <div class="row g-2 mt-2 small">
                                            <div class="col-md-4"><strong>Pickup:</strong> <span class="text-muted">{{ $shipment->pickup_scheduled_at?->format('d M Y, h:i A') ?? '-' }}</span></div>
                                            <div class="col-md-4"><strong>Expected:</strong> <span class="text-muted">{{ $shipment->expected_delivery_date?->format('d M Y') ?? '-' }}</span></div>
                                            <div class="col-md-4"><strong>Delivered:</strong> <span class="text-muted">{{ $shipment->delivered_date?->format('d M Y') ?? '-' }}</span></div>
                                        </div>

                                        <div class="mt-3">
                                            <strong>Tracking events</strong>
                                            @if($shipment->trackingEvents->isEmpty())
                                                <div class="text-muted small mt-2">No tracking events found.</div>
                                            @else
                                                <ul class="list-group mt-2">
                                                    @foreach($shipment->trackingEvents->take(5) as $event)
                                                        <li class="list-group-item small">
                                                            <div class="d-flex justify-content-between gap-3">
                                                                <div>
                                                                    <strong>{{ $event->status_label ?? $event->status ?? 'Update' }}</strong>
                                                                    <div class="text-muted">{{ $event->description ?? $event->courier_remark ?? '' }}</div>
                                                                </div>
                                                                <div class="text-muted small text-end">{{ $event->event_time?->format('d M Y, h:i A') }}</div>
                                                            </div>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                                @if($shipment->trackingEvents->count() > 5)
                                                    <div class="text-muted small mt-2">Showing latest 5 of {{ $shipment->trackingEvents->count() }} tracking events.</div>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="border rounded-3 p-4 text-center bg-light">
                            <div class="fw-semibold">No shipment found</div>
                            <div class="text-muted small">No shipment has been created for this customer's orders yet.</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="history-pane-{{ $id }}" role="tabpanel" aria-labelledby="history-tab-{{ $id }}">
            <div class="card border-0">
                <div class="card-body">
                    <h6 class="mb-3">Call History <small class="text-muted">- all calls from this customer</small></h6>
                    @php $history = $callHistory ?? collect(); @endphp
                    @if($history->isEmpty())
                        <div class="text-muted small">No call history found for this customer number.</div>
                    @else
                        <ul class="list-group">
                            @foreach($history as $h)
                                @php
                                    $hStatus = strtoupper($h->status ?: 'received');
                                    $hBadge = match(strtolower($hStatus)) {
                                        'answered' => 'bg-success',
                                        'missed' => 'bg-danger',
                                        'failed' => 'bg-warning text-dark',
                                        default => 'bg-secondary'
                                    };
                                    $isCurrent = $h->id === $call->id;
                                @endphp
                                <li class="list-group-item {{ $isCurrent ? 'border-start border-3 border-success' : '' }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <strong>{{ $h->started_at?->format('d M Y, h:i A') ?: '-' }}</strong>
                                            @if($isCurrent)
                                                <span class="badge bg-success ms-1">Current</span>
                                            @endif
                                            <div class="text-muted small">
                                                Ref: {{ $h->call_reference ?: '-' }} &middot;
                                                Duration: {{ $h->duration_seconds ? $h->duration_seconds.'s' : '-' }} &middot;
                                                Executive: {{ $h->assignee?->name ?? 'Unassigned' }}
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge {{ $hBadge }}">{{ $hStatus }}</span>
                                            @if(! $isCurrent)
                                                <div class="mt-2">
                                                    <a href="{{ route('ivr.call.detail', ['ivrCall' => $h->id]) }}" class="btn btn-sm btn-outline-info history-call-link">View</a>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <script>
        (function(){
            function copyText(text){
                if(!navigator.clipboard) {
                    var ta = document.createElement('textarea');
                    ta.value = text; document.body.appendChild(ta); ta.select(); try{ document.execCommand('copy'); }catch(e){} ta.remove();
                    return;
                }
                navigator.clipboard.writeText(text).catch(function(){});
            }

            document.querySelectorAll('#ivrCallTabsContent-{{ $id }} .copy-btn').forEach(function(btn){
                btn.addEventListener('click', function(){
                    var target = btn.getAttribute('data-target');
                    var el = document.querySelector(target);
                    if(!el) return;
                    copyText(el.textContent.trim());
                    btn.classList.add('btn-success'); setTimeout(function(){ btn.classList.remove('btn-success'); }, 900);
                });
            });

            document.querySelectorAll('#ivrCallTabsContent-{{ $id }} .copy-raw-btn').forEach(function(btn){
                btn.addEventListener('click', function(){
                    var target = btn.getAttribute('data-target');
                    var el = document.querySelector(target);
                    if(!el) return;
                    copyText(el.textContent);
                    btn.classList.add('btn-success'); setTimeout(function(){ btn.classList.remove('btn-success'); }, 900);
                });
            });

            document.querySelectorAll('#ivrCallTabsContent-{{ $id }} .history-call-link').forEach(function(link){
                link.addEventListener('click', function(e){
                    var modalBody = document.getElementById('ivrCallModalBody');
                    if(!modalBody) return; // full page view: let the browser navigate normally
                    e.preventDefault();
                    var url = link.getAttribute('href');
                    modalBody.innerHTML = '<div class="text-center py-5">Loading call details…</div>';
                    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                        .then(function(res){ if(!res.ok) throw new Error('Failed'); return res.json(); })
                        .then(function(data){ modalBody.innerHTML = data.html || '<div class="text-muted small">No details available.</div>'; })
                        .catch(function(){ modalBody.innerHTML = '<div class="text-danger small">Unable to load details.</div>'; });
                });
            });
        })();
    </script>
</div>
