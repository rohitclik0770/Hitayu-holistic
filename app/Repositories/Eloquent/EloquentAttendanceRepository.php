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

    public function openBreakForUser(User $user, CarbonInterface $date): ?stdClass
    {
        if (! Schema::hasTable('attendance_breaks') || ! Schema::hasTable('attendance')) {
            return null;
        }

        return DB::table('attendance_breaks')
            ->join('attendance', 'attendance.id', '=', 'attendance_breaks.attendance_id')
            ->where('attendance.user_id', $user->id)
            ->whereDate('attendance.attendance_date', $date)
            ->whereNull('attendance_breaks.end_time')
            ->select('attendance_breaks.*')
            ->first();
    }
}
