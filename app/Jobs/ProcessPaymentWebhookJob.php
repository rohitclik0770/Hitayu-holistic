<?php

namespace App\Jobs;

use App\Models\PaymentWebhookEvent;
use App\Services\PaymentGatewayService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessPaymentWebhookJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $paymentWebhookEventId) {}

    public function handle(PaymentGatewayService $service): void
    {
        $service->process(PaymentWebhookEvent::findOrFail($this->paymentWebhookEventId));
    }
}
