<?php

namespace App\Services;

use App\Models\WebhookLog;
use Illuminate\Support\Arr;

class ShopifyAdminOrderSyncService
{
    public function __construct(
        private readonly ShopifyAdminRestClient $client,
        private readonly ShopifyOrderImportService $orderImportService,
    ) {}

    /**
     * @return array{imported: int, pages: int}
     */
    public function sync(int $limit = 50, string $status = 'any', ?string $createdAtMin = null, bool $forceTokenRefresh = false): array
    {
        if (! app(IntegrationSettingsService::class)->enabled(
            'shopify',
            'order_sync_enabled',
            (bool) config('services.shopify.order_sync_enabled', false),
        )) {
            return ['imported' => 0, 'pages' => 0];
        }

        $remaining = max(1, $limit);
        $pageInfo = null;
        $imported = 0;
        $pages = 0;

        do {
            $query = [
                'limit' => min(250, $remaining),
                'status' => $status,
            ];

            if ($createdAtMin !== null && $createdAtMin !== '') {
                $query['created_at_min'] = $createdAtMin;
            }

            if ($pageInfo !== null) {
                $query = [
                    'limit' => min(250, $remaining),
                    'page_info' => $pageInfo,
                ];
            }

            $response = $this->client->get('orders.json', $query, $forceTokenRefresh && $pages === 0);
            $orders = $this->ordersFromResponse($response['body']);
            $pages++;

            foreach ($orders as $orderPayload) {
                $log = $this->webhookLogForOrder($orderPayload);
                $this->orderImportService->import($log);
                $imported++;
                $remaining--;

                if ($remaining <= 0) {
                    break;
                }
            }

            $pageInfo = $response['next_page_info'];
        } while ($remaining > 0 && $pageInfo !== null);

        return ['imported' => $imported, 'pages' => $pages];
    }

    /**
     * @param  array<string, mixed>  $response
     * @return list<array<string, mixed>>
     */
    private function ordersFromResponse(array $response): array
    {
        $orders = Arr::get($response, 'orders', []);

        if (! is_iterable($orders)) {
            return [];
        }

        $normalized = [];

        foreach ($orders as $order) {
            if (is_array($order)) {
                $normalized[] = $order;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $orderPayload
     */
    private function webhookLogForOrder(array $orderPayload): WebhookLog
    {
        $channel = app(EcommerceChannelService::class)->resolveForShopifyPayload($orderPayload);
        $orderId = Arr::get($orderPayload, 'id');
        $updatedAt = Arr::get($orderPayload, 'updated_at');
        $eventId = 'admin-order-'.(is_scalar($orderId) ? (string) $orderId : hash('sha256', json_encode($orderPayload, JSON_THROW_ON_ERROR)));

        if (is_scalar($updatedAt) && (string) $updatedAt !== '') {
            $eventId .= '-'.hash('sha1', (string) $updatedAt);
        }

        return WebhookLog::updateOrCreate(
            ['provider' => 'shopify', 'topic' => 'admin/orders/sync', 'event_id' => $eventId],
            [
                'channel_id' => $channel?->id,
                'headers' => ['source' => 'shopify-admin-rest'],
                'payload' => $orderPayload,
                'status' => 'received',
                'error_message' => null,
            ]
        );
    }
}
