<?php

namespace App\Models;

use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $channel_id
 * @property ShipmentStatus|string|null $current_status
 * @property Carbon|null $current_status_at
 */
class Shipment extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'current_status' => ShipmentStatus::class,
            'pickup_scheduled_at' => 'datetime',
            'current_status_at' => 'datetime',
            'expected_delivery_date' => 'date',
            'delivered_date' => 'date',
            'rto_date' => 'date',
            'last_synced_at' => 'datetime',
            'raw_response' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<EcommerceChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(EcommerceChannel::class, 'channel_id');
    }

    /**
     * @return HasMany<ShipmentTrackingEvent, $this>
     */
    public function trackingEvents(): HasMany
    {
        return $this->hasMany(ShipmentTrackingEvent::class)->latest('event_time');
    }

    /**
     * @return HasMany<ShipmentException, $this>
     */
    public function exceptions(): HasMany
    {
        return $this->hasMany(ShipmentException::class);
    }
}
