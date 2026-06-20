@props([
    'headers' => [],
    'rows' => [],
    'actions' => [],
])

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0">
                <thead class="thead-light">
                    <tr>
                        @foreach ($headers as $header)
                            <th>{{ $header }}</th>
                        @endforeach
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            @foreach ($row as $value)
                                @php
                                    $displayValue = $value instanceof \BackedEnum ? $value->value : $value;
                                @endphp
                                <td>
                                    @if ($loop->last)
                                        <span class="badge bg-primary-transparent text-primary">{{ str((string) $displayValue)->replace(['_', '-'], ' ')->title() }}</span>
                                    @else
                                        {{ $displayValue ?? '-' }}
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-end">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" type="button">
                                        Action
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end">
                                        @foreach ($actions as $action)
                                            <button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#quickActionModal">
                                                <i class="{{ $action['icon'] }} me-2"></i>{{ $action['label'] }}
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($headers) + 1 }}" class="text-center text-muted py-4">
                                No records available for this module yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
