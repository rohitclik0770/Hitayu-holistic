<?php

namespace App\Repositories\Eloquent;

use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class EloquentNotificationRepository implements NotificationRepositoryInterface
{
    public function templates(): Collection
    {
        return NotificationTemplate::orderBy('channel')
            ->orderBy('event')
            ->get()
            ->toBase();
    }

    public function logs(int $perPage): LengthAwarePaginator
    {
        return NotificationLog::with(['order', 'customer'])
            ->latest()
            ->paginate($perPage);
    }
}
