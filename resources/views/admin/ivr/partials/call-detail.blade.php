<div class="ivr-detail-modal">
    @php $id = $call->id ?? uniqid('call'); @endphp

    <ul class="nav nav-tabs" id="ivrCallTabs-{{ $id }}" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="call-tab-{{ $id }}" data-bs-toggle="tab" data-bs-target="#call-pane-{{ $id }}" type="button" role="tab" aria-controls="call-pane-{{ $id }}" aria-selected="true">Call</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="order-tab-{{ $id }}" data-bs-toggle="tab" data-bs-target="#order-pane-{{ $id }}" type="button" role="tab" aria-controls="order-pane-{{ $id }}" aria-selected="false">Order</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="shipment-tab-{{ $id }}" data-bs-toggle="tab" data-bs-target="#shipment-pane-{{ $id }}" type="button" role="tab" aria-controls="shipment-pane-{{ $id }}" aria-selected="false">Shipment</button>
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
            <div class="card border-0">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-7">
                            <h5 class="mb-2">Call <small class="text-muted">Details</small></h5>
                            <div class="mb-3 d-flex align-items-start">
                                <div class="me-4">
                                    <div class="fw-semibold">Ref</div>
                                    <div class="text-muted small">
                                        <span id="call-ref-{{ $id }}">{{ $call->call_reference ?: '-' }}</span>
                                        @if($call->call_reference)
                                            <button class="btn btn-outline-secondary btn-sm ms-2 copy-btn" data-target="#call-ref-{{ $id }}" title="Copy">Copy</button>
                                        @endif
                                    </div>
                                </div>
                                <div class="me-4">
                                    <div class="fw-semibold">Status</div>
                                    @php
                                        $status = strtoupper($call->status ?: 'received');
                                        $badgeClass = match(strtolower($status)) {
                                            'answered' => 'bg-success',
                                            'missed' => 'bg-danger',
                                            'failed' => 'bg-warning text-dark',
                                            default => 'bg-secondary'
                                        };
                                    @endphp
                                    <div class="mt-1"><span class="badge {{ $badgeClass }}">{{ $status }}</span></div>
                                </div>
                                <div>
                                    <div class="fw-semibold">Timing</div>
                                    <div class="text-muted small">
                                        <div>Start: {{ $call->started_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                        <div>End: {{ $call->ended_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                        <div>Duration: {{ $call->duration_seconds ? $call->duration_seconds.'s' : '-' }}</div>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="fw-semibold">Recording</div>
                                @if ($call->recording_file)
                                    <div class="mt-2">
                                        <audio controls preload="none" style="width:100%; max-width:420px;" id="call-audio-{{ $id }}">
                                            <source src="{{ $call->recording_file }}">
                                            Your browser does not support the audio element.
                                        </audio>
                                        <div class="mt-2">
                                            <a href="{{ $call->recording_file }}" target="_blank" class="btn btn-sm btn-outline-primary">Open in new tab</a>
                                            <a href="{{ $call->recording_file }}" download class="btn btn-sm btn-outline-secondary ms-2">Download</a>
                                        </div>
                                    </div>
                                @else
                                    <div class="text-muted small">-</div>
                                @endif
                            </div>

                            <hr>

                            <h6 class="mb-2">Actions & Timeline</h6>
                            @if ($call->actions->isEmpty())
                                <div class="text-muted small">No actions recorded for this call.</div>
                            @else
                                <ul class="list-group mb-3">
                                    @foreach ($call->actions as $action)
                                        <li class="list-group-item">
                                            <div class="d-flex justify-content-between">
                                                <div>
                                                    <strong>{{ ucfirst(str_replace('_', ' ', $action->action)) }}</strong>
                                                    <div class="text-muted small">By: {{ $action->user?->name ?? 'System' }} &middot; {{ $action->created_at?->format('d M Y, h:i A') }}</div>
                                                    @if ($action->remarks)
                                                        <div class="mt-1">{{ $action->remarks }}</div>
                                                    @endif
                                                </div>
                                                <div class="text-end small text-muted">
                                                    @if ($action->amount)
                                                        Rs. {{ number_format($action->amount, 2) }}
                                                    @endif
                                                </div>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        <div class="col-md-5">
                            <h6 class="mb-2">Assignment</h6>
                            <div class="small text-muted mb-3">
                                <div><strong>Assigned to:</strong> <span id="call-assignee-{{ $id }}">{{ $call->assignee?->name ?? 'Unassigned' }}</span>
                                    @if($call->assignee)
                                        <button class="btn btn-outline-secondary btn-sm ms-2 copy-btn" data-target="#call-assignee-{{ $id }}">Copy</button>
                                    @endif
                                </div>
                                <div class="mt-2"><strong>Executive No:</strong> <span id="call-exeno-{{ $id }}">{{ $call->executive_number ?: '-' }}</span>
                                    @if($call->executive_number)
                                        <button class="btn btn-outline-secondary btn-sm ms-2 copy-btn" data-target="#call-exeno-{{ $id }}">Copy</button>
                                    @endif
                                </div>
                                <div class="mt-2"><strong>Virtual No:</strong> <span id="call-vmn-{{ $id }}">{{ $call->virtual_number ?: '-' }}</span>
                                    @if($call->virtual_number)
                                        <button class="btn btn-outline-secondary btn-sm ms-2 copy-btn" data-target="#call-vmn-{{ $id }}">Copy</button>
                                    @endif
                                </div>
                                <div class="mt-2"><strong>Assigned At:</strong> {{ $call->assigned_at?->format('d M Y, h:i A') ?: '-' }}</div>
                                <div class="mt-2"><strong>Handled At:</strong> {{ $call->handled_at?->format('d M Y, h:i A') ?: '-' }}</div>
                            </div>

                            <div class="mt-4">
                                <a href="{{ route('ivr.call.detail', ['ivrCall' => $call->id]) }}" class="btn btn-sm btn-outline-info">Open Full Page</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="order-pane-{{ $id }}" role="tabpanel" aria-labelledby="order-tab-{{ $id }}">
            <div class="card border-0">
                <div class="card-body">
                    @if ($call->order)
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <div class="small text-muted">Order</div>
                                <div class="fw-semibold">{{ $call->order->order_number }}</div>
                                <div class="text-muted small">Rs. {{ number_format($call->order->grand_total, 2) }}</div>
                            </div>
                            <div>
                                <div class="small text-muted">Payment</div>
                                @php
                                    $ps = $call->order->payment_status ?? 'pending';
                                    $psText = $ps instanceof \BackedEnum ? $ps->value : (string) $ps;
                                @endphp
                                <div class="fw-semibold">{{ ucfirst($psText) }}</div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <strong>Items</strong>
                            <ul class="list-unstyled mt-2">
                                @foreach($call->order->items as $item)
                                    @php
                                        $displayPrice = app(\App\Services\OrderItemPriceDisplayService::class)->forItem($item, $call->order);
                                    @endphp
                                    <li class="mb-1">{{ $item->name }} &times; {{ $item->quantity }} - <span class="text-muted">Rs. {{ number_format($displayPrice['total'], 2) }}</span></li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="mb-3">
                            <strong>Shipping Address</strong>
                            @if($call->order->shippingAddress)
                                <div class="small text-muted mt-1">
                                    {{ $call->order->shippingAddress->address1 }}{{ $call->order->shippingAddress->address2 ? ', '.$call->order->shippingAddress->address2 : '' }}<br>
                                    {{ $call->order->shippingAddress->city }}, {{ $call->order->shippingAddress->state }} {{ $call->order->shippingAddress->pincode }}
                                </div>
                            @else
                                <div class="text-muted small">-</div>
                            @endif
                        </div>
                    @else
                        <div class="text-muted small">No order linked to this call.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="shipment-pane-{{ $id }}" role="tabpanel" aria-labelledby="shipment-tab-{{ $id }}">
            <div class="card border-0">
                <div class="card-body">
                    @php $shipment = $call->order?->shipment; @endphp
                    @if ($shipment)
                        <div class="d-flex justify-content-between mb-2">
                            <div>
                                <div class="small text-muted">AWB</div>
                                <div class="fw-semibold" id="shipment-awb-{{ $id }}">{{ $shipment->awb_code ?: '-' }}</div>
                            </div>
                            <div>
                                <div class="small text-muted">Courier</div>
                                <div class="fw-semibold">{{ $shipment->courier_name ?: '-' }}</div>
                            </div>
                            <div>
                                <div class="small text-muted">Status</div>
                                <div class="fw-semibold">{{ $shipment->current_status ?? 'Not created' }}</div>
                            </div>
                        </div>

                        <div class="mb-2">
                            <strong>Tracking events</strong>
                            @if($shipment->trackingEvents->isEmpty())
                                <div class="text-muted small mt-2">No tracking events found.</div>
                            @else
                                <ul class="list-group mt-2">
                                    @foreach($shipment->trackingEvents as $event)
                                        <li class="list-group-item small">
                                            <div class="d-flex justify-content-between">
                                                <div>
                                                    <strong>{{ $event->status_label ?? $event->status ?? 'Update' }}</strong>
                                                    <div class="text-muted">{{ $event->description ?? '' }}</div>
                                                </div>
                                                <div class="text-muted small">{{ $event->event_time?->format('d M Y, h:i A') }}</div>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @else
                        <div class="text-muted small">No shipment associated with this order.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="history-pane-{{ $id }}" role="tabpanel" aria-labelledby="history-tab-{{ $id }}">
            <div class="card border-0">
                <div class="card-body">
                    <h6 class="mb-3">Call History <small class="text-muted">— all calls from this customer</small></h6>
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
