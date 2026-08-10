<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property OrderStatus|string|null $status
 * @property PaymentStatus|string|null $payment_status
 * @property string|null $source
 * @property array<int, string>|null $tags
 * @property array<string, mixed>|null $raw_payload
 * @property int|null $assigned_to
 * @property int|null $channel_id
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'tags' => 'array',
            'raw_payload' => 'array',
            'ordered_at' => 'datetime',
            'assigned_at' => 'datetime',
            'is_duplicate' => 'boolean',
            'is_fraud_flagged' => 'boolean',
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
     * @return BelongsTo<EcommerceChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(EcommerceChannel::class, 'channel_id');
    }

    /**
     * @return BelongsTo<CustomerAddress, $this>
     */
    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'shipping_address_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /**
     * @return HasMany<OrderEditHistory, $this>
     */
    public function editHistories(): HasMany
    {
        return $this->hasMany(OrderEditHistory::class);
    }

    /**
     * @return HasOne<Shipment, $this>
     */
    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<PaymentRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    public function collectedAmount(): float
    {
        return round((float) $this->payments()
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Authorized->value])
            ->sum('amount'), 2);
    }

    public function paidBaselineAmount(): float
    {
        $collected = $this->collectedAmount();

        if ($collected > 0.01) {
            return $collected;
        }

        $paymentStatus = $this->payment_status instanceof PaymentStatus
            ? $this->payment_status->value
            : (string) $this->payment_status;

        if (! in_array($paymentStatus, [PaymentStatus::Paid->value, PaymentStatus::Authorized->value], true)) {
            return 0.0;
        }

        $importedItemTotal = $this->relationLoaded('items')
            ? (float) $this->items->sum('line_total')
            : (float) $this->items()->sum('line_total');

        return round(max((float) $this->grand_total, $importedItemTotal), 2);
    }

    public function pendingAmount(): float
    {
        return round(max(0, (float) $this->grand_total - $this->collectedAmount()), 2);
    }

    /**
     * @return HasMany<PaymentLink, $this>
     */
    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class);
    }

    /**
     * @return HasMany<IvrCall, $this>
     */
    public function ivrCalls(): HasMany
    {
        return $this->hasMany(IvrCall::class);
    }

    /**
     * @return HasMany<IvrCallAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(IvrCallAction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<OrderAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(OrderAssignment::class);
    }

    /**
     * @return HasMany<OrderFollowup, $this>
     */
    public function followups(): HasMany
    {
        return $this->hasMany(OrderFollowup::class);
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [OrderStatus::Delivered->value, OrderStatus::Cancelled->value, OrderStatus::Refunded->value]);
    }

    /**
     * Orders whose customer has no email or phone can't be followed up on
     * (typically checkouts abandoned before any contact detail was entered),
     * so they should be excluded from abandoned-order listings and stats.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeHasContactInfo(Builder $query): Builder
    {
        return $query->whereHas('customer', function (Builder $query): void {
            $query
                ->where(fn (Builder $query): Builder => $query->whereNotNull('email')->where('email', '!=', ''))
                ->orWhere(fn (Builder $query): Builder => $query->whereNotNull('phone')->where('phone', '!=', ''));
        });
    }
}
