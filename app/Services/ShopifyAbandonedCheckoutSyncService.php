<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\EcommerceChannel;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\WebhookLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ShopifyAbandonedCheckoutSyncService
{
    public function __construct(
        private readonly ShopifyAdminRestClient $client,
    ) {}

    /**
     * @return array{imported: int, pages: int}
     */
    public function sync(int $limit = 50, ?string $createdAtMin = null, bool $forceTokenRefresh = false): array
    {
        if (! app(IntegrationSettingsService::class)->enabled('shopify', 'checkout_sync_enabled', false)) {
            return ['imported' => 0, 'pages' => 0];
        }

        $remaining = max(1, $limit);
        $pageInfo = null;
        $imported = 0;
        $pages = 0;

        do {
            $query = ['limit' => min(250, $remaining)];

            if ($createdAtMin !== null && $createdAtMin !== '') {
                $query['created_at_min'] = $createdAtMin;
            }

            if ($pageInfo !== null) {
                $query = ['limit' => min(250, $remaining), 'page_info' => $pageInfo];
            }

            $response = $this->client->get('checkouts.json', $query, $forceTokenRefresh && $pages === 0);
            $pages++;

            foreach ($this->checkoutsFromResponse($response['body']) as $checkout) {
                if ($this->isCompletedCheckout($checkout)) {
                    continue;
                }

                $this->import($checkout);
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

    public function importWebhook(WebhookLog $webhookLog): ?Order
    {
        if (! app(IntegrationSettingsService::class)->enabled('shopify', 'checkout_sync_enabled', false)) {
            $webhookLog->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify abandoned checkout sync is disabled.',
            ]);

            return null;
        }

        $checkout = $this->arrayValue($webhookLog->payload);
        $channel = $webhookLog->channel ?: app(EcommerceChannelService::class)->resolveForShopifyPayload($checkout, $webhookLog->headers);

        if ($this->isCompletedCheckout($checkout)) {
            $webhookLog->update(['status' => 'skipped', 'processed_at' => now()]);

            return null;
        }

        $order = $this->import($checkout, $channel);
        $webhookLog->update(['status' => 'processed', 'processed_at' => now()]);

        return $order;
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function import(array $checkout, ?EcommerceChannel $channel = null): Order
    {
        $channel ??= app(EcommerceChannelService::class)->resolveForShopifyPayload($checkout);

        return DB::transaction(function () use ($checkout, $channel): Order {
            $customer = $this->customerForCheckout($checkout, $channel);
            $address = $customer instanceof Customer ? $this->addressForCheckout($customer, $checkout) : null;
            $order = $this->upsertRecoveryOrder($checkout, $customer, $address, $channel);

            $this->syncItems($order, $checkout);
            app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), 'Abandoned Order', null, [
                'source' => 'shopify_abandoned_checkout',
            ]);
            app(OrderAssignmentService::class)->assignUnpaidToOrderStaff($order, null, 'Assigned from Shopify abandoned checkout recovery.');

            return $order;
        });
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function customerForCheckout(array $checkout, ?EcommerceChannel $channel): ?Customer
    {
        $customerPayload = $this->arrayValue(Arr::get($checkout, 'customer', []));
        $shopifyCustomerId = $this->nullableString(Arr::get($customerPayload, 'id') ?: Arr::get($checkout, 'customer_id'));
        $email = $this->nullableString(Arr::get($customerPayload, 'email') ?: Arr::get($checkout, 'email'));
        $phone = $this->nullableString(
            Arr::get($customerPayload, 'phone')
                ?: Arr::get($checkout, 'phone')
                ?: Arr::get($checkout, 'shipping_address.phone')
                ?: Arr::get($checkout, 'billing_address.phone')
        );
        $name = trim($this->stringValue(Arr::get($customerPayload, 'first_name')).' '.$this->stringValue(Arr::get($customerPayload, 'last_name')));
        $addressName = $this->nullableString(Arr::get($checkout, 'shipping_address.name') ?: Arr::get($checkout, 'billing_address.name'));

        if ($shopifyCustomerId === null && $email === null && $phone === null && $name === '' && $addressName === null) {
            return null;
        }

        $lookup = $shopifyCustomerId !== null
            ? ['shopify_customer_id' => $shopifyCustomerId, 'channel_id' => $channel?->id]
            : ['email' => $email ?: 'checkout-'.$this->checkoutReference($checkout).'@shopify.local', 'channel_id' => $channel?->id];

        $customer = Customer::firstOrNew($lookup);
        $tags = array_values(array_unique(array_filter([...(array) $customer->tags, 'abandoned_checkout'])));

        $customer->fill([
            'shopify_customer_id' => $shopifyCustomerId ?: $customer->shopify_customer_id,
            'channel_id' => $channel?->id,
            'name' => $name !== '' ? $name : ($addressName ?: $customer->name ?: 'Shopify Checkout Customer'),
            'email' => $email ?: $customer->email,
            'phone' => $phone ?: $customer->phone,
            'tags' => $tags,
        ]);
        $customer->save();

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function addressForCheckout(Customer $customer, array $checkout): ?CustomerAddress
    {
        $addressPayload = $this->arrayValue(Arr::get($checkout, 'shipping_address', []));

        if ($addressPayload === []) {
            $addressPayload = $this->arrayValue(Arr::get($checkout, 'billing_address', []));
        }

        $address1 = $this->nullableString(Arr::get($addressPayload, 'address1'));

        if ($address1 === null) {
            return null;
        }

        return $customer->addresses()->updateOrCreate(
            [
                'type' => 'shipping',
                'address1' => $address1,
                'pincode' => $this->stringValue(Arr::get($addressPayload, 'zip')),
            ],
            [
                'name' => $this->nullableString(Arr::get($addressPayload, 'name')),
                'phone' => $this->nullableString(
                    Arr::get($addressPayload, 'phone')
                        ?: Arr::get($checkout, 'phone')
                        ?: Arr::get($checkout, 'customer.phone')
                ),
                'address2' => $this->nullableString(Arr::get($addressPayload, 'address2')),
                'city' => $this->nullableString(Arr::get($addressPayload, 'city')),
                'state' => $this->nullableString(Arr::get($addressPayload, 'province')),
                'country' => $this->nullableString(Arr::get($addressPayload, 'country')),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function upsertRecoveryOrder(array $checkout, ?Customer $customer, ?CustomerAddress $address, ?EcommerceChannel $channel): Order
    {
        $reference = $this->checkoutReference($checkout);
        $createdAt = $this->nullableString(Arr::get($checkout, 'created_at'));
        $updatedAt = $this->nullableString(Arr::get($checkout, 'updated_at'));

        $order = Order::query()
            ->where('source', 'shopify_abandoned_checkout')
            ->where('source_reference', $reference)
            ->where('channel_id', $channel?->id)
            ->first();

        if (! $order instanceof Order) {
            $order = new Order;
            $order->source = 'shopify_abandoned_checkout';
            $order->source_reference = $reference;
            $order->order_number = 'CHK-'.$reference;
        }

        $order->customer_id = $customer?->id;
        $order->channel_id = $channel?->id;
        $order->shipping_address_id = $address?->id;
        $order->status = OrderStatus::PaymentPending;
        $order->payment_status = PaymentStatus::Pending;
        $order->fulfillment_status = null;
        $order->subtotal = $this->floatValue(Arr::get($checkout, 'subtotal_price'));
        $order->discount_total = $this->floatValue(Arr::get($checkout, 'total_discounts'));
        $order->shipping_total = $this->floatValue(Arr::get($checkout, 'shipping_rate.price'));
        $order->tax_total = $this->floatValue(Arr::get($checkout, 'total_tax'));
        $order->grand_total = $this->floatValue(Arr::get($checkout, 'total_price') ?: Arr::get($checkout, 'payment_due'));
        $order->currency = $this->stringValue(Arr::get($checkout, 'currency'), 'INR');
        $order->notes = 'Shopify abandoned checkout recovery.';
        $order->tags = ['abandoned_checkout'];
        $order->raw_payload = $checkout;
        $order->ordered_at = $updatedAt ? Carbon::parse($updatedAt) : ($createdAt ? Carbon::parse($createdAt) : now());
        $order->save();

        return $order;
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function syncItems(Order $order, array $checkout): void
    {
        $order->items()->delete();

        foreach ($this->arrayList(Arr::get($checkout, 'line_items', [])) as $lineItem) {
            $product = Product::firstOrCreate(
                ['shopify_product_id' => $this->stringValue(Arr::get($lineItem, 'product_id')), 'channel_id' => $order->channel_id],
                ['name' => $this->stringValue(Arr::get($lineItem, 'title'), 'Shopify Checkout Item'), 'sku' => $this->nullableString(Arr::get($lineItem, 'sku'))],
            );
            $variant = ProductVariant::firstOrCreate(
                ['shopify_variant_id' => $this->stringValue(Arr::get($lineItem, 'variant_id')), 'channel_id' => $order->channel_id],
                ['product_id' => $product->id, 'name' => $this->nullableString(Arr::get($lineItem, 'variant_title')), 'sku' => $this->nullableString(Arr::get($lineItem, 'sku')), 'price' => $this->floatValue(Arr::get($lineItem, 'price'))],
            );
            $quantity = max(1, $this->intValue(Arr::get($lineItem, 'quantity'), 1));
            $unitPrice = $this->floatValue(Arr::get($lineItem, 'price'));
            $item = new OrderItem([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'shopify_line_item_id' => $this->nullableString(Arr::get($lineItem, 'id')),
                'sku' => $this->nullableString(Arr::get($lineItem, 'sku')),
                'name' => $this->stringValue(Arr::get($lineItem, 'title'), 'Checkout Item'),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_total' => 0,
                'line_total' => $unitPrice * $quantity,
                'raw_payload' => $lineItem,
            ]);
            $item->save();
        }
    }

    /**
     * @param  array<string, mixed>  $response
     * @return list<array<string, mixed>>
     */
    private function checkoutsFromResponse(array $response): array
    {
        return $this->arrayList(Arr::get($response, 'checkouts', []));
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function checkoutReference(array $checkout): string
    {
        $reference = $this->stringValue(Arr::get($checkout, 'token') ?: Arr::get($checkout, 'id'));

        return $reference !== '' ? $reference : hash('sha1', json_encode($checkout, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function isCompletedCheckout(array $checkout): bool
    {
        return Arr::get($checkout, 'completed_at') !== null || Arr::get($checkout, 'order') !== null || Arr::get($checkout, 'order_id') !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayValue(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[(string) $key] = $item;
        }

        return $normalized;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function arrayList(mixed $value): array
    {
        if (! is_iterable($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_array($item)) {
                $items[] = $this->arrayValue($item);
            }
        }

        return $items;
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function floatValue(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function intValue(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }
}
