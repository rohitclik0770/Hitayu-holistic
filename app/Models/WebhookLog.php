<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $channel_id
 * @property string|null $request_method
 * @property string|null $request_url
 * @property array<string, mixed> $payload
 * @property array<string, mixed>|null $headers
 * @property string|null $raw_body
 * @property string|null $status
 * @property Carbon|null $processed_at
 */
class WebhookLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EcommerceChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(EcommerceChannel::class, 'channel_id');
    }
}
