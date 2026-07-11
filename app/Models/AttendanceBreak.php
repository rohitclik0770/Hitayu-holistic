<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $attendance_id
 * @property string $type
 * @property Carbon $start_time
 * @property Carbon|null $end_time
 */
class AttendanceBreak extends Model
{
    protected $table = 'attendance_breaks';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'start_latitude' => 'float',
            'start_longitude' => 'float',
            'start_accuracy' => 'float',
            'end_time' => 'datetime',
            'end_latitude' => 'float',
            'end_longitude' => 'float',
            'end_accuracy' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
