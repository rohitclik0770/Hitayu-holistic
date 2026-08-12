<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\WebhookLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SrCheckoutAbandonedCheckoutService
{
    public const SOURCE = 'fastrr_abandoned_checkout';

    public function importWebhook(WebhookLog $webhookLog): Order
    {
        $checkout = $this->arrayValue($webhookLog->payload);

        $order = DB::transaction(function () use ($checkout): Order {
            $customer = $this->customerForCheckout($checkout);
            $address = $this->addressForCheckout($customer, $checkout);
            $order = $this->upsertRecoveryOrder($checkout, $customer, $address);

            $this->syncItems($order, $checkout);
            app(OrderAssignmentService::class)->assignUnpaidToOrderStaff($order, null, 'Assigned from Fastrr checkout abandoned cart recovery.');
            app(ShiprocketService::class)->createShipmentPlaceholder($order);

            return $order;
        });

        $webhookLog->update(['status' => 'processed', 'processed_at' => now()]);

        return $order;
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function customerForCheckout(array $checkout): Customer
    {
        $email = $this->nullableString(Arr::get($checkout, 'email') ?: Arr::get($checkout, 'customer.email'));
        $phone = $this->nullableString(
            Arr::get($checkout, 'phone')
                ?: Arr::get($checkout, 'mobile')
                ?: Arr::get($checkout, 'customer.phone')
                ?: Arr::get($checkout, 'shipping_address.phone')
                ?: Arr::get($checkout, 'address.phone')
        );
        $name = $this->nullableString(
            Arr::get($checkout, 'name')
                ?: Arr::get($checkout, 'customer.name')
                ?: trim($this->stringValue(Arr::get($checkout, 'customer.first_name')).' '.$this->stringValue(Arr::get($checkout, 'customer.last_name')))
                ?: Arr::get($checkout, 'shipping_address.name')
                ?: Arr::get($checkout, 'address.name')
        );

        $lookup = $email !== null
            ? ['email' => $email]
            : ['phone' => $phone ?: 'fastrr-'.$this->checkoutReference($checkout)];

        $customer = Customer::firstOrNew($lookup);
        $tags = array_values(array_unique(array_filter([...(array) $customer->tags, 'abandoned_checkout', 'fastrr_checkout'])));

        $customer->fill([
            'name' => $name ?: $customer->name ?: 'Fastrr Checkout Customer',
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
        $addressPayload = $this->arrayValue(
            Arr::get($checkout, 'shipping_address')
                ?: Arr::get($checkout, 'shippingAddress')
                ?: Arr::get($checkout, 'address')
                ?: []
        );

        $address1 = $this->nullableString(
            Arr::get($addressPayload, 'address1')
                ?: Arr::get($addressPayload, 'address')
                ?: Arr::get($addressPayload, 'line1')
        );

        if ($address1 === null) {
            return null;
        }

        return $customer->addresses()->updateOrCreate(
            [
                'type' => 'shipping',
                'address1' => $address1,
                'pincode' => $this->nullableString(Arr::get($addressPayload, 'zip') ?: Arr::get($addressPayload, 'pincode') ?: Arr::get($addressPayload, 'postcode')),
            ],
            [
                'name' => $this->nullableString(Arr::get($addressPayload, 'name')) ?: $customer->name,
                'phone' => $this->nullableString(Arr::get($addressPayload, 'phone')) ?: $customer->phone,
                'address2' => $this->nullableString(Arr::get($addressPayload, 'address2') ?: Arr::get($addressPayload, 'line2')),
                'city' => $this->nullableString(Arr::get($addressPayload, 'city')),
                'state' => $this->nullableString(Arr::get($addressPayload, 'state') ?: Arr::get($addressPayload, 'province')),
                'country' => $this->nullableString(Arr::get($addressPayload, 'country')),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function upsertRecoveryOrder(array $checkout, Customer $customer, ?CustomerAddress $address): Order
    {
        $reference = $this->checkoutReference($checkout);
        $createdAt = $this->nullableString(Arr::get($checkout, 'created_at') ?: Arr::get($checkout, 'createdAt'));
        $updatedAt = $this->nullableString(Arr::get($checkout, 'updated_at') ?: Arr::get($checkout, 'updatedAt'));

        $order = Order::firstOrNew([
            'source' => self::SOURCE,
            'source_reference' => $reference,
        ]);

        if (! $order->exists) {
            $order->order_number = 'FASTCHECK-'.$reference;
        }

        $order->customer_id = $customer->id;
        $order->shipping_address_id = $address?->id;
        $order->status = OrderStatus::PaymentPending;
        $order->payment_status = PaymentStatus::Pending;
        $order->fulfillment_status = null;
        $order->subtotal = $this->floatValue(Arr::get($checkout, 'subtotal') ?: Arr::get($checkout, 'subtotal_price'));
        $order->discount_total = $this->floatValue(Arr::get($checkout, 'discount') ?: Arr::get($checkout, 'total_discounts'));
        $order->shipping_total = $this->floatValue(Arr::get($checkout, 'shipping') ?: Arr::get($checkout, 'shipping_total'));
        $order->tax_total = $this->floatValue(Arr::get($checkout, 'tax') ?: Arr::get($checkout, 'tax_total'));
        $order->grand_total = $this->floatValue(Arr::get($checkout, 'total') ?: Arr::get($checkout, 'total_price') ?: Arr::get($checkout, 'amount'));
        $order->currency = $this->stringValue(Arr::get($checkout, 'currency'), 'INR');
        $order->notes = 'Fastrr checkout abandoned cart recovery.';
        $order->tags = ['abandoned_checkout', 'fastrr_checkout'];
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
        $items = $this->arrayList(
            Arr::get($checkout, 'line_items')
                ?: Arr::get($checkout, 'items')
                ?: Arr::get($checkout, 'cart.items')
                ?: Arr::get($checkout, 'cartItems')
                ?: []
        );

        $order->items()->delete();

        foreach ($items as $lineItem) {
            $sku = $this->nullableString(Arr::get($lineItem, 'sku'));
            $productName = $this->stringValue(Arr::get($lineItem, 'title') ?: Arr::get($lineItem, 'name'), 'Checkout Item');
            $product = Product::firstOrCreate(
                ['sku' => $sku ?: null, 'name' => $productName],
                ['status' => 'active'],
            );
            $variant = ProductVariant::firstOrCreate(
                ['product_id' => $product->id, 'sku' => $sku],
                ['name' => $this->nullableString(Arr::get($lineItem, 'variant_title') ?: Arr::get($lineItem, 'variant')), 'price' => $this->floatValue(Arr::get($lineItem, 'price'))],
            );
            $quantity = max(1, $this->intValue(Arr::get($lineItem, 'quantity') ?: Arr::get($lineItem, 'qty'), 1));
            $unitPrice = $this->floatValue(Arr::get($lineItem, 'price') ?: Arr::get($lineItem, 'unit_price'));

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'shopify_line_item_id' => $this->nullableString(Arr::get($lineItem, 'id')),
                'sku' => $sku,
                'name' => $productName,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_total' => $this->floatValue(Arr::get($lineItem, 'tax')),
                'line_total' => $this->floatValue(Arr::get($lineItem, 'line_total')) ?: $unitPrice * $quantity,
                'raw_payload' => $lineItem,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function checkoutReference(array $checkout): string
    {
        $reference = $this->stringValue(
            Arr::get($checkout, 'checkout_id')
                ?: Arr::get($checkout, 'cartToken')
                ?: Arr::get($checkout, 'cart_token')
                ?: Arr::get($checkout, 'cartId')
                ?: Arr::get($checkout, 'id')
        );

        return $reference !== '' ? $reference : hash('sha1', json_encode($checkout, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayValue(mixed $value): array
    {
        return is_array($value) ? array_combine(array_map('strval', array_keys($value)), array_values($value)) : [];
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
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value !== '' ? $value : null;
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
