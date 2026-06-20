<?php

namespace App\Repositories\Contracts;

use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface NotificationRepositoryInterface
{
    /**
     * @return Collection<int, NotificationTemplate>
     */
    public function templates(): Collection;

    /**
     * @return LengthAwarePaginator<int, NotificationLog>
     */
    public function logs(int $perPage): LengthAwarePaginator;
}
