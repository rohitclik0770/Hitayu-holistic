<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'raw_payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function trackingReference(): string
    {
        return (string) ($this->provider_payment_id ?: $this->provider_order_id ?: $this->id);
    }

    public function trackingSummary(): string
    {
        $references = [];

        if ($this->provider_payment_id) {
            $references[] = str($this->provider)->upper().' Payment ID: '.$this->provider_payment_id;
        }

        if ($this->provider_order_id && $this->provider_order_id !== $this->provider_payment_id) {
            $references[] = str($this->provider)->upper().' Txn ID: '.$this->provider_order_id;
        }

        return implode(' | ', $references) ?: 'Payment #'.$this->id;
    }
}
