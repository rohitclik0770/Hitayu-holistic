@php
    $summary = $summary ?? [];
    $summaryCards = [
        ['Queue Calls', $summary['queue_calls'] ?? 0, 'Open calls', 'ti ti-phone-call', 'bg-primary'],
        ['Missed', $summary['missed'] ?? 0, 'Filtered calls', 'ti ti-phone-off', 'bg-danger'],
        ['Answered', $summary['answered'] ?? 0, 'Filtered calls', 'ti ti-phone-check', 'bg-success'],
        ['Handled', $summary['handled'] ?? 0, 'Filtered calls', 'ti ti-circle-check', 'bg-info'],
        ['Not handled', $summary['not_handled'] ?? 0, 'Assigned but not handled', 'ti ti-alert-circle', 'bg-warning'],
        ['Payment pending', $summary['payment_pending'] ?? 0, 'Orders unpaid', 'ti ti-hourglass-low', 'bg-warning'],
        ['Payment Done', $summary['payment_done'] ?? 0, 'Paid / partial', 'ti ti-circle-check-filled', 'bg-success'],
        ['Pay Later', $summary['pay_later'] ?? 0, 'COD actions', 'ti ti-clock-dollar', 'bg-warning'],
        ['Paid Partially', $summary['paid_partially'] ?? 0, 'Partially paid orders', 'ti ti-wallet', 'bg-info'],
        ['Payment Link generated', $summary['payment_link_generated'] ?? 0, 'Pay now / partial', 'ti ti-credit-card', 'bg-primary'],
        ['Follow up', $summary['follow_up'] ?? 0, 'Follow-up actions', 'ti ti-calendar-time', 'bg-secondary'],
        ['Cancelled', $summary['cancelled'] ?? 0, 'Cancelled calls', 'ti ti-circle-x', 'bg-danger'],
        ['Executives', $summary['available_executives'] ?? 0, 'Available now', 'ti ti-user-check', 'bg-teal'],
    ];
@endphp

<div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-2 mb-3 ivr-queue-summary">
    @foreach ($summaryCards as [$label, $value, $hint, $icon, $color])
        <div class="col d-flex">
            <div class="card ivr-stat-card w-100">
                <div class="card-body d-flex align-items-center gap-2">
                    <span class="ivr-stat-icon {{ $color }}"><i class="{{ $icon }}"></i></span>
                    <div class="min-w-0">
                        <p class="mb-1">{{ $label }}</p>
                        <h5 class="mb-0">{{ number_format($value) }}</h5>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>
