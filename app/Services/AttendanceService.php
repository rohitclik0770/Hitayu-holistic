<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceBreak;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AttendanceService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function punch(User $user, array $data): Attendance
    {
        $type = (string) $data['type'];
        $today = today();

        $attendance = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', $today)
            ->first() ?? new Attendance([
                'user_id' => $user->id,
                'attendance_date' => $today->toDateString(),
            ]);

        if ($type === 'day_start') {
            if ($attendance->exists && $attendance->check_in_time) {
                throw new InvalidArgumentException('You have already started your day.');
            }

            $attendance->fill([
                'check_in_time' => now(),
                'check_in_latitude' => $data['latitude'],
                'check_in_longitude' => $data['longitude'],
                'check_in_accuracy' => $data['accuracy'] ?? null,
                'check_in_location_name' => $data['location_name'] ?? null,
                'check_in_photo' => $this->storePhoto($user, 'check-in', (string) $data['photo']),
                'source' => $data['source'] ?? 'crm',
            ]);
        } else {
            if (! $attendance->exists || ! $attendance->check_in_time) {
                throw new InvalidArgumentException('You must start your day before ending it.');
            }

            if ($attendance->check_out_time) {
                throw new InvalidArgumentException('You have already ended your day.');
            }

            $attendance->fill([
                'check_out_time' => now(),
                'check_out_latitude' => $data['latitude'],
                'check_out_longitude' => $data['longitude'],
                'check_out_accuracy' => $data['accuracy'] ?? null,
                'check_out_location_name' => $data['location_name'] ?? null,
                'check_out_photo' => $this->storePhoto($user, 'check-out', (string) $data['photo']),
            ]);
        }

        $attendance->save();

        return $attendance;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function punchBreak(User $user, array $data): AttendanceBreak
    {
        $action = (string) $data['action'];
        $today = today();

        $attendance = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', $today)
            ->first();

        if (! $attendance || ! $attendance->check_in_time) {
            throw new InvalidArgumentException('You must start your day before taking a break.');
        }

        if ($attendance->check_out_time) {
            throw new InvalidArgumentException('You cannot take a break after ending your day.');
        }

        $openBreak = $attendance->breaks()->whereNull('end_time')->latest('start_time')->first();

        if ($action === 'start') {
            if ($openBreak) {
                throw new InvalidArgumentException('You are already on a break.');
            }

            return AttendanceBreak::create([
                'attendance_id' => $attendance->id,
                'type' => 'professional',
                'start_time' => now(),
                'start_latitude' => $data['latitude'],
                'start_longitude' => $data['longitude'],
                'start_accuracy' => $data['accuracy'] ?? null,
                'start_location_name' => $data['location_name'] ?? null,
            ]);
        }

        if (! $openBreak) {
            throw new InvalidArgumentException('You have not started a break yet.');
        }

        $openBreak->fill([
            'end_time' => now(),
            'end_latitude' => $data['latitude'],
            'end_longitude' => $data['longitude'],
            'end_accuracy' => $data['accuracy'] ?? null,
            'end_location_name' => $data['location_name'] ?? null,
        ])->save();

        return $openBreak;
    }

    private function storePhoto(User $user, string $label, string $dataUrl): string
    {
        if (! preg_match('/^data:image\/(png|jpe?g);base64,(?<data>.+)$/', $dataUrl, $matches)) {
            throw new InvalidArgumentException('The captured photo is invalid. Please try again.');
        }

        $extension = str_starts_with($matches[1], 'png') ? 'png' : 'jpg';
        $binary = base64_decode($matches['data'], true);

        if ($binary === false) {
            throw new InvalidArgumentException('The captured photo is invalid. Please try again.');
        }

        $directory = public_path('uploads/attendance');

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $filename = 'attendance-'.$user->id.'-'.$label.'-'.now()->format('Ymd-His').'-'.Str::random(8).'.'.$extension;

        File::put($directory.DIRECTORY_SEPARATOR.$filename, $binary);

        return $filename;
    }
}
