<?php

namespace App\Services;

use App\Http\Requests\WebhookRequest;
use App\Models\WebhookLog;

class WebhookService
{
    public function __construct(
        private readonly WebhookLogService $webhookLogService,
    ) {}

    public function record(WebhookRequest $request, string $provider, string $topic): WebhookLog
    {
        return $this->webhookLogService->record($request, $provider, $topic);
    }
}
