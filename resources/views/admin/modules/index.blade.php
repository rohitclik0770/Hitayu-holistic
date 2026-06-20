@extends('admin.layouts.app')

@section('page-title', $title)
@section('page-subtitle', $subtitle)

@section('page-actions')
    @foreach ($actions as $action)
        <button type="button" class="btn btn-{{ $loop->first ? 'primary' : 'outline-primary' }}" data-bs-toggle="modal" data-bs-target="#quickActionModal">
            <i class="{{ $action['icon'] }} me-1"></i>{{ $action['label'] }}
        </button>
    @endforeach
@endsection

@section('content')
    <div class="row">
        @foreach ($cards as $card)
            <x-admin.stat-card :label="$card['label']" :value="$card['value']" :icon="$card['icon']" :color="$card['color']" />
        @endforeach
    </div>

    <x-admin.filter-card :filters="$filters" />
    <x-admin.module-table :headers="$headers" :rows="$rows" :actions="$actions" />
@endsection

@section('modals')
    <div class="modal fade" id="quickActionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ $title }} Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea class="form-control" rows="4" placeholder="Enter mandatory remarks before submitting workflow action"></textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Follow-up / Schedule Date</label>
                        <input type="datetime-local" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary">Save Action</button>
                </div>
            </div>
        </div>
    </div>
@endsection
