@extends('layout.main')

@section('main-section')
    @push('title')
        <title>Notifications</title>
    @endpush

    <div class="page-wrapper">
        <div class="content">
            <div class="page-header">
                <div class="add-item d-flex">
                    <div class="page-title">
                        <h4 class="fw-bold">Notifications</h4>
                        <h6>WhatsApp/SMS templates and delivery logs.</h6>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-xl-5">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Templates</h5></div>
                        <div class="card-body">
                            @forelse ($templates as $template)
                                <div class="border-bottom pb-2 mb-2">
                                    <strong>{{ strtoupper($template->channel) }} / {{ str($template->event)->replace('_', ' ')->title() }}</strong>
                                    <div class="text-muted small">{{ $template->name }}</div>
                                </div>
                            @empty
                                <p class="text-muted mb-0">No templates configured.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-xl-7">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Message Logs</h5></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Channel</th>
                                            <th>Event</th>
                                            <th>Recipient</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($logs as $log)
                                            <tr>
                                                <td>{{ strtoupper($log->channel) }}</td>
                                                <td>{{ str($log->event)->replace('_', ' ')->title() }}</td>
                                                <td>{{ $log->recipient ?? '-' }}</td>
                                                <td><span class="badge bg-light text-dark">{{ str($log->status)->title() }}</span></td>
                                                <td>{{ $log->created_at->format('d M Y h:i A') }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-4">No notification logs yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer">{{ $logs->links() }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
