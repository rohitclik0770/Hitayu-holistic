<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IvrAgentProfile extends Model
{
    use BelongsToTenant;

    protected $guarded = [];
    /**
     * @property int|null $open_calls_count
     */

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
