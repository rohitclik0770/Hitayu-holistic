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
        $checkout = $this->checkoutPayload($webhookLog->payload);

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
        $email = $this->nullableString($this->first($checkout, [
            'email',
            'customer.email',
            'customerEmail',
            'customer_email',
            'billing.email',
            'billing_address.email',
        ]));
        $phone = $this->nullableString(
            $this->first($checkout, [
                'phone',
                'mobile',
                'phone_number',
                'phoneNumber',
                'mobileNumber',
                'mobile_number',
                'customer.phone',
                'customer.mobile',
                'customerPhone',
                'customer_phone',
                'customerMobile',
                'customer_mobile',
                'shipping_address.phone',
                'shippingAddress.phone',
                'address.phone',
                'billing_address.phone',
                'billingAddress.phone',
            ])
        );
        $firstName = $this->stringValue($this->first($checkout, ['customer.first_name', 'customer.firstName', 'first_name', 'firstName']));
        $lastName = $this->stringValue($this->first($checkout, ['customer.last_name', 'customer.lastName', 'last_name', 'lastName']));
        $name = $this->nullableString(
            $this->first($checkout, [
                'name',
                'customer.name',
                'customerName',
                'customer_name',
                'full_name',
                'fullName',
                'shipping_address.name',
                'shippingAddress.name',
                'address.name',
                'billing_address.name',
                'billingAddress.name',
            ]) ?: trim($firstName.' '.$lastName)
        );

        $lookup = $email !== null
            ? ['email' => $email]
            : ['phone' => $phone ?: 'fastrr-'.$this->checkoutReference($checkout)];

        $customer = Customer::firstOrNew($lookup);
        $tags = array_values(array_unique(array_filter([...(array) $customer->tags, 'abandoned_checkout', 'fastrr_checkout'])));
        $fallbackName = $phone ? 'Fastrr Checkout '.$phone : 'Fastrr Checkout Customer';
        $currentName = $customer->name === 'Fastrr Checkout Customer' ? null : $customer->name;

        $customer->fill([
            'name' => $name ?: $currentName ?: $fallbackName,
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
                ?: Arr::get($checkout, 'billing_address')
                ?: Arr::get($checkout, 'billingAddress')
                ?: []
        );

        $address1 = $this->nullableString(
            $this->first($addressPayload, ['address1', 'address_1', 'address', 'line1', 'line_1'])
        );

        if ($address1 === null) {
            return null;
        }

        return $customer->addresses()->updateOrCreate(
            [
                'type' => 'shipping',
                'address1' => $address1,
                'pincode' => $this->nullableString($this->first($addressPayload, ['zip', 'pincode', 'pinCode', 'postcode', 'postal_code'])),
            ],
            [
                'name' => $this->nullableString(Arr::get($addressPayload, 'name')) ?: $customer->name,
                'phone' => $this->nullableString(Arr::get($addressPayload, 'phone')) ?: $customer->phone,
                'address2' => $this->nullableString($this->first($addressPayload, ['address2', 'address_2', 'line2', 'line_2'])),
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
        $createdAt = $this->nullableString($this->first($checkout, ['created_at', 'createdAt', 'date', 'created_date']));
        $updatedAt = $this->nullableString($this->first($checkout, ['updated_at', 'updatedAt', 'abandoned_at', 'abandonedAt']));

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
        $order->subtotal = $this->checkoutSubtotal($checkout);
        $order->discount_total = $this->floatValue($this->first($checkout, ['discount', 'total_discount', 'total_discounts', 'discountTotal', 'discount_total']));
        $order->shipping_total = $this->floatValue($this->first($checkout, ['shipping', 'shipping_price', 'shippingPrice', 'shipping_total', 'shippingTotal']));
        $order->tax_total = $this->floatValue($this->first($checkout, ['tax', 'tax_total', 'taxTotal']));
        $order->grand_total = $this->floatValue($this->first($checkout, ['total', 'total_price', 'totalPrice', 'amount', 'cart_value', 'cartValue', 'cart.total']));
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
                ?: Arr::get($checkout, 'cart_details')
                ?: Arr::get($checkout, 'cartDetails')
                ?: Arr::get($checkout, 'products')
                ?: []
        );
        $subtotal = $this->checkoutSubtotal($checkout);
        $discountTotal = $this->floatValue($this->first($checkout, ['discount', 'total_discount', 'total_discounts', 'discountTotal', 'discount_total']));
        $remainingDiscount = $discountTotal;
        $lastIndex = array_key_last($items);

        $order->items()->delete();

        foreach ($items as $index => $lineItem) {
            $sku = $this->nullableString($this->first($lineItem, ['sku', 'variant_sku', 'variantSku', 'product_sku', 'productSku']));
            $productName = $this->stringValue($this->first($lineItem, ['title', 'name', 'product_name', 'productName']), 'Checkout Item');
            $product = Product::firstOrCreate(
                ['sku' => $sku ?: null, 'name' => $productName],
                ['status' => 'active'],
            );
            $variant = ProductVariant::firstOrCreate(
                ['product_id' => $product->id, 'sku' => $sku],
                ['name' => $this->nullableString($this->first($lineItem, ['variant_title', 'variantTitle', 'variant'])), 'price' => $this->floatValue($this->first($lineItem, ['price', 'unit_price', 'unitPrice']))],
            );
            $quantity = max(1, $this->intValue($this->first($lineItem, ['quantity', 'qty']), 1));
            $unitPrice = $this->floatValue($this->first($lineItem, ['price', 'unit_price', 'unitPrice', 'selling_price', 'sellingPrice']));
            $lineTotal = $this->floatValue($this->first($lineItem, ['line_total', 'lineTotal', 'total', 'amount'])) ?: $unitPrice * $quantity;
            $taxTotal = $this->floatValue($this->first($lineItem, ['tax', 'tax_total', 'taxTotal']));
            $allocatedDiscount = $this->lineDiscount($lineItem, $lineTotal, $subtotal, $discountTotal, $remainingDiscount, $index === $lastIndex);
            $remainingDiscount = max(0, $remainingDiscount - $allocatedDiscount);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'shopify_line_item_id' => $this->nullableString($this->first($lineItem, ['id', 'line_item_id', 'lineItemId', 'variant_id', 'variantId'])),
                'sku' => $sku,
                'name' => $productName,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_total' => $taxTotal,
                'line_total' => $lineTotal,
                'raw_payload' => array_replace($lineItem, [
                    'source' => self::SOURCE,
                    'total_discount' => $allocatedDiscount,
                    'shopify_cart_discount_allocated' => $allocatedDiscount,
                    'tax_total' => $taxTotal,
                    'tax_percentage' => 0,
                    'tax_included' => false,
                ]),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function checkoutReference(array $checkout): string
    {
        $reference = $this->stringValue(
            $this->first($checkout, [
                'cart_id',
                'cartId',
                'cart.id',
                'checkout_id',
                'checkoutId',
                'id',
                'cartToken',
                'cart_token',
            ])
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
     * @param  array<string, mixed>  $checkout
     */
    private function checkoutSubtotal(array $checkout): float
    {
        $subtotal = $this->floatValue($this->first($checkout, ['subtotal', 'subtotal_price', 'subTotal', 'cart.subtotal']));

        if ($subtotal > 0) {
            return $subtotal;
        }

        return round(array_reduce($this->arrayList(
            Arr::get($checkout, 'line_items')
                ?: Arr::get($checkout, 'items')
                ?: Arr::get($checkout, 'cart.items')
                ?: Arr::get($checkout, 'cartItems')
                ?: Arr::get($checkout, 'cart_details')
                ?: Arr::get($checkout, 'cartDetails')
                ?: Arr::get($checkout, 'products')
                ?: []
        ), function (float $total, array $item): float {
            $quantity = max(1, $this->intValue($this->first($item, ['quantity', 'qty']), 1));
            $unitPrice = $this->floatValue($this->first($item, ['price', 'unit_price', 'unitPrice', 'selling_price', 'sellingPrice']));
            $lineTotal = $this->floatValue($this->first($item, ['line_total', 'lineTotal', 'total', 'amount'])) ?: $unitPrice * $quantity;

            return $total + $lineTotal;
        }, 0.0), 2);
    }

    /**
     * @param  array<string, mixed>  $lineItem
     */
    private function lineDiscount(array $lineItem, float $lineTotal, float $subtotal, float $discountTotal, float $remainingDiscount, bool $isLast): float
    {
        $lineDiscount = $this->floatValue($this->first($lineItem, ['total_discount', 'discount_total', 'discountTotal', 'discount']));

        if ($lineDiscount > 0) {
            return round(min($lineTotal, $lineDiscount), 2);
        }

        if ($discountTotal <= 0 || $subtotal <= 0) {
            return 0.0;
        }

        $allocated = $isLast ? $remainingDiscount : $discountTotal * ($lineTotal / $subtotal);

        return round(max(0, min($lineTotal, $allocated)), 2);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function checkoutPayload(array $payload): array
    {
        $payload = $this->arrayValue($payload);

        foreach (['data', 'payload', 'checkout', 'cart'] as $key) {
            $nested = Arr::get($payload, $key);

            if (is_array($nested)) {
                return array_replace($payload, $this->arrayValue($nested));
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function first(array $payload, array $keys): mixed
    {
        foreach ($keys as $key) {
            $value = Arr::get($payload, $key);

            if (is_scalar($value) && trim((string) $value) !== '') {
                return $value;
            }

            if (is_array($value) && $value !== []) {
                return $value;
            }
        }

        return null;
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
