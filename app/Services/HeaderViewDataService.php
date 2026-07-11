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
        $user?->loadMissing('roles');
        $profileRole = $user
            ? ($user->roles->pluck('label')->filter()->join(', ')
                ?: $user->roles->pluck('name')->filter()->join(', ')
                ?: 'User')
            : 'User';
        $attendanceButtonLabel = 'Start Day';
        $attendanceButtonType = 'day_start';
        $attendanceButtonDisabled = false;
        $breakButtonVisible = false;
        $breakButtonLabel = 'Start Break';
        $breakButtonAction = 'start';

        if ($user && $canUseAttendance) {
            $todayAttendanceRecord = $this->attendanceRepository->todayForUser($user, today());

            if ($todayAttendanceRecord?->check_in_time && ! $todayAttendanceRecord->check_out_time) {
                $attendanceButtonLabel = 'End Day';
                $attendanceButtonType = 'day_end';
                $breakButtonVisible = true;

                $openBreak = $this->attendanceRepository->openBreakForUser($user, today());

                if ($openBreak) {
                    $breakButtonLabel = 'End Break';
                    $breakButtonAction = 'end';
                }
            }

            if ($todayAttendanceRecord?->check_in_time && $todayAttendanceRecord->check_out_time) {
                $attendanceButtonLabel = 'Day Completed';
                $attendanceButtonDisabled = true;
            }
        }

        return new HeaderViewData(
            profileImage: $user && $user->img ? asset('uploads/users/'.$user->img) : asset('admin/images/avator1.jpg'),
            profileName: $user ? $user->name : 'User',
            profileRole: $profileRole,
            attendanceButtonLabel: $attendanceButtonLabel,
            attendanceButtonType: $attendanceButtonType,
            attendanceButtonDisabled: $attendanceButtonDisabled,
            breakButtonVisible: $breakButtonVisible,
            breakButtonLabel: $breakButtonLabel,
            breakButtonAction: $breakButtonAction,
        );
    }
}
