<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use RuntimeException;
use Throwable;

class ShopifyOrderEditSyncService
{
    public function __construct(
        private readonly ShopifyGraphqlClient $client,
        private readonly IntegrationSettingsService $integrationSettingsService,
    ) {}

    /**
     * Syncs CRM item changes to Shopify without touching Shopify payment state.
     */
    public function sync(Order $order): Order
    {
        $order = $order->fresh(['items.productVariant']) ?: $order->loadMissing(['items.productVariant']);

        if (! $this->shouldSync($order)) {
            return $order;
        }

        try {
            $calculatedOrderId = $this->beginEdit($order);
            $changes = $this->applyItemChanges($calculatedOrderId, $order);
            $commit = $this->commitEdit($calculatedOrderId, $order);

            return $this->recordResult($order->refresh(), [
                'status' => 'synced',
                'synced_at' => now()->toDateTimeString(),
                'changes' => $changes,
                'commit' => $commit,
            ]);
        } catch (Throwable $exception) {
            return $this->recordResult($order->refresh(), [
                'status' => 'failed',
                'synced_at' => now()->toDateTimeString(),
                'error' => str($exception->getMessage())->limit(1000)->toString(),
            ]);
        }
    }

    private function shouldSync(Order $order): bool
    {
        return (string) $order->source === 'shopify'
            && filled($order->shopify_order_id)
            && $this->integrationSettingsService->enabled(
                'shopify',
                'order_edit_sync_enabled',
                (bool) config('services.shopify.order_edit_sync_enabled', false),
            );
    }

    private function beginEdit(Order $order): string
    {
        $payload = $this->client->query(<<<'GRAPHQL'
            mutation BeginOrderEdit($id: ID!) {
              orderEditBegin(id: $id) {
                calculatedOrder {
                  id
                }
                userErrors {
                  field
                  message
                }
              }
            }
        GRAPHQL, [
            'id' => $this->shopifyOrderGid($order),
        ]);

        $this->throwUserErrors($payload, 'data.orderEditBegin.userErrors');

        $calculatedOrderId = data_get($payload, 'data.orderEditBegin.calculatedOrder.id');

        if (! is_string($calculatedOrderId) || $calculatedOrderId === '') {
            throw new RuntimeException('Shopify did not return a calculated order id.');
        }

        return $calculatedOrderId;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function applyItemChanges(string $calculatedOrderId, Order $order): array
    {
        $changes = [];

        foreach ($order->items as $item) {
            if ($this->isExistingShopifyLine($item)) {
                $this->setLineQuantity($calculatedOrderId, $item);
                $changes[] = [
                    'type' => 'set_quantity',
                    'shopify_line_item_id' => $item->shopify_line_item_id,
                    'quantity' => (int) $item->quantity,
                ];

                continue;
            }

            $variantGid = $this->variantGid($item->productVariant);

            if ($variantGid === null) {
                $changes[] = [
                    'type' => 'skipped',
                    'reason' => 'missing_shopify_variant_id',
                    'sku' => $item->sku,
                    'name' => $item->name,
                ];

                continue;
            }

            $this->addVariant($calculatedOrderId, $variantGid, (int) $item->quantity);
            $changes[] = [
                'type' => 'add_variant',
                'variant_id' => $variantGid,
                'quantity' => (int) $item->quantity,
                'sku' => $item->sku,
            ];
        }

        return $changes;
    }

    private function setLineQuantity(string $calculatedOrderId, OrderItem $item): void
    {
        $payload = $this->client->query(<<<'GRAPHQL'
            mutation SetOrderEditQuantity($id: ID!, $lineItemId: ID!, $quantity: Int!) {
              orderEditSetQuantity(id: $id, lineItemId: $lineItemId, quantity: $quantity) {
                calculatedLineItem {
                  id
                  quantity
                }
                userErrors {
                  field
                  message
                }
              }
            }
        GRAPHQL, [
            'id' => $calculatedOrderId,
            'lineItemId' => $this->shopifyLineItemGid((string) $item->shopify_line_item_id),
            'quantity' => max(0, (int) $item->quantity),
        ]);

        $this->throwUserErrors($payload, 'data.orderEditSetQuantity.userErrors');
    }

    private function addVariant(string $calculatedOrderId, string $variantGid, int $quantity): void
    {
        $payload = $this->client->query(<<<'GRAPHQL'
            mutation AddOrderEditVariant($id: ID!, $variantId: ID!, $quantity: Int!) {
              orderEditAddVariant(id: $id, variantId: $variantId, quantity: $quantity) {
                calculatedLineItem {
                  id
                  quantity
                }
                userErrors {
                  field
                  message
                }
              }
            }
        GRAPHQL, [
            'id' => $calculatedOrderId,
            'variantId' => $variantGid,
            'quantity' => max(1, $quantity),
        ]);

        $this->throwUserErrors($payload, 'data.orderEditAddVariant.userErrors');
    }

    /**
     * @return array<string, mixed>
     */
    private function commitEdit(string $calculatedOrderId, Order $order): array
    {
        $payload = $this->client->query(<<<'GRAPHQL'
            mutation CommitOrderEdit($id: ID!, $staffNote: String!) {
              orderEditCommit(id: $id, notifyCustomer: false, staffNote: $staffNote) {
                order {
                  id
                  name
                  displayFinancialStatus
                }
                userErrors {
                  field
                  message
                }
              }
            }
        GRAPHQL, [
            'id' => $calculatedOrderId,
            'staffNote' => 'Order edited from CRM. Payment state managed by CRM ledger.',
        ]);

        $this->throwUserErrors($payload, 'data.orderEditCommit.userErrors');

        return (array) data_get($payload, 'data.orderEditCommit.order', []);
    }

    private function recordResult(Order $order, array $result): Order
    {
        $order->forceFill([
            'raw_payload' => array_merge((array) $order->raw_payload, [
                'shopify_order_edit_sync' => $result,
            ]),
        ])->save();

        return $order->refresh();
    }

    private function isExistingShopifyLine(OrderItem $item): bool
    {
        return filled($item->shopify_line_item_id)
            && (bool) data_get($item->raw_payload, 'preserved_shopify_commercials', false);
    }

    private function shopifyOrderGid(Order $order): string
    {
        $id = (string) $order->shopify_order_id;

        return str_starts_with($id, 'gid://') ? $id : 'gid://shopify/Order/'.$id;
    }

    private function shopifyLineItemGid(string $lineItemId): string
    {
        return str_starts_with($lineItemId, 'gid://') ? $lineItemId : 'gid://shopify/LineItem/'.$lineItemId;
    }

    private function variantGid(?ProductVariant $variant): ?string
    {
        $id = $variant?->shopify_variant_id ?: data_get($variant?->meta, 'shopify_variant_id');

        if (! is_scalar($id) || trim((string) $id) === '') {
            return null;
        }

        $id = trim((string) $id);

        return str_starts_with($id, 'gid://') ? $id : 'gid://shopify/ProductVariant/'.$id;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function throwUserErrors(array $payload, string $path): void
    {
        $errors = data_get($payload, $path, []);

        if (! is_array($errors) || $errors === []) {
            return;
        }

        $messages = collect($errors)
            ->map(fn (mixed $error): string => (string) data_get($error, 'message'))
            ->filter()
            ->implode('; ');

        throw new RuntimeException($messages ?: 'Shopify order edit returned an error.');
    }
}
