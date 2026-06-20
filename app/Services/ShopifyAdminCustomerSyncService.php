<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Arr;

class ShopifyAdminCustomerSyncService
{
    public function __construct(
        private readonly ShopifyAdminRestClient $client,
    ) {}

    /**
     * @return array{imported: int, pages: int}
     */
    public function sync(int $limit = 100, bool $forceTokenRefresh = false): array
    {
        $remaining = max(1, $limit);
        $pageInfo = null;
        $imported = 0;
        $pages = 0;

        do {
            $query = ['limit' => min(250, $remaining)];

            if ($pageInfo !== null) {
                $query['page_info'] = $pageInfo;
            }

            $response = $this->client->get('customers.json', $query, $forceTokenRefresh && $pages === 0);
            $customers = $this->customersFromResponse($response['body']);
            $pages++;

            foreach ($customers as $customerPayload) {
                $this->upsertCustomer($customerPayload);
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
    private function customersFromResponse(array $response): array
    {
        $customers = Arr::get($response, 'customers', []);

        if (! is_iterable($customers)) {
            return [];
        }

        $normalized = [];

        foreach ($customers as $customer) {
            if (is_array($customer)) {
                $normalized[] = $customer;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertCustomer(array $payload): Customer
    {
        $customerId = $this->stringValue(Arr::get($payload, 'id'));
        $firstName = $this->stringValue(Arr::get($payload, 'first_name'));
        $lastName = $this->stringValue(Arr::get($payload, 'last_name'));
        $defaultAddress = $this->arrayValue(Arr::get($payload, 'default_address', []));
        $name = trim($firstName.' '.$lastName) ?: $this->stringValue(Arr::get($defaultAddress, 'name'), 'Shopify Customer');

        $customer = Customer::updateOrCreate(
            ['shopify_customer_id' => $customerId],
            [
                'name' => $name,
                'email' => $this->nullableString(Arr::get($payload, 'email')),
                'phone' => $this->nullableString(Arr::get($payload, 'phone') ?: Arr::get($defaultAddress, 'phone')),
                'tags' => array_values(array_filter(array_map('trim', explode(',', $this->stringValue(Arr::get($payload, 'tags')))))),
            ]
        );

        $this->syncDefaultAddress($customer, $defaultAddress);

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function syncDefaultAddress(Customer $customer, array $address): void
    {
        $address1 = $this->stringValue(Arr::get($address, 'address1'));

        if ($address1 === '') {
            return;
        }

        $customer->addresses()->updateOrCreate(
            [
                'type' => 'default',
                'address1' => $address1,
                'pincode' => $this->stringValue(Arr::get($address, 'zip')),
            ],
            [
                'name' => $this->nullableString(Arr::get($address, 'name')),
                'phone' => $this->nullableString(Arr::get($address, 'phone')),
                'address2' => $this->nullableString(Arr::get($address, 'address2')),
                'city' => $this->nullableString(Arr::get($address, 'city')),
                'state' => $this->nullableString(Arr::get($address, 'province')),
                'country' => $this->nullableString(Arr::get($address, 'country')),
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayValue(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
