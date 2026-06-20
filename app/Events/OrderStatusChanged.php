<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderStatusChanged
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly Order $order,
        public readonly ?string $fromStatus,
        public readonly string $toStatus,
        public readonly ?string $note,
        public readonly array $meta = [],
        public readonly ?int $causerId = null,
    ) {}
}
