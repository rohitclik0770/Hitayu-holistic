<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\EcommerceChannel;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\WebhookLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ShopifyOrderImportService
{
    public function import(WebhookLog $webhookLog): ?Order
    {
        $payload = $this->arrayValue($webhookLog->payload);
        $channel = $webhookLog->channel ?: app(EcommerceChannelService::class)->resolveForShopifyPayload($payload, $webhookLog->headers);

        return DB::transaction(function () use ($payload, $webhookLog, $channel): Order {
            $customer = $this->resolveCustomer($payload, $channel);
            $address = $this->resolveShippingAddress($customer, $payload);
            $order = $this->upsertOrder($payload, $customer, $address, $channel);

            $this->resolveAbandonedCheckout($payload, $order, $channel);
            $this->syncLineItems($order, $payload);
            app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), null, null, [
                'webhook_log_id' => $webhookLog->id,
                'topic' => $webhookLog->topic,
            ]);
            app(OrderAssignmentService::class)->assignToOrderStaffIfUnassigned($order, null, 'Assigned from Shopify order import for customer verification.');

            $webhookLog->update(['status' => 'processed', 'processed_at' => now()]);
            app(ActivityLogService::class)->record('created', $order, 'Shopify order imported.', ['webhook_log_id' => $webhookLog->id]);
            $orderPaymentStatus = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : (string) $order->payment_status;
            app(ShiprocketService::class)->createShipmentPlaceholder($order);

            if ($orderPaymentStatus !== PaymentStatus::Paid->value) {
                app(LeadManagementService::class)->createOrUpdateFromOrder($order);
            }

            return $order;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveCustomer(array $payload, ?EcommerceChannel $channel): Customer
    {
        $customerPayload = $this->arrayValue(Arr::get($payload, 'customer', []));

        return Customer::updateOrCreate(
            ['shopify_customer_id' => $this->stringValue(Arr::get($customerPayload, 'id')), 'channel_id' => $channel?->id],
            [
                'name' => trim($this->stringValue(Arr::get($customerPayload, 'first_name')).' '.$this->stringValue(Arr::get($customerPayload, 'last_name'))) ?: $this->stringValue(Arr::get($payload, 'billing_address.name'), 'Shopify Customer'),
                'email' => $this->nullableString(Arr::get($customerPayload, 'email') ?: Arr::get($payload, 'email')),
                'phone' => $this->nullableString(Arr::get($customerPayload, 'phone') ?: Arr::get($payload, 'phone')),
                'tags' => array_values(array_filter(array_map('trim', explode(',', $this->stringValue(Arr::get($payload, 'tags')))))),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveShippingAddress(Customer $customer, array $payload): ?CustomerAddress
    {
        $addressPayload = $this->arrayValue(Arr::get($payload, 'shipping_address', []));

        if ($addressPayload === []) {
            return null;
        }

        return $customer->addresses()->updateOrCreate(
            [
                'type' => 'shipping',
                'address1' => $this->stringValue(Arr::get($addressPayload, 'address1')),
                'pincode' => $this->stringValue(Arr::get($addressPayload, 'zip')),
            ],
            [
                'name' => $this->nullableString(Arr::get($addressPayload, 'name')),
                'phone' => $this->nullableString(Arr::get($addressPayload, 'phone')),
                'address2' => $this->nullableString(Arr::get($addressPayload, 'address2')),
                'city' => $this->nullableString(Arr::get($addressPayload, 'city')),
                'state' => $this->nullableString(Arr::get($addressPayload, 'province')),
                'country' => $this->nullableString(Arr::get($addressPayload, 'country')),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertOrder(array $payload, Customer $customer, ?CustomerAddress $address, ?EcommerceChannel $channel): Order
    {
        $financialStatus = $this->stringValue(Arr::get($payload, 'financial_status'), 'pending');
        $paymentStatus = in_array($financialStatus, ['paid', 'partially_paid'], true) ? PaymentStatus::Paid : PaymentStatus::Pending;
        $cancelledAt = $this->nullableString(Arr::get($payload, 'cancelled_at'));
        $createdAt = $this->nullableString(Arr::get($payload, 'created_at'));

        return Order::updateOrCreate(
            ['shopify_order_id' => $this->stringValue(Arr::get($payload, 'id')), 'channel_id' => $channel?->id],
            [
                'customer_id' => (int) $customer->id,
                'shipping_address_id' => $address?->id,
                'order_number' => $this->stringValue(Arr::get($payload, 'name')) ?: '#'.$this->stringValue(Arr::get($payload, 'order_number', Arr::get($payload, 'id'))),
                'status' => $cancelledAt !== null ? OrderStatus::Cancelled : ($paymentStatus === PaymentStatus::Paid ? OrderStatus::VerificationPending : OrderStatus::PaymentPending),
                'payment_status' => $paymentStatus,
                'fulfillment_status' => $this->nullableString(Arr::get($payload, 'fulfillment_status')),
                'subtotal' => $this->floatValue(Arr::get($payload, 'subtotal_price')),
                'discount_total' => $this->floatValue(Arr::get($payload, 'total_discounts')),
                'shipping_total' => $this->sumPrices(Arr::get($payload, 'shipping_lines', [])),
                'tax_total' => $this->floatValue(Arr::get($payload, 'total_tax')),
                'grand_total' => $this->floatValue(Arr::get($payload, 'total_price')),
                'currency' => $this->stringValue(Arr::get($payload, 'currency'), 'INR'),
                'raw_payload' => $payload,
                'ordered_at' => $createdAt ? Carbon::parse($createdAt) : now(),
            ]
        );
    }

    /**
     * Once Shopify converts a checkout into a real order, drop the recovery
     * order we created for its abandoned checkout so it stops showing up
     * as a separate, still-pending order alongside the real one.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolveAbandonedCheckout(array $payload, Order $order, ?EcommerceChannel $channel): void
    {
        $checkoutToken = $this->nullableString(Arr::get($payload, 'checkout_token') ?: Arr::get($payload, 'cart_token'));

        if ($checkoutToken === null) {
            return;
        }

        $abandonedOrder = Order::query()
            ->where('source', 'shopify_abandoned_checkout')
            ->where('source_reference', $checkoutToken)
            ->where('channel_id', $channel?->id)
            ->first();

        if (! $abandonedOrder instanceof Order) {
            return;
        }

        app(ShiprocketService::class)->cancelOrderShipment($abandonedOrder, 'Converted to Shopify order '.$order->order_number.'.');

        $abandonedOrder->forceFill([
            'notes' => trim(implode("\n", array_filter([
                $abandonedOrder->notes,
                now()->format('d M Y H:i').' - Converted to Shopify order '.$order->order_number.'.',
            ]))),
        ])->save();
        $abandonedOrder->delete();

        app(ActivityLogService::class)->record('converted', $abandonedOrder, 'Abandoned checkout converted to order '.$order->order_number.'.', ['order_id' => $order->id]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncLineItems(Order $order, array $payload): void
    {
        $order->items()->delete();

        foreach ($this->arrayList(Arr::get($payload, 'line_items', [])) as $lineItem) {
            $this->createLineItem($order, $lineItem);
        }
    }

    /**
     * @param  array<string, mixed>  $lineItem
     */
    private function createLineItem(Order $order, array $lineItem): void
    {
        $unitPrice = $this->floatValue(Arr::get($lineItem, 'price'));
        $quantity = $this->intValue(Arr::get($lineItem, 'quantity'), 1);
        $product = $this->resolveProduct($lineItem, $order->channel);
        $variant = $this->resolveVariant($product, $lineItem, $unitPrice, $order->channel);

        $order->items()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'shopify_line_item_id' => $this->stringValue(Arr::get($lineItem, 'id')),
            'sku' => $this->nullableString(Arr::get($lineItem, 'sku')),
            'name' => $this->stringValue(Arr::get($lineItem, 'title'), 'Item'),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'tax_total' => $this->sumPrices(Arr::get($lineItem, 'tax_lines', [])),
            'line_total' => $unitPrice * $quantity,
            'raw_payload' => $lineItem,
        ]);
    }

    /**
     * @param  array<string, mixed>  $lineItem
     */
    private function resolveProduct(array $lineItem, ?EcommerceChannel $channel): Product
    {
        return Product::firstOrCreate(
            ['shopify_product_id' => $this->stringValue(Arr::get($lineItem, 'product_id')), 'channel_id' => $channel?->id],
            ['name' => $this->stringValue(Arr::get($lineItem, 'title'), 'Shopify Product'), 'sku' => $this->nullableString(Arr::get($lineItem, 'sku'))]
        );
    }

    /**
     * @param  array<string, mixed>  $lineItem
     */
    private function resolveVariant(Product $product, array $lineItem, float $unitPrice, ?EcommerceChannel $channel): ProductVariant
    {
        return ProductVariant::firstOrCreate(
            ['shopify_variant_id' => $this->stringValue(Arr::get($lineItem, 'variant_id')), 'channel_id' => $channel?->id],
            [
                'product_id' => $product->id,
                'name' => $this->nullableString(Arr::get($lineItem, 'variant_title')),
                'sku' => $this->nullableString(Arr::get($lineItem, 'sku')),
                'price' => $unitPrice,
                'total_stock' => $this->intValue(Arr::get($lineItem, 'quantity'), 1),
            ]
        );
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
        if (is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private function floatValue(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function intValue(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    private function sumPrices(mixed $value): float
    {
        $total = 0.0;

        foreach ($this->arrayList($value) as $item) {
            $total += $this->floatValue(Arr::get($item, 'price'));
        }

        return $total;
    }
}
