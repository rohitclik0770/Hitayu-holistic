<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEditHistory extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'previous_total' => 'decimal:2',
            'new_total' => 'decimal:2',
            'previous_shipping_total' => 'decimal:2',
            'new_shipping_total' => 'decimal:2',
            'previous_discount_total' => 'decimal:2',
            'new_discount_total' => 'decimal:2',
            'previous_tax_total' => 'decimal:2',
            'new_tax_total' => 'decimal:2',
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
            'change_summary' => 'array',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
