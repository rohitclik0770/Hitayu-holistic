@extends('admin.layouts.app')

@section('page-title', $ticket->ticket_number)
@section('page-subtitle', ($ticket->customer_name ?: $ticket->customer?->name ?: 'Support customer').' / '.($ticket->source))

@section('page-actions')
    <a href="{{ route('support.segment', 'all') }}" class="btn btn-light">Back</a>
@endsection

@section('content')
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h5 class="mb-0">Ticket Details</h5>
                    <div class="d-flex align-items-center gap-2">
                        @if (user_can('support.edit'))
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#supportCustomerEditModal">
                                Edit Customer
                            </button>
                        @endif
                        <span class="badge bg-primary-transparent text-primary">{{ $statuses[$ticket->status] ?? str($ticket->status)->replace('_', ' ')->title() }}</span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4"><strong>Customer:</strong><br>{{ $ticket->customer_name ?: $ticket->customer?->name ?: '-' }}</div>
                        <div class="col-md-4"><strong>Phone:</strong><br>{{ $ticket->phone ?: '-' }}</div>
                        <div class="col-md-4"><strong>Email:</strong><br>{{ $ticket->email ?: '-' }}</div>
                        <div class="col-md-4"><strong>Source:</strong><br>{{ \App\Models\SupportTicket::SOURCES[$ticket->source] ?? $ticket->source }}</div>
                        <div class="col-md-4"><strong>Reference:</strong><br>{{ $ticket->source_reference ?: '-' }}</div>
                        <div class="col-md-4"><strong>Assigned Staff:</strong><br>{{ $ticket->assignee?->name ?? '-' }}</div>
                        <div class="col-md-4"><strong>Category:</strong><br>{{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }}</div>
                        <div class="col-md-4"><strong>Priority:</strong><br>{{ \App\Models\SupportTicket::PRIORITIES[$ticket->priority] ?? $ticket->priority }}</div>
                        <div class="col-md-4"><strong>Follow-up:</strong><br>{{ $ticket->followup_at?->format('d M Y, h:i A') ?? '-' }}</div>
                        <div class="col-md-6"><strong>Subject:</strong><br>{{ $ticket->subject ?: '-' }}</div>
                        <div class="col-md-6"><strong>Description:</strong><br>{{ $ticket->description ?: '-' }}</div>
                        @if ($ticket->resolution_notes)
                            <div class="col-md-12"><strong>Resolution Notes:</strong><br>{{ $ticket->resolution_notes }}</div>
                        @endif
                    </div>
                </div>
            </div>

            @if (user_can('support.edit'))
                <div class="modal fade" id="supportCustomerEditModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <form class="modal-content" method="POST" action="{{ route('support.action', $ticket) }}">
                            @csrf
                            <input type="hidden" name="action" value="update_customer">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Customer Details</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Customer Name</label>
                                    <input type="text" name="customer_name" class="form-control" value="{{ old('customer_name', $ticket->customer_name ?: $ticket->customer?->name) }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Phone</label>
                                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $ticket->phone ?: $ticket->customer?->phone) }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control" value="{{ old('email', $ticket->email ?: $ticket->customer?->email) }}">
                                </div>
                                <div class="mb-0">
                                    <label class="form-label">Remarks</label>
                                    <textarea name="remarks" class="form-control" rows="3">{{ old('remarks') }}</textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save Customer</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            @if ($ticket->order)
                <div class="card">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <h5 class="mb-0">Order Info</h5>
                        @if (user_can('orders.view'))
                            <a href="{{ route('orders.show', $ticket->order) }}" class="btn btn-sm btn-outline-primary">Open Order</a>
                        @endif
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table mb-0">
                                <thead class="thead-light">
                                    <tr><th>Item</th><th>SKU</th><th>Qty</th><th>Unit</th><th>Total</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($ticket->order->items as $item)
                                        @php
                                            $displayPrice = app(\App\Services\OrderItemPriceDisplayService::class)->forItem($item, $ticket->order);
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

            @if ($ticket->ivrCall)
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">IVR Call Info</h5></div>
                    <div class="card-body">
                        <p><strong>Call ID:</strong> {{ $ticket->ivrCall->call_reference ?: '-' }}</p>
                        <p><strong>Status:</strong> {{ $ticket->ivrCall->status ?: '-' }}</p>
                        <p><strong>Duration:</strong> {{ $ticket->ivrCall->duration_seconds ?: 0 }} sec</p>
                        @if ($ticket->ivrCall->recording_file)
                            <div class="mb-0">
                                <audio controls class="w-100 mb-2">
                                    <source src="{{ $ticket->ivrCall->recording_file }}">
                                </audio>
                                <a href="{{ $ticket->ivrCall->recording_file }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                    <i class="ti ti-external-link me-1"></i>Open Recording
                                </a>
                            </div>
                        @else
                            <p class="mb-0 text-muted">
                                <i class="ti ti-player-pause me-1"></i>Recording not received from IVR provider yet.
                            </p>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="mb-0">Activity Timeline</h5></div>
                <div class="card-body">
                    @forelse ($ticket->activities->sortByDesc('created_at') as $activity)
                        <div class="border-start border-2 ps-3 pb-3">
                            <strong>{{ str($activity->event)->replace('_', ' ')->title() }}</strong>
                            <div class="text-muted small">{{ $activity->created_at->format('d M Y, h:i A') }} / {{ $activity->user?->name ?? 'System' }}</div>
                            <div>{{ $activity->description }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No ticket activity yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            @php
                $ticketActionOptions = array_filter([
                    'follow_up' => user_can('support.edit') ? 'Add Follow-up' : null,
                    'reminder' => user_can('support.edit') ? 'Add Reminder' : null,
                    'complete_followup' => user_can('support.edit') ? 'Complete Follow-up' : null,
                    'reassign' => user_can('support.assign') ? 'Reassign Staff' : null,
                    'status' => user_can('support.edit') ? 'Change Status' : null,
                    'resolve' => user_can('support.resolve') ? 'Resolve Ticket' : null,
                    'close' => user_can('support.resolve') ? 'Close Ticket' : null,
                    'update_customer' => user_can('support.edit') ? 'Edit Customer Details' : null,
                    'note' => user_can('support.edit') ? 'Add Note' : null,
                ]);
            @endphp
            @if (! empty($ticketActionOptions))
            <div class="card">
                <div class="card-header"><h5 class="mb-0">Ticket Actions</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('support.action', $ticket) }}" id="supportTicketActionForm">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Action</label>
                            <select name="action" class="form-select" id="supportTicketActionSelect" required>
                                @foreach ($ticketActionOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if (user_can('support.edit'))
                        <div class="support-customer-action-fields d-none">
                            <div class="mb-3">
                                <label class="form-label">Customer Name</label>
                                <input type="text" name="customer_name" class="form-control" value="{{ old('customer_name', $ticket->customer_name ?: $ticket->customer?->name) }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="{{ old('phone', $ticket->phone ?: $ticket->customer?->phone) }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="{{ old('email', $ticket->email ?: $ticket->customer?->email) }}">
                            </div>
                        </div>
                        @endif
                        @if (user_can('support.assign'))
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
                        @if (user_can('support.edit'))
                        <div class="mb-3">
                            <label class="form-label">New Status (for Change Status)</label>
                            <select name="status" class="form-select">
                                <option value="">-</option>
                                @foreach ($statuses as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Follow-up / Reminder</label>
                            <input type="datetime-local" name="followup_at" class="form-control">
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
                    @forelse ($ticket->followups->sortByDesc('followup_at') as $followup)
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

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('supportTicketActionForm');
            const actionSelect = document.getElementById('supportTicketActionSelect');
            const customerFields = form?.querySelector('.support-customer-action-fields');
            const customerName = form?.querySelector('[name="customer_name"]');
            const remarks = form?.querySelector('[name="remarks"]');

            function syncActionFields() {
                const editingCustomer = actionSelect?.value === 'update_customer';

                customerFields?.classList.toggle('d-none', !editingCustomer);
                if (customerName) {
                    customerName.required = editingCustomer;
                }
                if (remarks) {
                    remarks.required = !editingCustomer;
                }
            }

            actionSelect?.addEventListener('change', syncActionFields);
            syncActionFields();
        });
    </script>
@endsection
