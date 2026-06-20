@extends('admin.layouts.app')

@section('page-title', 'Assigned Orders Dashboard')
@section('page-subtitle', 'Staff-wise order assignment, follow-up, payment and conversion workflow.')

@section('page-actions')
    <button type="button" class="btn btn-outline-primary" id="assignedOrdersRefresh">
        <i class="ti ti-refresh me-1"></i>Refresh
    </button>
@endsection

@section('content')
    <div class="row">
        <x-admin.stat-card label="Assigned Orders" :value="$stats['assigned_orders']" icon="ti ti-user-check" color="primary" />
        <x-admin.stat-card label="Pending Follow-ups" :value="$stats['pending_followups']" icon="ti ti-calendar-question" color="warning" />
        <x-admin.stat-card label="Payment Pending" :value="$stats['payment_pending']" icon="ti ti-credit-card-off" color="danger" />
        <x-admin.stat-card label="Converted Orders" :value="$stats['converted_orders']" icon="ti ti-circle-check" color="success" />
        <x-admin.stat-card label="Cancelled Orders" :value="$stats['cancelled_orders']" icon="ti ti-circle-x" color="danger" />
        <x-admin.stat-card label="Today's Follow-ups" :value="$stats['today_followups']" icon="ti ti-calendar-time" color="info" />
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form id="assignedOrdersFilters" class="row g-2 align-items-end">
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Order ID, customer, mobile">
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <label class="form-label">Order Status</label>
                    <select name="order_status" class="form-select">
                        @foreach ($orderStatusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['order_status'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <label class="form-label">Payment</label>
                    <select name="payment_status" class="form-select">
                        @foreach ($paymentStatusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['payment_status'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <label class="form-label">Follow-up Status</label>
                    <select name="followup_status" class="form-select">
                        @foreach ($followupStatusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['followup_status'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <label class="form-label">Assigned Staff</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">All Staff</option>
                        @foreach ($staffOptions as $staff)
                            <option value="{{ $staff['id'] }}" @selected($filters['assigned_to'] === (string) $staff['id'])>{{ $staff['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-3 col-md-6">
                    <label class="form-label">Priority</label>
                    <select name="priority" class="form-select">
                        @foreach ($priorityOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['priority'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-3 col-md-6">
                    <label class="form-label">Start Date</label>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="form-control">
                </div>
                <div class="col-xl-2 col-lg-3 col-md-6">
                    <label class="form-label">End Date</label>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="form-control">
                </div>
                <div class="col-xl-2 col-lg-3 col-md-6">
                    <label class="form-label">Page Size</label>
                    <select name="per_page" class="form-select">
                        @foreach ($pageSizeOptions as $size)
                            <option value="{{ $size }}" @selected((int) $filters['per_page'] === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="hidden" name="sort" value="{{ $filters['sort'] }}" id="assignedOrdersSort">
                <input type="hidden" name="direction" value="{{ $filters['direction'] }}" id="assignedOrdersDirection">
                <input type="hidden" name="page" value="{{ $filters['page'] }}" id="assignedOrdersPage">
                <div class="col-xl-4 col-lg-6 col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-filter me-1"></i>Apply
                    </button>
                    <button type="button" class="btn btn-light" id="assignedOrdersReset">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-2">
            <div class="fw-semibold me-auto">Bulk Actions</div>
            <button type="button" class="btn btn-outline-primary btn-sm assigned-bulk-action" data-action="assign">Assign Staff</button>
            <button type="button" class="btn btn-outline-success btn-sm assigned-bulk-action" data-action="payment_link">Send Payment Link</button>
            <button type="button" class="btn btn-outline-secondary btn-sm assigned-bulk-action" data-action="export">Export Selected</button>
            <button type="button" class="btn btn-outline-info btn-sm assigned-bulk-action" data-action="followup">Change Follow-up Status</button>
            <button type="button" class="btn btn-outline-danger btn-sm assigned-bulk-action" data-action="cancel">Cancel Orders</button>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="assigned-orders-loading d-none" id="assignedOrdersSkeleton">
                @for ($i = 0; $i < 6; $i++)
                    <div class="assigned-skeleton-row"></div>
                @endfor
            </div>
            <div class="table-responsive">
                <table class="table datatable align-middle mb-0 assigned-orders-table" data-dt-skip="true">
                    <thead class="thead-light">
                        <tr>
                            <th class="no-sort" style="width: 44px;"><input type="checkbox" class="form-check-input" id="assignedOrdersSelectAll"></th>
                            <th><button type="button" class="assigned-sort" data-sort="order_number">Order Number</button></th>
                            <th><button type="button" class="assigned-sort" data-sort="customer">Customer Name</button></th>
                            <th>Mobile Number</th>
                            <th><button type="button" class="assigned-sort" data-sort="amount">Order Value</button></th>
                            <th><button type="button" class="assigned-sort" data-sort="payment_status">Payment Status</button></th>
                            <th>Order Status</th>
                            <th>Follow-up Status</th>
                            <th><button type="button" class="assigned-sort" data-sort="assigned_staff">Assigned Staff</button></th>
                            <th>Last Follow-up</th>
                            <th>Next Follow-up</th>
                            <th>Priority</th>
                            <th class="text-end no-sort">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="assignedOrdersRows"></tbody>
                </table>
            </div>
            <div class="assigned-empty-state d-none" id="assignedOrdersEmpty">
                <i class="ti ti-clipboard-off"></i>
                <h5>No assigned orders found</h5>
                <p>Adjust filters or assign orders to staff to begin follow-up workflow.</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 p-3 border-top">
                <div class="text-muted small me-auto" id="assignedOrdersInfo"></div>
                <div class="btn-group flex-wrap" id="assignedOrdersPagination"></div>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <div class="modal fade" id="assignedActionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="assignedActionTitle">Order Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="assignedActionOrderId">
                    <div class="mb-3 assigned-action-staff d-none">
                        <label class="form-label">Assigned Staff</label>
                        <select class="form-select">
                            @foreach ($staffOptions as $staff)
                                <option value="{{ $staff['id'] }}">{{ $staff['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3 assigned-action-followup d-none">
                        <label class="form-label">Follow-up Status</label>
                        <select class="form-select">
                            @foreach ($followupStatusOptions as $value => $label)
                                @if ($value !== '')
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Next Follow-up Date</label>
                        <input type="datetime-local" class="form-control">
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Remarks</label>
                        <textarea class="form-control" rows="4" placeholder="Add mandatory workflow remarks"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Save Workflow</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        .assigned-orders-table th,
        .assigned-orders-table td {
            white-space: nowrap;
        }

        .assigned-sort {
            border: 0;
            background: transparent;
            padding: 0;
            font: inherit;
            font-weight: 700;
            color: inherit;
        }

        .assigned-orders-loading {
            padding: 16px;
        }

        .assigned-skeleton-row {
            height: 46px;
            border-radius: 6px;
            margin-bottom: 10px;
            background: linear-gradient(90deg, #f2f4f7 25%, #e9edf5 37%, #f2f4f7 63%);
            background-size: 400% 100%;
            animation: assigned-skeleton 1.1s ease infinite;
        }

        .assigned-empty-state {
            padding: 48px 16px;
            text-align: center;
            color: #64748b;
        }

        .assigned-empty-state i {
            font-size: 40px;
            color: #94a3b8;
        }

        @keyframes assigned-skeleton {
            0% { background-position: 100% 50%; }
            100% { background-position: 0 50%; }
        }

        @media (max-width: 768px) {
            .assigned-orders-table th,
            .assigned-orders-table td {
                min-width: 160px;
            }
        }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('assignedOrdersFilters');
            const rows = document.getElementById('assignedOrdersRows');
            const skeleton = document.getElementById('assignedOrdersSkeleton');
            const empty = document.getElementById('assignedOrdersEmpty');
            const info = document.getElementById('assignedOrdersInfo');
            const pagination = document.getElementById('assignedOrdersPagination');
            const pageInput = document.getElementById('assignedOrdersPage');
            const sortInput = document.getElementById('assignedOrdersSort');
            const directionInput = document.getElementById('assignedOrdersDirection');
            const selectAll = document.getElementById('assignedOrdersSelectAll');
            const actionModal = document.getElementById('assignedActionModal');
            let searchTimer = null;

            function selectedIds() {
                return Array.from(document.querySelectorAll('.assigned-order-checkbox:checked')).map((checkbox) => checkbox.value);
            }

            function showLoading(show) {
                skeleton.classList.toggle('d-none', !show);
            }

            function escapeHtml(value) {
                return String(value ?? '').replace(/[&<>"']/g, function(char) {
                    return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[char];
                });
            }

            function actionButton(label, icon, action, row, className = 'btn-outline-secondary') {
                return `<button type="button" class="btn btn-sm ${className} assigned-row-action" data-action="${action}" data-order-id="${row.id}"><i class="${icon}"></i>${label}</button>`;
            }

            function renderRows(data) {
                rows.innerHTML = '';
                empty.classList.toggle('d-none', data.rows.length > 0);

                data.rows.forEach((row) => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td><input type="checkbox" class="form-check-input assigned-order-checkbox" value="${row.id}"></td>
                        <td><a href="${row.order_url}" class="fw-semibold">${escapeHtml(row.order_number)}</a></td>
                        <td>${escapeHtml(row.customer_name)}</td>
                        <td>${escapeHtml(row.mobile)}</td>
                        <td>${escapeHtml(row.order_value)}</td>
                        <td><span class="badge bg-${row.payment_class}">${escapeHtml(row.payment_status)}</span></td>
                        <td><span class="badge bg-${row.order_class}">${escapeHtml(row.order_status)}</span></td>
                        <td>${escapeHtml(row.followup_status)}</td>
                        <td>${escapeHtml(row.assigned_staff)}</td>
                        <td>${escapeHtml(row.last_followup_date)}</td>
                        <td>${escapeHtml(row.next_followup_date)}</td>
                        <td><span class="badge bg-${row.priority_class}">${escapeHtml(row.priority)}</span></td>
                        <td class="text-end">
                            <div class="d-flex justify-content-end gap-1 flex-wrap">
                                <a href="${row.order_url}" class="btn btn-sm btn-outline-primary"><i class="ti ti-eye"></i>View</a>
                                ${actionButton('Call', 'ti ti-phone me-1', 'call', row)}
                                <a href="${row.payment_link_url}" class="btn btn-sm btn-outline-success"><i class="ti ti-link me-1"></i>Send Payment Link</a>
                                ${actionButton('Remark', 'ti ti-message-2 me-1', 'remark', row)}
                                ${actionButton('Reassign', 'ti ti-user-share me-1', 'reassign', row)}
                                ${actionButton('Convert', 'ti ti-circle-check me-1', 'convert', row, 'btn-outline-info')}
                                ${actionButton('Cancel', 'ti ti-circle-x me-1', 'cancel', row, 'btn-outline-danger')}
                            </div>
                        </td>
                    `;
                    rows.appendChild(tr);
                });

                selectAll.checked = false;
            }

            function renderPagination(pager) {
                const from = pager.from || 0;
                const to = pager.to || 0;
                info.textContent = `Showing ${from} to ${to} of ${pager.total} results`;
                pagination.innerHTML = '';

                pager.links.forEach((link) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = `btn btn-sm ${link.active ? 'btn-primary' : 'btn-outline-secondary'}`;
                    button.innerHTML = link.label;
                    button.disabled = !link.url;
                    button.addEventListener('click', function() {
                        const url = new URL(link.url);
                        pageInput.value = url.searchParams.get('page') || '1';
                        fetchGrid();
                    });
                    pagination.appendChild(button);
                });
            }

            function params() {
                return new URLSearchParams(new FormData(form));
            }

            function syncUrl(query) {
                const url = new URL(window.location.href);
                url.search = query.toString();
                window.history.replaceState({}, '', url);
            }

            function fetchGrid() {
                const query = params();
                showLoading(true);
                syncUrl(query);

                fetch(`${window.location.pathname}?${query.toString()}`, {
                    headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
                })
                    .then((response) => response.json())
                    .then((data) => {
                        renderRows(data);
                        renderPagination(data.pagination);
                    })
                    .finally(() => showLoading(false));
            }

            form.addEventListener('submit', function(event) {
                event.preventDefault();
                pageInput.value = '1';
                fetchGrid();
            });

            form.querySelectorAll('select, input[type="date"]').forEach((input) => {
                input.addEventListener('change', function() {
                    pageInput.value = '1';
                    fetchGrid();
                });
            });

            form.querySelector('[name="search"]').addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function() {
                    pageInput.value = '1';
                    fetchGrid();
                }, 350);
            });

            document.getElementById('assignedOrdersReset').addEventListener('click', function() {
                form.reset();
                pageInput.value = '1';
                sortInput.value = 'date';
                directionInput.value = 'desc';
                fetchGrid();
            });

            document.getElementById('assignedOrdersRefresh').addEventListener('click', fetchGrid);

            document.querySelectorAll('.assigned-sort').forEach((button) => {
                button.addEventListener('click', function() {
                    const nextSort = button.dataset.sort;
                    directionInput.value = sortInput.value === nextSort && directionInput.value === 'asc' ? 'desc' : 'asc';
                    sortInput.value = nextSort;
                    pageInput.value = '1';
                    fetchGrid();
                });
            });

            selectAll.addEventListener('change', function() {
                document.querySelectorAll('.assigned-order-checkbox').forEach((checkbox) => {
                    checkbox.checked = selectAll.checked;
                });
            });

            document.addEventListener('click', function(event) {
                const rowButton = event.target.closest('.assigned-row-action');
                const bulkButton = event.target.closest('.assigned-bulk-action');

                if (!rowButton && !bulkButton) {
                    return;
                }

                const action = rowButton?.dataset.action || bulkButton?.dataset.action;
                const title = action.replaceAll('_', ' ').replace(/\b\w/g, (char) => char.toUpperCase());
                document.getElementById('assignedActionTitle').textContent = `${title} ${rowButton ? 'Order' : `(${selectedIds().length} selected)`}`;
                document.getElementById('assignedActionOrderId').value = rowButton?.dataset.orderId || selectedIds().join(',');
                actionModal.querySelector('.assigned-action-staff').classList.toggle('d-none', !['assign', 'reassign'].includes(action));
                actionModal.querySelector('.assigned-action-followup').classList.toggle('d-none', action !== 'followup');
                bootstrap.Modal.getOrCreateInstance(actionModal).show();
            });

            fetchGrid();
        });
    </script>
@endsection
