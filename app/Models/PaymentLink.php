<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class PaymentLink extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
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
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isExpired(): bool
    {
        $expiresAt = $this->expiresAt();

        return $expiresAt instanceof \DateTimeInterface
            && Carbon::now()->greaterThan($expiresAt)
            && ! in_array((string) $this->status, ['paid', 'failed', 'expired'], true);
    }

    public function effectiveStatus(): string
    {
        if ($this->isExpired()) {
            return 'expired';
        }

        return (string) ($this->status ?: 'created');
    }

    public function canOpenForPayment(): bool
    {
        return in_array($this->effectiveStatus(), ['created', 'sent'], true);
    }

    public function successfulPayment(): ?Payment
    {
        $linkId = (string) $this->link_id;

        if ($linkId === '') {
            return null;
        }

        return Payment::query()
            ->where('provider', (string) $this->provider)
            ->where('provider_order_id', $linkId)
            ->where('status', PaymentStatus::Paid->value)
            ->latest('id')
            ->first();
    }

    public function statusLabel(): string
    {
        return match ($this->effectiveStatus()) {
            'paid' => 'Payment Done',
            'failed' => 'Payment Failed',
            'expired' => 'Link Expired',
            'sent' => 'Payment Pending',
            'created' => 'Link Generated',
            default => str((string) $this->status)->replace(['_', '-'], ' ')->title()->toString(),
        };
    }

    public function statusClass(): string
    {
        return match ($this->effectiveStatus()) {
            'paid' => 'success',
            'failed', 'expired' => 'danger',
            'sent' => 'warning text-dark',
            'created' => 'info',
            default => 'secondary',
        };
    }

    public function providerReference(): string
    {
        return (string) ($this->link_id ?: 'Link #'.$this->id);
    }

    private function expiresAt(): ?\DateTimeInterface
    {
        $expiresAt = $this->expires_at;

        if ($expiresAt instanceof \DateTimeInterface) {
            return $expiresAt;
        }

        if (is_scalar($expiresAt) && (string) $expiresAt !== '') {
            return Carbon::parse((string) $expiresAt);
        }

        return null;
    }
}
