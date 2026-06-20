<?php

namespace App\Services;

use App\DTOs\HeaderViewData;
use App\Models\User;
use App\Repositories\Contracts\AttendanceRepositoryInterface;

class HeaderViewDataService
{
    public function __construct(
        private readonly AttendanceRepositoryInterface $attendanceRepository,
    ) {}

    public function data(?User $user, bool $canUseAttendance): HeaderViewData
    {
        $attendanceButtonLabel = 'Start Day';
        $attendanceButtonType = 'day_start';
        $attendanceButtonDisabled = false;

        if ($user && $canUseAttendance) {
            $todayAttendanceRecord = $this->attendanceRepository->todayForUser($user, today());

            if ($todayAttendanceRecord?->check_in_time && ! $todayAttendanceRecord->check_out_time) {
                $attendanceButtonLabel = 'End Day';
                $attendanceButtonType = 'day_end';
            }

            if ($todayAttendanceRecord?->check_in_time && $todayAttendanceRecord->check_out_time) {
                $attendanceButtonLabel = 'Day Completed';
                $attendanceButtonDisabled = true;
            }
        }

        return new HeaderViewData(
            profileImage: $user && $user->img ? asset('uploads/users/'.$user->img) : asset('admin/images/avator1.jpg'),
            profileName: $user ? $user->name : 'User',
            profileRole: $user?->user_type ?: 'User',
            attendanceButtonLabel: $attendanceButtonLabel,
            attendanceButtonType: $attendanceButtonType,
            attendanceButtonDisabled: $attendanceButtonDisabled,
        );
    }
}
