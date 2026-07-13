<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManualIvrCallService
{
    public function __construct(private readonly IvrWebhookPayloadParser $payloadParser) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): IvrCall
    {
        return DB::transaction(function () use ($user, $data): IvrCall {
            $customer = $this->customerFor($data);
            $order = $customer instanceof Customer ? $this->latestOrder($customer) : null;
            $phone = $this->payloadParser->normalizePhone($data['customer_phone'] ?? $customer?->phone);

            return IvrCall::create([
                'customer_id' => $customer?->id,
                'order_id' => $order?->id,
                'assigned_to' => (int) ($data['assigned_to'] ?? 0) ?: $user->id,
                'provider' => 'manual',
                'call_reference' => 'MANUAL-'.now()->format('YmdHis').'-'.Str::upper(Str::random(6)),
                'direction' => 'outbound',
                'customer_number' => $phone,
                'executive_number' => $user->ivrAgentProfile?->executive_number,
                'status' => 'manual',
                'started_at' => now(),
                'assigned_at' => now(),
                'remarks' => $data['remarks'] ?? null,
                'raw_payload' => [
                    'source' => 'manual',
                    'purpose' => $data['purpose'] ?? 'general',
                    'created_by' => $user->id,
                ],
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function customerFor(array $data): ?Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::query()->whereKey($data['customer_id'])->first();
        }

        $phone = $this->payloadParser->normalizePhone($data['customer_phone'] ?? null);

        if (! $phone) {
            return null;
        }

        $customer = $this->findCustomerByPhone($phone);

        if ($customer instanceof Customer) {
            $customer->update([
                'name' => ($data['customer_name'] ?? null) ?: $customer->name,
                'email' => ($data['customer_email'] ?? null) ?: $customer->email,
            ]);

            return $customer->fresh();
        }

        return Customer::create([
            'name' => ($data['customer_name'] ?? null) ?: 'Manual Call Customer '.$phone,
            'email' => ($data['customer_email'] ?? null) ?: null,
            'phone' => $phone,
            'tags' => ['manual_call'],
        ]);
    }

    private function findCustomerByPhone(string $phone): ?Customer
    {
        $digits = $this->payloadParser->phoneDigits($phone);

        if ($digits === '') {
            return null;
        }

        $phoneExpr = "SUBSTR(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '+', ''), '-', ''), ' ', ''), -10)";

        return Customer::query()
            ->whereNotNull('phone')
            ->whereRaw("$phoneExpr = ?", [$digits])
            ->first();
    }

    private function latestOrder(Customer $customer): ?Order
    {
        return $customer->orders()
            ->with(['items', 'payments', 'assignee'])
            ->latest('ordered_at')
            ->latest('id')
            ->first();
    }
}
