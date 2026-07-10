@extends('admin.layouts.app')

@section('page-title', $lead->lead_number)
@section('page-subtitle', ($lead->customer_name ?: $lead->customer?->name ?: 'Lead customer').' / '.($lead->source))

@section('page-actions')
    <a href="{{ route('leads.index') }}" class="btn btn-light">Back</a>
@endsection

@section('content')
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h5 class="mb-0">Lead Details</h5>
                    <span class="badge bg-primary-transparent text-primary">{{ $statuses[$lead->status] ?? str($lead->status)->replace('_', ' ')->title() }}</span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4"><strong>Customer:</strong><br>{{ $lead->customer_name ?: $lead->customer?->name ?: '-' }}</div>
                        <div class="col-md-4"><strong>Phone:</strong><br>{{ $lead->phone ?: '-' }}</div>
                        <div class="col-md-4"><strong>Email:</strong><br>{{ $lead->email ?: '-' }}</div>
                        <div class="col-md-4"><strong>Source:</strong><br>{{ \App\Models\Lead::SOURCES[$lead->source] ?? $lead->source }}</div>
                        <div class="col-md-4"><strong>Reference:</strong><br>{{ $lead->source_reference ?: '-' }}</div>
                        <div class="col-md-4"><strong>Assigned Staff:</strong><br>{{ $lead->assignee?->name ?? '-' }}</div>
                        <div class="col-md-4"><strong>Payment:</strong><br>{{ \App\Models\Lead::PAYMENT_STATUSES[$lead->payment_status] ?? $lead->payment_status }}</div>
                        <div class="col-md-4"><strong>Amount:</strong><br>Rs. {{ number_format($lead->amount, 2) }}</div>
                        <div class="col-md-4"><strong>Follow-up:</strong><br>{{ $lead->followup_at?->format('d M Y, h:i A') ?? '-' }}</div>
                    </div>
                </div>
            </div>

            @if (($lead->lead_type ?? 'inquiry') === 'product_buying')
                @php
                    $availableQty = (int) data_get($lead->productVariant?->meta, 'quantity_available', 0);
                    $isAvailable = $lead->product?->status === 'active' && $availableQty > 0;
                    $leadPriceDisplay = app(\App\Services\OrderItemPriceDisplayService::class)->forLead($lead);
                @endphp
                <div class="card">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <h5 class="mb-0">Product Buying Interest</h5>
                        <span class="badge bg-{{ $isAvailable ? 'success' : 'danger' }}">{{ $isAvailable ? 'Available' : 'Unavailable' }}</span>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-4"><strong>Product:</strong><br>{{ $lead->product?->name ?: $lead->product_name ?: '-' }}</div>
                            <div class="col-md-4"><strong>Variant:</strong><br>{{ $lead->productVariant?->name ?: 'Default variant' }}</div>
                            <div class="col-md-4"><strong>SKU:</strong><br>{{ $lead->sku ?: $lead->productVariant?->sku ?: '-' }}</div>
                            <div class="col-md-4"><strong>Availability:</strong><br>{{ $isAvailable ? $availableQty.' available' : 'Unavailable' }}</div>
                            <div class="col-md-4"><strong>Quantity:</strong><br>{{ $lead->quantity }}</div>
                            <div class="col-md-4"><strong>Unit Price:</strong><br>Rs. {{ number_format($leadPriceDisplay['unit_price'], 2) }}</div>
                        </div>
                    </div>
                </div>
            @endif

            @if ($lead->order)
                <div class="card">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <h5 class="mb-0">Order Info</h5>
                        @if (user_can('orders.view'))
                            <a href="{{ route('orders.show', $lead->order) }}" class="btn btn-sm btn-outline-primary">Open Order</a>
                        @endif
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table mb-0">
                                <thead class="thead-light">
                                    <tr><th>Item</th><th>SKU</th><th>Qty</th><th>Unit</th><th>Total</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($lead->order->items as $item)
                                        @php
                                            $displayPrice = app(\App\Services\OrderItemPriceDisplayService::class)->forItem($item, $lead->order);
                                        @endphp
                                        <tr>
                                            <td>{{ $item->name }}</td>
                                            <td>{{ $item->sku ?: '-' }}</td>
                                            <td>{{ $item->quantity }}</td>
                                            <td>Rs. {{ number_format($displayPrice['unit_price'], 2) }}</td>
                                            <td>Rs. {{ number_format($displayPrice['total'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            @if ($lead->ivrCall)
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">IVR Call Info</h5></div>
                    <div class="card-body">
                        <p><strong>Call ID:</strong> {{ $lead->ivrCall->call_reference ?: '-' }}</p>
                        <p><strong>Status:</strong> {{ $lead->ivrCall->status ?: '-' }}</p>
                        <p><strong>Duration:</strong> {{ $lead->ivrCall->duration_seconds ?: 0 }} sec</p>
                        @if ($lead->ivrCall->recording_file && user_can('leads.ivr.view'))
                            <p class="mb-0"><a href="{{ $lead->ivrCall->recording_file }}" target="_blank" class="btn btn-sm btn-outline-primary">Call Recording</a></p>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="mb-0">Activity Timeline</h5></div>
                <div class="card-body">
                    @forelse ($lead->activities->sortByDesc('created_at') as $activity)
                        <div class="border-start border-2 ps-3 pb-3">
                            <strong>{{ str($activity->event)->replace('_', ' ')->title() }}</strong>
                            <div class="text-muted small">{{ $activity->created_at->format('d M Y, h:i A') }} / {{ $activity->user?->name ?? 'System' }}</div>
                            <div>{{ $activity->description }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No lead activity yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            @php
                $leadActionOptions = array_filter([
                    'convert' => user_can('leads.convert') ? 'Convert to Order' : null,
                    'payment_link' => user_can('leads.edit') ? 'Send Payment Link' : null,
                    'pay_later' => user_can('leads.edit') ? 'Mark Pay Later' : null,
                    'partial_payment' => user_can('leads.edit') ? 'Mark Partial Payment' : null,
                    'follow_up' => user_can('leads.followups.manage') ? 'Add Follow-up' : null,
                    'reminder' => user_can('leads.followups.manage') ? 'Add Reminder' : null,
                    'complete_followup' => user_can('leads.followups.manage') ? 'Complete Follow-up' : null,
                    'reject' => user_can('leads.cancel') ? 'Reject with Remarks' : null,
                    'cancel' => user_can('leads.cancel') ? 'Cancel with Remarks' : null,
                    'reassign' => user_can('leads.assign') ? 'Reassign Staff' : null,
                    'note' => user_can('leads.edit') ? 'Add Note' : null,
                ]);
            @endphp
            @if (! empty($leadActionOptions))
            <div class="card">
                <div class="card-header"><h5 class="mb-0">Lead Actions</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('leads.action', $lead) }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Action</label>
                            <select name="action" class="form-select" required>
                                @foreach ($leadActionOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if (user_can('leads.assign'))
                        <div class="mb-3">
                            <label class="form-label">Assign To</label>
                            <select name="assigned_to" class="form-select">
                                <option value="">Select staff</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @endif
                        @if (user_can('leads.followups.manage'))
                        <div class="mb-3">
                            <label class="form-label">Follow-up / Reminder</label>
                            <input type="datetime-local" name="followup_at" class="form-control">
                        </div>
                        @endif
                        @if (user_can('leads.edit'))
                        <div class="mb-3">
                            <label class="form-label">Amount</label>
                            <input type="number" name="amount" class="form-control" value="{{ $lead->amount }}" min="0" step="0.01">
                        </div>
                        @endif
                        <div class="mb-3">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" class="form-control" rows="4" required></textarea>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Save Action</button>
                    </form>
                </div>
            </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="mb-0">Follow-ups</h5></div>
                <div class="card-body">
                    @forelse ($lead->followups->sortByDesc('followup_at') as $followup)
                        <div class="border-bottom pb-2 mb-2">
                            <strong>{{ $followup->followup_at->format('d M Y, h:i A') }}</strong>
                            <div class="text-muted small">{{ $followup->user?->name ?? 'System' }}</div>
                            <div>{{ $followup->remarks }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No follow-ups yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
