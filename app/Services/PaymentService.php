<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentLink;

class PaymentService
{
    public function createPaymentLink(Order $order, string $provider, string $url): PaymentLink
    {
        return PaymentLink::create([
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'provider' => $provider,
            'url' => $url,
            'amount' => $order->grand_total,
            'status' => 'created',
            'due_at' => now()->addDays(3)->endOfDay(),
            'expires_at' => now()->addDays(7)->endOfDay(),
        ]);
    }
}
