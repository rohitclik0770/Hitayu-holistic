<?php

namespace App\Services;

use App\DTOs\NotificationIndexData;
use App\Repositories\Contracts\NotificationRepositoryInterface;

class NotificationReadService
{
    public function __construct(
        private readonly NotificationRepositoryInterface $notificationRepository,
    ) {}

    public function indexData(): NotificationIndexData
    {
        return new NotificationIndexData(
            templates: $this->notificationRepository->templates(),
            logs: $this->notificationRepository->logs(20),
        );
    }
}
