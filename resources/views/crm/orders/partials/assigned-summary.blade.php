@php
    $latestIvrCall = $order->ivrCalls->first();
@endphp

<div>{{ $order->assignee?->name ?? 'Unassigned' }}</div>
@if ($order->assigned_at)
    <div class="text-muted small">{{ $order->assigned_at->format('d M Y') }}</div>
@endif
@if ($latestIvrCall && ! $latestIvrCall->handled_at)
    <div class="text-primary small">IVR {{ str($latestIvrCall->status ?: 'pending')->title() }}</div>
@endif
