<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const SOURCES = [
        'shopify' => 'Shopify',
        'ivr' => 'IVR',
        'manual' => 'Manual',
        'whatsapp' => 'WhatsApp',
        'website' => 'Website',
    ];

    public const STATUSES = [
        'new' => 'New',
        'assigned' => 'Assigned',
        'follow_up' => 'Follow Up',
        'payment_pending' => 'Payment Pending',
        'partial_paid' => 'Partial Paid',
        'converted' => 'Converted to Order',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    public const PAYMENT_STATUSES = [
        'pending' => 'Pending',
        'pay_later' => 'Pay Later',
        'partial_paid' => 'Partial Paid',
        'paid' => 'Paid',
        'failed' => 'Failed',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source_payload' => 'array',
            'assigned_at' => 'datetime',
            'followup_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function ivrCall(): BelongsTo
    {
        return $this->belongsTo(IvrCall::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class);
    }

    public function followups(): HasMany
    {
        return $this->hasMany(LeadFollowup::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', ['converted', 'rejected', 'cancelled']);
    }
}
