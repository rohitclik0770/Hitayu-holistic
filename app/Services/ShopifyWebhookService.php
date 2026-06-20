<?php

namespace App\Services;

use App\Jobs\ImportShopifyOrderJob;
use App\Jobs\ImportShopifyProductJob;
use App\Models\WebhookLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ShopifyWebhookService
{
    public function receive(Request $request, string $topic): WebhookLog
    {
        $payload = $this->requestPayload($request);
        $eventId = $this->eventId($request, $topic, $payload);

        $log = WebhookLog::firstOrCreate(
            ['provider' => 'shopify', 'topic' => $topic, 'event_id' => (string) $eventId],
            [
                'headers' => $request->headers->all(),
                'payload' => $payload,
                'status' => 'received',
            ]
        );

        if (! $this->isAuthentic($request)) {
            $log->update(['status' => 'rejected', 'error_message' => 'Invalid Shopify HMAC']);
            Log::warning('Rejected Shopify webhook with invalid HMAC.', ['topic' => $topic, 'event_id' => $eventId]);

            return $log;
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'orders/')) {
            ImportShopifyOrderJob::dispatch($log->id)->onQueue('shopify-webhooks');
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'products/')) {
            ImportShopifyProductJob::dispatch($log->id)->onQueue('shopify-webhooks');
        }

        return $log;
    }

    private function isAuthentic(Request $request): bool
    {
        $secret = config('services.shopify.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            return true;
        }

        $hmac = $request->header('X-Shopify-Hmac-Sha256');

        if (! $hmac) {
            return false;
        }

        $calculated = base64_encode(hash_hmac('sha256', $request->getContent(), $secret, true));

        return hash_equals($calculated, $hmac);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventId(Request $request, string $topic, array $payload): string
    {
        $eventId = $request->header('X-Shopify-Webhook-Id') ?? data_get($payload, 'id');

        if (is_scalar($eventId)) {
            return (string) $eventId;
        }

        return hash('sha256', $topic.json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(Request $request): array
    {
        $payload = [];

        foreach ($request->all() as $key => $value) {
            $payload[(string) $key] = $value;
        }

        return $payload;
    }
}
