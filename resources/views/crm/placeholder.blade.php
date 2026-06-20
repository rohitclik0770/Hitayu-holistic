@extends('layout.main')

@section('main-section')
    @push('title')
        <title>{{ $title ?? 'Module' }}</title>
    @endpush

    <div class="page-wrapper">
        <div class="content">
            <div class="page-header">
                <div class="add-item d-flex">
                    <div class="page-title">
                        <h4 class="fw-bold">{{ $title ?? 'Module' }}</h4>
                        <h6>Reserved CRM module.</h6>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body text-center py-5">
                    <h4 class="mb-2">{{ $title ?? 'Module' }}</h4>
                    <p class="text-muted mb-0">This route is reserved so the migrated theme can render while the full module is implemented.</p>
                </div>
            </div>
        </div>
    </div>
@endsection
