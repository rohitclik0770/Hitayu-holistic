<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourierPartner extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rating' => 'float',
            'cod_supported' => 'boolean',
            'prepaid_supported' => 'boolean',
            'is_active' => 'boolean',
            'meta' => 'array',
        ];
    }
}
