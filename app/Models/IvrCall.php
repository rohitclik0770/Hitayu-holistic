<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class IvrCall extends Model
{
    protected $guarded = [];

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
