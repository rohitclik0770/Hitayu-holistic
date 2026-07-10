@extends('admin.layouts.app')

@section('page-title', 'Leads')
@section('page-subtitle', '')

@section('page-actions')
    @if (user_can('leads.create'))
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createLeadModal">
        <i class="ti ti-circle-plus me-1"></i>Add Lead
    </button>
    @endif
@endsection

@section('content')
    <style>
        .lead-product-panel {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            background: #fbfcff;
            padding: 16px;
        }

        .lead-availability-pill {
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

        .lead-availability-pill.available {
            color: #0f8a4b;
            border-color: #bfe8d3;
            background: #f0fbf5;
        }

        .lead-availability-pill.unavailable {
            color: #b42318;
            border-color: #ffd0ca;
            background: #fff5f3;
        }
    </style>

    <div class="row">
        <x-admin.stat-card label="Total Leads" :value="$stats['total']" icon="ti ti-users" color="primary" />
        <x-admin.stat-card label="New Leads" :value="$stats['new']" icon="ti ti-sparkles" color="info" />
        <x-admin.stat-card label="Assigned" :value="$stats['assigned']" icon="ti ti-user-check" color="success" />
        <x-admin.stat-card label="Today Follow-ups" :value="$stats['today_followups']" icon="ti ti-calendar-time" color="warning" />
        <x-admin.stat-card label="Overdue" :value="$stats['overdue_followups']" icon="ti ti-alert-triangle" color="danger" />
        <x-admin.stat-card label="Payment Pending" :value="$stats['payment_pending']" icon="ti ti-credit-card" color="warning" />
        <x-admin.stat-card label="Converted" :value="$stats['converted']" icon="ti ti-circle-check" color="success" />
        <x-admin.stat-card label="Rejected" :value="$stats['rejected']" icon="ti ti-circle-x" color="danger" />
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach (array_filter([
                    'all' => 'All Leads',
                    'new' => 'New Leads',
                    'assigned' => 'Assigned Leads',
                    'follow-ups' => 'Follow-ups',
                    'payment-pending' => 'Payment Pending',
                    'ivr' => user_can('leads.ivr.view') ? 'IVR Leads' : null,
                    'shopify' => user_can('leads.shopify.view') ? 'Shopify Leads' : null,
                    'converted' => 'Converted Leads',
                    'rejected-cancelled' => 'Rejected / Cancelled',
                ]) as $key => $label)
                    <a href="{{ route('leads.segment', $key) }}" class="btn btn-sm {{ $segment === $key ? 'btn-primary' : 'btn-light' }}">{{ $label }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('leads.segment', $segment) }}" class="row g-2 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Name, phone, order, lead">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Source</label>
                    <select name="source" class="form-select">
                        <option value="">All</option>
                        @foreach ($sources as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['source'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All</option>
                        @foreach ($statuses as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Payment</label>
                    <select name="payment_status" class="form-select">
                        <option value="">All</option>
                        @foreach ($paymentStatuses as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['payment_status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Assigned Staff</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">All</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected(($filters['assigned_to'] ?? '') == $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">From</label>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">To</label>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control">
                </div>
                <div class="col-lg-4 col-md-12 d-flex gap-2">
                    <button class="btn btn-primary" type="submit"><i class="ti ti-filter me-1"></i>Apply</button>
                    <a href="{{ route('leads.segment', $segment) }}" class="btn btn-light"><i class="ti ti-refresh me-1"></i>Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable align-middle" data-dt-order-column="10" data-dt-order-direction="desc">
                    <thead class="thead-light">
                        <tr>
                            <th>Lead</th>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Source</th>
                            <th>Assigned Staff</th>
                            <th>Status</th>
                            <th>Payment</th>
                            <th>Product</th>
                            <th>Last Remark</th>
                            <th>Follow-up</th>
                            <th>Created</th>
                            <th class="text-end no-sort">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($leads as $lead)
                            @php
                                $overdue = $lead->followup_at && $lead->followup_at->isPast() && ! in_array($lead->status, ['converted', 'rejected', 'cancelled'], true);
                            @endphp
                            <tr class="{{ $overdue ? 'table-warning' : '' }}">
                                <td class="fw-semibold">{{ $lead->lead_number }}</td>
                                <td>{{ $lead->customer_name ?: $lead->customer?->name ?: 'Guest' }}</td>
                                <td>{{ $lead->phone ?: '-' }}</td>
                                <td>{{ $sources[$lead->source] ?? str($lead->source)->title() }}</td>
                                <td>{{ $lead->assignee?->name ?? '-' }}</td>
                                <td><span class="badge bg-primary-transparent text-primary">{{ $statuses[$lead->status] ?? str($lead->status)->replace('_', ' ')->title() }}</span></td>
                                <td><span class="badge bg-light text-dark border">{{ $paymentStatuses[$lead->payment_status] ?? str($lead->payment_status)->title() }}</span></td>
                                <td style="min-width: 180px;">
                                    @if (($lead->lead_type ?? 'inquiry') === 'product_buying')
                                        <div class="fw-semibold">{{ $lead->product_name ?: $lead->product?->name ?: '-' }}</div>
                                        <div class="text-muted small">{{ $lead->sku ?: $lead->productVariant?->sku ?: 'SKU not set' }} / Qty {{ $lead->quantity }}</div>
                                    @else
                                        <span class="text-muted">General inquiry</span>
                                    @endif
                                </td>
                                <td style="min-width: 180px;">{{ $lead->last_remark ?: '-' }}</td>
                                <td>{{ $lead->followup_at?->format('d M Y, h:i A') ?? '-' }}</td>
                                <td>{{ $lead->created_at->format('d M Y') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('leads.show', $lead) }}" class="btn btn-sm btn-outline-primary">Open</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center text-muted py-4">No leads available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@endsection

@section('modals')
    @if (user_can('leads.create'))
    @php
        $leadProductCatalog = $productCatalog ?? [];
    @endphp

    <div class="modal fade" id="createLeadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <form class="modal-content" method="POST" action="{{ route('leads.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Add Lead</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Source</label>
                            <select name="source" class="form-select" required>
                                @foreach ($sources as $key => $label)
                                    <option value="{{ $key }}" @selected($key === 'manual')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Lead Type</label>
                            <select name="lead_type" class="form-select lead-type-select" required>
                                <option value="inquiry">General inquiry</option>
                                <option value="product_buying">Product buying</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Customer Name</label>
                            <input type="text" name="customer_name" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control">
                        </div>
                        <div class="col-md-12 lead-query-field">
                            <label class="form-label">Query</label>
                            <input type="text" name="product_name" class="form-control" placeholder="Customer requirement or product query">
                        </div>
                        <div class="col-md-12 lead-product-panel d-none">
                            <div class="row g-3 align-items-end">
                                <div class="col-lg-4 col-md-6">
                                    <label class="form-label">Product</label>
                                    <select name="product_id" class="form-select lead-product-select">
                                        <option value="">Select product</option>
                                        @foreach ($leadProductCatalog as $product)
                                            <option value="{{ $product['id'] }}">{{ $product['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-lg-4 col-md-6">
                                    <label class="form-label">Variant</label>
                                    <select name="product_variant_id" class="form-select lead-variant-select">
                                        <option value="">Select variant</option>
                                    </select>
                                </div>
                                <div class="col-lg-2 col-md-4">
                                    <label class="form-label">Qty</label>
                                    <input type="number" name="quantity" class="form-control lead-quantity-input" value="1" min="1">
                                </div>
                                <div class="col-lg-2 col-md-4">
                                    <label class="form-label">Unit Price</label>
                                    <input type="number" class="form-control lead-unit-price-display" value="0" min="0" step="0.01" readonly>
                                    <input type="hidden" name="unit_price" class="lead-unit-price-input" value="0">
                                </div>
                                <div class="col-lg-3 col-md-4">
                                    <label class="form-label">Availability</label>
                                    <div class="lead-availability-pill lead-availability-status">
                                        <i class="ti ti-info-circle"></i><span>Select variant</span>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-md-4">
                                    <label class="form-label">SKU</label>
                                    <input type="text" name="sku" class="form-control lead-sku-input" readonly>
                                </div>
                                <div class="col-lg-3 col-md-4">
                                    <label class="form-label">Lead Amount</label>
                                    <input type="number" name="amount" class="form-control lead-amount-input" value="0" min="0" step="0.01">
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Follow-up</label>
                            <input type="datetime-local" name="followup_at" class="form-control">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Remarks</label>
                            <textarea name="last_remark" class="form-control" rows="3"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Lead</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        window.leadProductCatalog = @json($leadProductCatalog);

        document.addEventListener('DOMContentLoaded', function () {
            const catalog = window.leadProductCatalog || [];

            function findProduct(id) {
                return catalog.find((product) => String(product.id) === String(id));
            }

            function findVariant(product, id) {
                return (product?.variants || []).find((variant) => String(variant.id) === String(id));
            }

            function money(value) {
                return Number.parseFloat(value || 0).toFixed(2);
            }

            function displayUnitPrice(price, gstRate, taxIncluded) {
                const amount = Number.parseFloat(price || '0');
                const rate = Math.max(0, Number.parseFloat(gstRate || '0'));

                if (!taxIncluded || rate <= 0) {
                    return amount;
                }

                return amount / (1 + (rate / 100));
            }

            function updateAmount(form) {
                const quantity = Math.max(1, Number.parseInt(form.querySelector('.lead-quantity-input')?.value || '1', 10));
                const price = Number.parseFloat(form.querySelector('.lead-unit-price-input')?.value || '0');
                const amountInput = form.querySelector('.lead-amount-input');

                if (amountInput) {
                    amountInput.value = money(quantity * price);
                }
            }

            function setAvailability(form, variant) {
                const status = form.querySelector('.lead-availability-status');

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
                const product = findProduct(form.querySelector('.lead-product-select')?.value);
                const variant = findVariant(product, form.querySelector('.lead-variant-select')?.value);
                const productNameInput = form.querySelector('[name="product_name"]');

                form.querySelector('.lead-sku-input').value = variant?.sku || product?.sku || '';
                form.querySelector('.lead-unit-price-input').value = money(variant?.price || 0);
                form.querySelector('.lead-unit-price-display').value = money(displayUnitPrice(variant?.price || 0, variant?.gst_rate || 0, variant?.tax_included || false));

                if (productNameInput) {
                    productNameInput.value = product?.name || '';
                }

                setAvailability(form, variant);
                updateAmount(form);
            }

            function rebuildVariants(form) {
                const product = findProduct(form.querySelector('.lead-product-select')?.value);
                const variantSelect = form.querySelector('.lead-variant-select');

                variantSelect.innerHTML = '<option value="">Select variant</option>';

                (product?.variants || []).forEach((variant) => {
                    const option = document.createElement('option');
                    option.value = variant.id;
                    option.textContent = variant.name + ' / Rs. ' + money(displayUnitPrice(variant.price, variant.gst_rate || 0, variant.tax_included || false)) + ' / ' + (variant.available ? 'Available ' + variant.quantity : 'Unavailable');
                    variantSelect.appendChild(option);
                });

                if ((product?.variants || []).length === 1) {
                    variantSelect.value = product.variants[0].id;
                }

                syncVariant(form);
            }

            document.querySelectorAll('#createLeadModal form').forEach((form) => {
                const leadType = form.querySelector('.lead-type-select');
                const productPanel = form.querySelector('.lead-product-panel');
                const queryField = form.querySelector('.lead-query-field');

                function syncLeadType() {
                    const isProductBuying = leadType.value === 'product_buying';
                    productPanel.classList.toggle('d-none', !isProductBuying);
                    queryField.classList.toggle('d-none', isProductBuying);
                    productPanel.querySelectorAll('select').forEach((field) => {
                        field.required = isProductBuying;
                    });
                }

                leadType.addEventListener('change', syncLeadType);
                form.querySelector('.lead-product-select').addEventListener('change', () => rebuildVariants(form));
                form.querySelector('.lead-variant-select').addEventListener('change', () => syncVariant(form));
                form.querySelector('.lead-quantity-input').addEventListener('input', () => updateAmount(form));
                syncLeadType();
            });
        });
    </script>
    @endif
@endsection
