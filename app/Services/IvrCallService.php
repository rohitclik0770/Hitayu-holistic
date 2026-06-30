<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\IvrCallAction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentLink;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class IvrCallService
{
    public function __construct(
        private readonly PayUService $payUService,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function receiveWebhook(array $payload): IvrCall
    {
        $data = $this->normalizePayload($payload);

        return DB::transaction(function () use ($data, $payload): IvrCall {
            $customer = $this->resolveCustomer($data['customer_number']);
            $order = $customer ? $this->latestRelevantOrder($customer) : null;
            $assignment = $this->resolveAssignee($data['executive_number']);
            $attributes = [
                'customer_id' => $customer?->id,
                'order_id' => $order?->id,
                'assigned_to' => $assignment['assignee']?->id,
                'fallback_from' => $assignment['fallback_from']?->id,
                'provider' => (string) config('services.ivr.provider', 'ivr'),
                'direction' => 'inbound',
                'customer_number' => $data['customer_number'],
                'virtual_number' => $data['virtual_number'],
                'executive_number' => $data['executive_number'],
                'status' => $data['status'],
                'started_at' => $data['started_at'],
                'ended_at' => $data['ended_at'],
                'duration_seconds' => $data['duration_seconds'],
                'recording_file' => $data['recording_file'],
                'assigned_at' => $assignment['assignee'] ? now() : null,
                'raw_payload' => $payload,
            ];

            $call = $data['call_reference']
                ? IvrCall::updateOrCreate(['call_reference' => $data['call_reference']], $attributes)
                : IvrCall::create($attributes + ['call_reference' => 'ivr-'.Str::uuid()->toString()]);

            if ($assignment['profile']) {
                $assignment['profile']->update(['last_assigned_at' => now()]);
            }

            return $call->fresh(['customer.orders.items', 'order.items', 'assignee', 'fallbackFrom', 'actions.paymentLink']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordAction(IvrCall $call, User $user, array $data): IvrCallAction
    {
        return DB::transaction(function () use ($call, $user, $data): IvrCallAction {
            $action = (string) $data['action'];
            $customer = $this->customerForAction($call, $data);
            $order = $this->orderForAction($call, $customer, $data, in_array($action, ['pay_now', 'partial_payment', 'pay_later'], true));
            $paymentLink = null;

            if (in_array($action, ['pay_now', 'partial_payment'], true) && $order) {
                $paymentLink = $this->paymentLinkForAction($order, $action, (float) ($data['amount'] ?? 0));
            }

            if ($action === 'pay_later' && $order) {
                $order->update(['payment_status' => PaymentStatus::Pending, 'status' => OrderStatus::PaymentPending]);
            }

            if ($action === 'cancel' && $order) {
                $order->update(['status' => OrderStatus::Cancelled]);
            }

            if (in_array($action, ['order_enquiry', 'complaint', 'follow_up'], true) && $order) {
                $tag = $action === 'complaint' ? 'ivr_complaint' : 'ivr_enquiry';

                $order->forceFill([
                    'tags' => array_values(array_unique(array_filter([...(array) $order->tags, $tag]))),
                    'notes' => trim(((string) $order->notes)."\n".now()->format('d M Y h:i A').' IVR '.str_replace('_', ' ', $action).': '.($data['remarks'] ?? '')),
                ])->save();
            }

            $call->update([
                'customer_id' => $customer?->id,
                'order_id' => $order?->id,
                'assigned_to' => $call->assigned_to ?: $user->id,
                'handled_at' => now(),
                'outcome' => $action,
                'remarks' => $data['remarks'] ?? null,
            ]);

            return IvrCallAction::create([
                'ivr_call_id' => $call->id,
                'order_id' => $order?->id,
                'customer_id' => $customer?->id,
                'user_id' => $user->id,
                'payment_link_id' => $paymentLink?->id,
                'action' => $action,
                'amount' => $paymentLink instanceof PaymentLink ? $paymentLink->amount : ($data['amount'] ?? null),
                'followup_at' => $data['followup_at'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'payload' => Arr::except($data, ['_token']),
            ]);
        });
    }

    public function setAgentAvailability(User $user, bool $isAvailable, ?string $executiveNumber = null): IvrAgentProfile
    {
        return IvrAgentProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'executive_number' => $executiveNumber ?: $user->ivrAgentProfile?->executive_number,
                'is_available' => $isAvailable,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePayload(array $payload): array
    {
        $customerNumber = $this->stringFrom($payload, ['mobileno', 'CNUM', 'cnum', 'From', 'from', 'customer_number']);
        $virtualNumber = $this->stringFrom($payload, ['VMN', 'vmn', 'To', 'to', 'virtual_number']);
        $executiveNumber = $this->stringFrom($payload, ['EXENO', 'exeno', 'executive_number']);
        $startedAt = $this->dateFrom($this->stringFrom($payload, ['Time', 'START', 'start', 'CallStartTime', 'started_at']));

        return [
            'customer_number' => $this->normalizePhone($customerNumber),
            'virtual_number' => $this->normalizePhone($virtualNumber),
            'executive_number' => $this->normalizePhone($executiveNumber),
            'started_at' => $startedAt,
            'ended_at' => $this->dateFrom($this->stringFrom($payload, ['END', 'end', 'CallEndTime', 'ended_at'])),
            'duration_seconds' => $this->intFrom($this->stringFrom($payload, ['DURATION', 'duration', 'CallDuration'])),
            'call_reference' => $this->stringFrom($payload, ['RFN', 'rfn', 'CallSid', 'call_sid', 'reference']),
            'status' => $this->stringFrom($payload, ['STAT', 'stat', 'CallStatus', 'status']) ?: 'received',
            'recording_file' => $this->stringFrom($payload, ['REC', 'rec', 'RecordingUrl', 'recording_url']),
        ];
    }

    private function resolveCustomer(?string $phone): ?Customer
    {
        if (! $phone) {
            return null;
        }

        $digits = $this->phoneDigits($phone);

        return Customer::query()
            ->whereNotNull('phone')
            ->get()
            ->first(fn (Customer $customer): bool => $this->phoneDigits($customer->phone) === $digits);
    }

    private function latestRelevantOrder(Customer $customer): ?Order
    {
        return $customer->orders()
            ->with(['items', 'payments', 'assignee'])
            ->latest('ordered_at')
            ->latest('id')
            ->first();
    }

    /**
     * @return array{assignee: User|null, fallback_from: User|null, profile: IvrAgentProfile|null}
     */
    private function resolveAssignee(?string $executiveNumber): array
    {
        $requestedProfile = $executiveNumber
            ? IvrAgentProfile::query()
                ->with('user')
                ->whereHas('user.roles', fn ($query) => $query->whereIn('name', ['ivr_staff', 'order_staff']))
                ->whereDoesntHave('user.roles', fn ($query) => $query->whereIn('name', ['admin', 'superadmin']))
                ->get()
                ->first(fn (IvrAgentProfile $profile): bool => $this->phoneDigits($profile->executive_number) === $this->phoneDigits($executiveNumber))
            : null;

        if ($requestedProfile?->is_available && $this->hasOpenCapacity($requestedProfile)) {
            return ['assignee' => $requestedProfile->user, 'fallback_from' => null, 'profile' => $requestedProfile];
        }

        $fallbackProfile = IvrAgentProfile::query()
            ->with('user')
            ->where('is_available', true)
            ->whereHas('user.roles', fn ($query) => $query->whereIn('name', ['ivr_staff', 'order_staff']))
            ->whereDoesntHave('user.roles', fn ($query) => $query->whereIn('name', ['admin', 'superadmin']))
            ->orderBy('priority')
            ->orderByRaw('last_assigned_at is null desc')
            ->orderBy('last_assigned_at')
            ->get()
            ->first(fn (IvrAgentProfile $profile): bool => $this->hasOpenCapacity($profile));

        return [
            'assignee' => $fallbackProfile?->user,
            'fallback_from' => $requestedProfile?->user,
            'profile' => $fallbackProfile,
        ];
    }

    private function hasOpenCapacity(IvrAgentProfile $profile): bool
    {
        $openCalls = IvrCall::query()
            ->where('assigned_to', $profile->user_id)
            ->whereNull('handled_at')
            ->count();

        return $openCalls < $profile->max_open_calls;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function customerForAction(IvrCall $call, array $data): ?Customer
    {
        if ($call->customer) {
            $call->customer->update([
                'name' => ($data['customer_name'] ?? null) ?: $call->customer->name,
                'email' => ($data['customer_email'] ?? null) ?: $call->customer->email,
                'phone' => $this->normalizePhone($data['customer_phone'] ?? null) ?: $call->customer->phone,
            ]);

            return $call->customer->fresh();
        }

        $phone = $this->normalizePhone($data['customer_phone'] ?? $call->customer_number);

        if (! $phone) {
            return null;
        }

        return Customer::create([
            'name' => ($data['customer_name'] ?? null) ?: 'IVR Customer '.$phone,
            'email' => ($data['customer_email'] ?? null) ?: null,
            'phone' => $phone,
            'tags' => ['ivr'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function orderForAction(IvrCall $call, ?Customer $customer, array $data, bool $createWhenMissing): ?Order
    {
        if ($call->order) {
            return $call->order;
        }

        if (! $createWhenMissing || ! $customer) {
            return null;
        }

        $quantity = max(1, (int) ($data['quantity'] ?? 1));
        $variant = $this->selectedVariant($data);
        $product = $variant instanceof ProductVariant ? $variant->product : $this->selectedProduct($data);
        $unitPrice = max(0, (float) ($data['unit_price'] ?? ($variant instanceof ProductVariant ? $variant->price : null) ?? 0));
        $lineTotal = $quantity * $unitPrice;
        $address = $this->shippingAddress($customer, $data);

        $order = Order::create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $address?->id,
            'order_number' => 'IVR-'.now()->format('YmdHis').'-'.$customer->id,
            'source' => 'ivr',
            'source_reference' => $call->call_reference,
            'status' => OrderStatus::PaymentPending,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => $lineTotal,
            'grand_total' => $lineTotal,
            'currency' => 'INR',
            'ordered_at' => now(),
            'assigned_to' => $call->assigned_to,
            'assigned_at' => $call->assigned_at,
            'raw_payload' => ['ivr_call_id' => $call->id],
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product?->id,
            'product_variant_id' => $variant?->id,
            'sku' => ($data['sku'] ?? null) ?: $variant?->sku ?: $product?->sku,
            'name' => ($data['product_name'] ?? null) ?: $product?->name ?: 'Manual IVR Order',
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => $lineTotal,
            'raw_payload' => ['source' => 'ivr_console'],
        ]);

        return $order->fresh(['items']);
    }

    private function selectedProduct(array $data): ?Product
    {
        if (! ($data['product_id'] ?? null)) {
            return null;
        }

        return Product::query()->whereKey($data['product_id'])->first();
    }

    private function selectedVariant(array $data): ?ProductVariant
    {
        if (! ($data['product_variant_id'] ?? null)) {
            return null;
        }

        return ProductVariant::query()->with('product')->whereKey($data['product_variant_id'])->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function shippingAddress(Customer $customer, array $data): ?CustomerAddress
    {
        if (! ($data['address1'] ?? null)) {
            return $customer->addresses()->latest('id')->first();
        }

        return $customer->addresses()->create([
            'type' => 'shipping',
            'name' => ($data['customer_name'] ?? null) ?: $customer->name,
            'phone' => $this->normalizePhone($data['customer_phone'] ?? $customer->phone),
            'address1' => $data['address1'],
            'address2' => $data['address2'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'country' => $data['country'] ?? 'India',
            'pincode' => $data['pincode'] ?? null,
        ]);
    }

    private function paymentLinkForAction(Order $order, string $action, float $requestedAmount): PaymentLink
    {
        $link = $this->payUService->generatePaymentLink($order);

        if ($action === 'partial_payment' && $requestedAmount > 0 && $requestedAmount < (float) $order->grand_total) {
            $link->update(['amount' => $requestedAmount]);
        }

        return $link->fresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function stringFrom(array $payload, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = data_get($payload, $key);

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
    }

    private function dateFrom(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function intFrom(?string $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function normalizePhone(?string $value): ?string
    {
        $digits = $this->phoneDigits($value);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 10) {
            return '+91'.$digits;
        }

        return '+'.$digits;
    }

    private function phoneDigits(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }
}
