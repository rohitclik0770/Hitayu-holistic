@php
    $selected = (string) ($selectedChannelId ?? '');
    $hiddenFields = $hiddenFields ?? [];
    $selectId = $selectId ?? 'pageChannelFilter';
@endphp

<form method="GET" action="{{ $action }}" class="d-flex align-items-center gap-2 bg-white border rounded px-2 py-1 shadow-sm">
    @foreach ($hiddenFields as $name => $value)
        @if ($value !== null && $value !== '')
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach
    <label for="{{ $selectId }}" class="mb-0 small fw-semibold text-muted text-nowrap">
        <i class="ti ti-building-store me-1 text-primary"></i>Channel
    </label>
    <select id="{{ $selectId }}" name="channel_id" class="form-select border-0 bg-light fw-semibold" style="min-width: 210px;" onchange="this.form.submit()">
        <option value="">All Channels</option>
        @foreach ($channelOptions as $channel)
            <option value="{{ $channel->id }}" @selected($selected === (string) $channel->id)>
                {{ $channel->displayName() }}
            </option>
        @endforeach
    </select>
</form>
