<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IvrAgentProfile extends Model
{
    protected $guarded = [];

    // Round-robin fallback assignment orders agents by last_assigned_at to pick
    // whoever waited longest. Eloquent's default date format is whole-second, so
    // agents assigned within the same second would tie and rotation would stop
    // being fair under bursty call volume. Microsecond precision here matches the
    // TIMESTAMP(6) column added for last_assigned_at.
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'last_assigned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<IvrCall, $this>
     */
    public function calls(): HasMany
    {
        return $this->hasMany(IvrCall::class, 'assigned_to', 'user_id');
    }
}
