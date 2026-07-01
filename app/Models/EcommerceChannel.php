<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EcommerceChannel extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'domain_aliases' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'channel_id');
    }

    public function displayName(): string
    {
        return $this->name ?: str($this->code)->replace(['-', '_'], ' ')->title()->toString();
    }
}
