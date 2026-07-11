<?php

namespace App\Repositories\Contracts;

use App\Models\User;
use Carbon\CarbonInterface;
use stdClass;

interface AttendanceRepositoryInterface
{
    public function todayForUser(User $user, CarbonInterface $date): ?stdClass;

    public function openBreakForUser(User $user, CarbonInterface $date): ?stdClass;
}
