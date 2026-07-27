<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentLink;

class PaymentService
{
    public function createPaymentLink(Order $order, string $provider, string $url, ?float $amount = null): PaymentLink
    {
        return PaymentLink::create([
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'provider' => $provider,
            'url' => $url,
            'amount' => $amount ?? $order->grand_total,
            'status' => 'created',
            'expires_at' => now()->addHours(3),
        ]);
    }
}
