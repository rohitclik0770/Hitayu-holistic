<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\AttendanceRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

class EloquentAttendanceRepository implements AttendanceRepositoryInterface
{
    public function todayForUser(User $user, CarbonInterface $date): ?stdClass
    {
        if (! Schema::hasTable('attendance')) {
            return null;
        }

        return DB::table('attendance')
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', $date)
            ->first();
    }
}
