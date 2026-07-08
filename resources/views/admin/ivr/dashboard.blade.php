@extends('admin.layouts.app')

@section('page-title', 'IVR Calling')
@section('page-subtitle', '')

@section('page-actions')
    <a href="{{ route('ecommerce.calling-queue') }}" class="btn btn-primary"><i class="ti ti-headset me-1"></i>Open Calling Queue</a>
@endsection

@section('content')
    @include('admin.partials.channel-dashboard-styles')

    <div id="ivrDashboardContent">
        @include('admin.ivr.dashboard-content')
    </div>

    <script>
        // The dashboard is pure display (no forms/modals bound to it), so on any
        // change it just reloads the page rather than patching the DOM in place.
        (function () {
            const pollUrl = window.location.href;
            let lastHtml = null;
            let polling = false;
            let pollTimer = null;

            function poll() {
                if (polling || document.hidden) return;
                polling = true;

                fetch(pollUrl, {
                    headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                })
                    .then((response) => (response.ok ? response.json() : null))
                    .then((data) => {
                        if (!data || !data.html) return;

                        if (lastHtml !== null && data.html !== lastHtml) {
                            window.location.reload();
                            return;
                        }

                        lastHtml = data.html;
                    })
                    .catch(() => {})
                    .finally(() => {
                        polling = false;
                    });
            }

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) poll();
            });

            pollTimer = setInterval(poll, 10000);
            window.addEventListener('beforeunload', () => clearInterval(pollTimer));
        })();
    </script>
@endsection
