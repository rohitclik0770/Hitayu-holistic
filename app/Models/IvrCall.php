<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $status
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $assigned_at
 * @property Carbon|null $handled_at
 * @property array|null $raw_payload
 */
class IvrCall extends Model
{
    protected $guarded = [];

    /**
     * @return list<string>
     */
    public static function missedStatuses(): array
    {
        return ['missed', 'no-answer', 'busy', 'failed'];
    }

    /**
     * @return list<string>
     */
    public static function answeredStatuses(): array
    {
        return ['answered', 'completed', 'connected'];
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'assigned_at' => 'datetime',
            'handled_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function fallbackFrom(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fallback_from');
    }

    /**
     * @return HasMany<IvrCallAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(IvrCallAction::class);
    }

    /**
     * @return HasOne<SupportTicket, $this>
     */
    public function supportTicket(): HasOne
    {
        return $this->hasOne(SupportTicket::class)->withTrashed();
    }
}
