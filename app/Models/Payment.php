<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /**
     * @return HasMany<PaymentRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    public function trackingReference(): string
    {
        return (string) ($this->provider_payment_id ?: $this->provider_order_id ?: $this->id);
    }

    public function mihpayid(): string
    {
        return (string) ($this->provider_payment_id ?: data_get($this->raw_payload, 'mihpayid', ''));
    }

    public function bankReferenceNumber(): string
    {
        return (string) (
            data_get($this->raw_payload, 'bank_ref_num')
            ?: data_get($this->raw_payload, 'bank_ref_no')
            ?: data_get($this->raw_payload, 'bank_ref')
            ?: data_get($this->raw_payload, 'bank_reference')
            ?: ''
        );
    }

    public function trackingSummary(): string
    {
        $references = [];

        if ($this->mihpayid() !== '') {
            $references[] = str($this->provider)->upper().' mihpayid: '.$this->mihpayid();
        }

        if ($this->provider_order_id && $this->provider_order_id !== $this->provider_payment_id) {
            $references[] = str($this->provider)->upper().' Txn ID: '.$this->provider_order_id;
        }

        if ($this->bankReferenceNumber() !== '') {
            $references[] = 'Bank Ref: '.$this->bankReferenceNumber();
        }

        return implode(' | ', $references) ?: 'Payment #'.$this->id;
    }
}
