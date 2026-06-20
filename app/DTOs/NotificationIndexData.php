<?php

namespace App\DTOs;

use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final readonly class NotificationIndexData
{
    /**
     * @param  Collection<int, NotificationTemplate>  $templates
     * @param  LengthAwarePaginator<int, NotificationLog>  $logs
     */
    public function __construct(
        public Collection $templates,
        public LengthAwarePaginator $logs,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toViewData(): array
    {
        return [
            'templates' => $this->templates,
            'logs' => $this->logs,
        ];
    }
}
