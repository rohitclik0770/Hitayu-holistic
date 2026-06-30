@extends('admin.layouts.app')

@section('page-title', 'IVR Call Desk')
@section('page-subtitle', 'Receive customer calls, route them to vacant IVR staff, and handle order enquiries, complaints and new orders.')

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
    <style>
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

        .ivr-flow-card {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            background: #fff;
            min-height: 100%;
        }

        .ivr-flow-icon {
            width: 42px;
            height: 42px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 20px;
        }

        .ivr-agent-chip {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            padding: 10px 12px;
            background: #fff;
        }
    </style>

    <div class="row">
        <x-admin.stat-card label="Open Calls" :value="$metrics['open_calls']" icon="ti ti-phone-call" color="primary" />
        <x-admin.stat-card label="Vacant Staff" :value="$metrics['vacant_agents']" icon="ti ti-user-check" color="success" />
        <x-admin.stat-card label="Handled Today" :value="$metrics['handled_today']" icon="ti ti-circle-check" color="info" />
        <x-admin.stat-card label="IVR Staff" :value="$agents->count()" icon="ti ti-route" color="warning" />
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="ivr-flow-card p-3">
                <div class="d-flex gap-3">
                    <span class="ivr-flow-icon bg-primary"><i class="ti ti-package"></i></span>
                    <div>
                        <h6 class="mb-1">Existing Order Enquiry</h6>
                        <p class="text-muted mb-0 small">Find the customer by phone, show latest orders, payment, shipment and item details.</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="ivr-flow-card p-3">
                <div class="d-flex gap-3">
                    <span class="ivr-flow-icon bg-warning"><i class="ti ti-message-report"></i></span>
                    <div>
                        <h6 class="mb-1">Complaint Or Query</h6>
                        <p class="text-muted mb-0 small">Capture the concern, link it to the customer/order and keep remarks in the order timeline.</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="ivr-flow-card p-3">
                <div class="d-flex gap-3">
                    <span class="ivr-flow-icon bg-success"><i class="ti ti-shopping-cart-plus"></i></span>
                    <div>
                        <h6 class="mb-1">Place Order</h6>
                        <p class="text-muted mb-0 small">Create an IVR order, choose product/variant, and generate PayU full or partial payment links.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('ecommerce.calling-queue') }}" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Calls</option>
                        <option value="open" @selected($filters['status'] === 'open')>Open</option>
                        <option value="handled" @selected($filters['status'] === 'handled')>Handled</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Executive</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">All Executives</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected($filters['assigned_to'] == $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-filter me-1"></i>Apply
                    </button>
                    <a href="{{ route('ecommerce.calling-queue') }}" class="btn btn-light">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                    <button type="button" class="btn btn-outline-primary ms-auto" data-bs-toggle="modal" data-bs-target="#ivrAgentModal">
                        <i class="ti ti-users-plus me-1"></i>Executives
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header border-0 pb-0">
            <h5 class="mb-1">Dynamic IVR Staff</h5>
            <p class="text-muted mb-0 small">Calls are assigned to available IVR staff with open capacity using round robin priority.</p>
        </div>
        <div class="card-body">
            <div class="row g-2">
                @forelse ($agents as $agent)
                    @php
                        $openCalls = (int) ($agent->open_calls_count ?? 0);
                        $isVacant = $agent->is_available && $openCalls < $agent->max_open_calls;
                    @endphp
                    <div class="col-xl-3 col-md-6">
                        <div class="ivr-agent-chip">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-semibold">{{ $agent->user?->name ?? 'Unknown Staff' }}</div>
                                    <div class="text-muted small">{{ $agent->executive_number ?: 'No IVR number' }}</div>
                                </div>
                                <span class="badge bg-{{ $isVacant ? 'success' : ($agent->is_available ? 'warning' : 'secondary') }}">
                                    {{ $isVacant ? 'Vacant' : ($agent->is_available ? 'Busy' : 'Offline') }}
                                </span>
                            </div>
                            <div class="small text-muted mt-2">Open {{ $openCalls }}/{{ $agent->max_open_calls }} · Priority {{ $agent->priority }}</div>
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-muted">No IVR staff profiles configured yet.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="alert alert-info d-flex align-items-start gap-2">
        <i class="ti ti-webhook fs-20 mt-1"></i>
        <div>
            <div><strong>IVR Webhook:</strong> Share this URL with the IVR provider.</div>
            <code>{{ url('/webhook') }}?mobileno=#CNUM#&Time=#START#&VMN=#VMN#&END=#END#&DURATION=#DURATION#&EXENO=#EXENO#&RFN=#RFN#&STAT=#STAT#&REC=#REC#</code>
        </div>
    </div>

    <div class="row g-3">
        @forelse ($calls as $call)
            @php
                $customer = $call->customer;
                $order = $call->order ?: $customer?->orders?->first();
                $paymentLink = $call->actions->pluck('paymentLink')->filter()->last();
                $isHandled = (bool) $call->handled_at;
                $statusColor = $isHandled ? 'success' : ($call->assigned_to ? 'primary' : 'warning');
                $latestAction = $call->actions->sortByDesc('id')->first();
                $intent = data_get($latestAction?->payload, 'call_intent') ?: data_get($call->raw_payload, 'call_intent');
                $orderStatus = $order?->status instanceof \BackedEnum ? $order->status->value : $order?->status;
                $intentLabel = match ($intent) {
                    'order_enquiry' => 'Order Enquiry',
                    'complaint' => 'Complaint / Query',
                    'place_order' => 'Place Order',
                    default => 'Intent Pending',
                };
            @endphp
            <div class="col-12">
                <div class="card mb-0">
                    <div class="card-body">
                        <div class="row g-3 align-items-start">
                            <div class="col-xl-3 col-md-6">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-{{ $statusColor }}">{{ $isHandled ? 'Handled' : ($call->assigned_to ? 'Assigned' : 'Unassigned') }}</span>
                                    <span class="text-muted small">{{ $call->started_at?->format('d M Y, h:i A') ?? $call->created_at->format('d M Y, h:i A') }}</span>
                                </div>
                                <h5 class="mb-1">{{ $call->customer_number ?: 'Unknown Number' }}</h5>
                                <div class="text-muted small">Ref: {{ $call->call_reference ?: '-' }}</div>
                                <div class="text-muted small">Status: {{ str($call->status ?: 'received')->replace('_', ' ')->title() }}</div>
                                <div class="mt-2">
                                    <span class="badge bg-light text-dark border">{{ $intentLabel }}</span>
                                </div>
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <div class="fw-semibold">{{ $customer?->name ?? 'New customer' }}</div>
                                <div class="text-muted small">{{ $customer?->email ?: 'Email not available' }}</div>
                                <div class="text-muted small">{{ $customer?->phone ?: $call->customer_number }}</div>
                                <div class="mt-2">
                                    <span class="badge bg-light text-dark border">{{ $customer?->orders?->count() ?? 0 }} previous order{{ ($customer?->orders?->count() ?? 0) === 1 ? '' : 's' }}</span>
                                    @if ($order)
                                        <span class="badge bg-light text-dark border">{{ str($orderStatus ?: 'open')->replace('_', ' ')->title() }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <div class="fw-semibold">Executive</div>
                                <div>{{ $call->assignee?->name ?? 'No available executive' }}</div>
                                @if ($call->fallbackFrom)
                                    <div class="text-warning small">Fallback from {{ $call->fallbackFrom->name }}</div>
                                @endif
                                @if ($call->assignee?->ivrAgentProfile)
                                    <div class="text-muted small">Max open calls: {{ $call->assignee->ivrAgentProfile->max_open_calls }}</div>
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
                                @if ($call->recording_file)
                                    <div class="mb-2">
                                        <a href="{{ $call->recording_file }}" target="_blank" class="btn btn-sm btn-light">
                                            <i class="ti ti-player-play me-1"></i>Recording
                                        </a>
                                    </div>
                                @endif
                                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#callActionModal{{ $call->id }}">
                                    <i class="ti ti-edit me-1"></i>Handle Call
                                </button>
                            </div>
                        </div>

                        @if ($order)
                            <div class="table-responsive mt-3">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Item</th>
                                            <th>SKU</th>
                                            <th>Qty</th>
                                            <th>Unit</th>
                                            <th>Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($order->items as $item)
                                            <tr>
                                                <td>{{ $item->name }}</td>
                                                <td>{{ $item->sku ?: '-' }}</td>
                                                <td>{{ $item->quantity }}</td>
                                                <td>Rs. {{ number_format($item->unit_price, 2) }}</td>
                                                <td>Rs. {{ number_format($item->line_total, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if ($latestAction)
                            <div class="mt-3 small text-muted">
                                Last outcome: <strong>{{ str($latestAction->action)->replace('_', ' ')->title() }}</strong>
                                by {{ $latestAction->user?->name ?? 'staff' }}
                                {{ $latestAction->created_at?->diffForHumans() }}.
                                {{ $latestAction->remarks }}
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
    @endphp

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

    @foreach ($calls as $call)
        @php
            $customer = $call->customer;
            $order = $call->order ?: $customer?->orders?->first();
            $address = $order?->shippingAddress ?: $customer?->addresses?->first();
            $firstItem = $order?->items?->first();
        @endphp
        <div class="modal fade" id="callActionModal{{ $call->id }}" tabindex="-1" aria-hidden="true">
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
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label">Call Purpose</label>
                                    <select name="call_intent" class="form-select ivr-intent-select" required>
                                        <option value="order_enquiry" @selected((bool) $order)>Existing order enquiry</option>
                                        <option value="complaint">Complaint / query</option>
                                        <option value="place_order" @selected(! $order)>Place new order</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Outcome</label>
                                    <select name="action" class="form-select ivr-action-select" required>
                                        <option value="order_enquiry">Order enquiry answered</option>
                                        <option value="complaint">Complaint recorded</option>
                                        <option value="pay_now">Create Order & Pay Now</option>
                                        <option value="partial_payment">Pay Partial</option>
                                        <option value="pay_later">Create Order & Pay Later</option>
                                        <option value="follow_up">Follow-up</option>
                                        <option value="cancel">Rejected / Cancelled With Remarks</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Customer Name</label>
                                    <input type="text" name="customer_name" class="form-control" value="{{ $customer?->name }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Customer Phone</label>
                                    <input type="text" name="customer_phone" class="form-control" value="{{ $customer?->phone ?: $call->customer_number }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Customer Email</label>
                                    <input type="email" name="customer_email" class="form-control" value="{{ $customer?->email }}">
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Lead Type</label>
                                    <select name="lead_type" class="form-select ivr-lead-type-select" required>
                                        <option value="inquiry">General inquiry</option>
                                        <option value="product_buying" @selected((bool) $firstItem)>Product buying</option>
                                    </select>
                                </div>
                                <div class="col-md-9 ivr-query-field">
                                    <label class="form-label">Query Item</label>
                                    <input type="text" name="product_name" class="form-control ivr-product-name-input" value="{{ $firstItem?->name }}" placeholder="Customer requirement or product query">
                                </div>
                                <div class="col-md-12 ivr-product-panel d-none">
                                    <div class="row g-3 align-items-end">
                                        <div class="col-lg-4 col-md-6">
                                            <label class="form-label">Product</label>
                                            <select name="product_id" class="form-select ivr-product-select">
                                                <option value="">Select product</option>
                                                @foreach ($ivrProductCatalog as $product)
                                                    <option value="{{ $product['id'] }}" @selected($firstItem?->product_id === $product['id'])>{{ $product['name'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-lg-4 col-md-6">
                                            <label class="form-label">Variant</label>
                                            <select name="product_variant_id" class="form-select ivr-variant-select" data-selected="{{ $firstItem?->product_variant_id }}">
                                                <option value="">Select variant</option>
                                            </select>
                                        </div>
                                        <div class="col-lg-2 col-md-4">
                                            <label class="form-label">Qty</label>
                                            <input type="number" name="quantity" class="form-control ivr-quantity-input" value="{{ $firstItem?->quantity ?? 1 }}" min="1">
                                        </div>
                                        <div class="col-lg-2 col-md-4">
                                            <label class="form-label">Unit Price</label>
                                            <input type="number" name="unit_price" class="form-control ivr-unit-price-input" value="{{ $firstItem?->unit_price ?? $order?->grand_total ?? 0 }}" min="0" step="0.01">
                                        </div>
                                        <div class="col-lg-3 col-md-4">
                                            <label class="form-label">Availability</label>
                                            <div class="ivr-availability-pill ivr-availability-status">
                                                <i class="ti ti-info-circle"></i><span>Select variant</span>
                                            </div>
                                        </div>
                                        <div class="col-lg-3 col-md-4">
                                            <label class="form-label">SKU</label>
                                            <input type="text" name="sku" class="form-control ivr-sku-input" value="{{ $firstItem?->sku }}" readonly>
                                        </div>
                                        <div class="col-lg-3 col-md-4">
                                            <label class="form-label">Payment Amount</label>
                                            <input type="number" name="amount" class="form-control ivr-amount-input" value="{{ $order?->grand_total ?? 0 }}" min="1" step="0.01">
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Address</label>
                                    <input type="text" name="address1" class="form-control" value="{{ $address?->address1 }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Address 2</label>
                                    <input type="text" name="address2" class="form-control" value="{{ $address?->address2 }}">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">City</label>
                                    <input type="text" name="city" class="form-control" value="{{ $address?->city }}">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">State</label>
                                    <input type="text" name="state" class="form-control" value="{{ $address?->state }}">
                                </div>
                                <div class="col-md-1">
                                    <label class="form-label">PIN</label>
                                    <input type="text" name="pincode" class="form-control" value="{{ $address?->pincode }}">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Follow-up Date</label>
                                    <input type="datetime-local" name="followup_at" class="form-control">
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label">Remarks</label>
                                    <textarea name="remarks" class="form-control" rows="3" required placeholder="Mandatory remarks for call outcome, customer query, payment commitment or cancellation reason.">{{ $call->remarks }}</textarea>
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

    <script>
        window.ivrProductCatalog = @json($ivrProductCatalog);

        document.addEventListener('DOMContentLoaded', function () {
            const catalog = window.ivrProductCatalog || [];

            function findProduct(id) {
                return catalog.find((product) => String(product.id) === String(id));
            }

            function findVariant(product, id) {
                return (product?.variants || []).find((variant) => String(variant.id) === String(id));
            }

            function money(value) {
                return Number.parseFloat(value || 0).toFixed(2);
            }

            function updateAmount(form) {
                const quantity = Math.max(1, Number.parseInt(form.querySelector('.ivr-quantity-input')?.value || '1', 10));
                const price = Number.parseFloat(form.querySelector('.ivr-unit-price-input')?.value || '0');
                const amountInput = form.querySelector('.ivr-amount-input');

                if (amountInput) {
                    amountInput.value = money(quantity * price);
                }
            }

            function setAvailability(form, variant) {
                const status = form.querySelector('.ivr-availability-status');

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

            function syncVariant(form) {
                const product = findProduct(form.querySelector('.ivr-product-select')?.value);
                const variant = findVariant(product, form.querySelector('.ivr-variant-select')?.value);
                const productNameInput = form.querySelector('.ivr-product-name-input');

                form.querySelector('.ivr-sku-input').value = variant?.sku || product?.sku || '';
                form.querySelector('.ivr-unit-price-input').value = money(variant?.price || 0);

                if (productNameInput) {
                    productNameInput.value = product?.name || '';
                }

                setAvailability(form, variant);
                updateAmount(form);
            }

            function rebuildVariants(form, keepSelected = false) {
                const product = findProduct(form.querySelector('.ivr-product-select')?.value);
                const variantSelect = form.querySelector('.ivr-variant-select');
                const selectedVariant = keepSelected ? variantSelect.dataset.selected : null;

                variantSelect.innerHTML = '<option value="">Select variant</option>';

                (product?.variants || []).forEach((variant) => {
                    const option = document.createElement('option');
                    option.value = variant.id;
                    option.textContent = variant.name + ' / Rs. ' + money(variant.price) + ' / ' + (variant.available ? 'Available ' + variant.quantity : 'Unavailable');
                    variantSelect.appendChild(option);
                });

                if (selectedVariant && findVariant(product, selectedVariant)) {
                    variantSelect.value = selectedVariant;
                } else if ((product?.variants || []).length === 1) {
                    variantSelect.value = product.variants[0].id;
                }

                syncVariant(form);
            }

            document.querySelectorAll('[id^="callActionModal"] form').forEach((form) => {
                const intent = form.querySelector('.ivr-intent-select');
                const action = form.querySelector('.ivr-action-select');
                const leadType = form.querySelector('.ivr-lead-type-select');
                const productPanel = form.querySelector('.ivr-product-panel');
                const queryField = form.querySelector('.ivr-query-field');

                function syncIntent() {
                    if (intent.value === 'place_order') {
                        leadType.value = 'product_buying';
                        if (!['pay_now', 'partial_payment', 'pay_later'].includes(action.value)) {
                            action.value = 'pay_now';
                        }
                    } else {
                        leadType.value = 'inquiry';
                        action.value = intent.value === 'complaint' ? 'complaint' : 'order_enquiry';
                    }

                    syncLeadType();
                }

                function syncLeadType() {
                    const isProductBuying = leadType.value === 'product_buying';
                    productPanel.classList.toggle('d-none', !isProductBuying);
                    queryField.classList.toggle('d-none', isProductBuying);
                    productPanel.querySelectorAll('select').forEach((field) => {
                        field.required = isProductBuying;
                    });
                }

                intent.addEventListener('change', syncIntent);
                leadType.addEventListener('change', syncLeadType);
                form.querySelector('.ivr-product-select').addEventListener('change', () => rebuildVariants(form));
                form.querySelector('.ivr-variant-select').addEventListener('change', () => syncVariant(form));
                form.querySelector('.ivr-quantity-input').addEventListener('input', () => updateAmount(form));
                form.querySelector('.ivr-unit-price-input').addEventListener('input', () => updateAmount(form));

                syncIntent();
                rebuildVariants(form, true);
            });
        });
    </script>
@endsection
