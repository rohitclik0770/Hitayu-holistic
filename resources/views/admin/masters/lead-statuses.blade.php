@extends('admin.layouts.app')

@section('page-title', 'Lead Status Master')
@section('page-subtitle', 'Create and update lead pipeline statuses used in Lead Management.')

@section('page-actions')
    <button type="button" class="btn btn-primary" id="addLeadStatus">
        <i class="ti ti-circle-plus me-1"></i>Add Status
    </button>
@endsection

@section('content')
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Sort</th>
                            <th>Code</th>
                            <th>Label</th>
                            <th>Color</th>
                            <th>System</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($statuses as $status)
                            <tr>
                                <td>{{ $status->sort_order }}</td>
                                <td><code>{{ $status->code }}</code></td>
                                <td class="fw-semibold">{{ $status->label }}</td>
                                <td><span class="badge bg-{{ $status->color ?: 'primary' }}">{{ $status->color ?: 'primary' }}</span></td>
                                <td>{{ $status->is_system ? 'Yes' : 'No' }}</td>
                                <td><span class="badge bg-{{ $status->is_active ? 'success' : 'secondary' }}">{{ $status->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="text-end">
                                    <button type="button"
                                        class="btn btn-sm btn-outline-primary editLeadStatus"
                                        data-status='@json($status)'>
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No lead statuses configured.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <div class="modal fade" id="leadStatusModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('masters.lead-statuses.store') }}">
                @csrf
                <input type="hidden" name="id">
                <div class="modal-header">
                    <h5 class="modal-title" id="leadStatusModalTitle">Add Lead Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Code</label>
                            <input type="text" name="code" class="form-control" placeholder="follow_up" required>
                            <small class="text-muted">Use lowercase letters, numbers and underscore.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Label</label>
                            <input type="text" name="label" class="form-control" placeholder="Follow Up" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Color</label>
                            <select name="color" class="form-select">
                                @foreach ($colors as $color)
                                    <option value="{{ $color }}">{{ str($color)->title() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control" value="100" min="1" max="999">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Active</label>
                            <select name="is_active" class="form-select">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Status</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modalElement = document.getElementById('leadStatusModal');
            const form = modalElement.querySelector('form');
            const title = document.getElementById('leadStatusModalTitle');

            document.getElementById('addLeadStatus').addEventListener('click', function() {
                form.reset();
                form.querySelector('[name=id]').value = '';
                title.textContent = 'Add Lead Status';
                bootstrap.Modal.getOrCreateInstance(modalElement).show();
            });

            document.querySelectorAll('.editLeadStatus').forEach(function(button) {
                button.addEventListener('click', function() {
                    const status = JSON.parse(button.dataset.status || '{}');
                    form.querySelector('[name=id]').value = status.id || '';
                    form.querySelector('[name=code]').value = status.code || '';
                    form.querySelector('[name=label]').value = status.label || '';
                    form.querySelector('[name=color]').value = status.color || 'primary';
                    form.querySelector('[name=sort_order]').value = status.sort_order || 100;
                    form.querySelector('[name=is_active]').value = status.is_active ? '1' : '0';
                    title.textContent = 'Update Lead Status';
                    bootstrap.Modal.getOrCreateInstance(modalElement).show();
                });
            });
        });
    </script>
@endsection
