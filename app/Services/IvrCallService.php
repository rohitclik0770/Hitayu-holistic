<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\IvrCallAction;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class IvrCallService
{
    public function __construct(
        private readonly PaymentLinkDeliveryService $paymentLinkDeliveryService,
        private readonly IvrOrderMutationService $ivrOrderMutationService,
        private readonly OrderCommercialRulesService $orderCommercialRulesService,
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
            $customer = $this->customerForAction($call, $data) ?: $call->order?->customer;
            $order = $customer instanceof Customer
                ? $this->ivrOrderMutationService->createOrUpdate($call, $customer, $data, in_array($action, ['pay_now', 'partial_payment', 'pay_later'], true))
                : $call->order;
            $paymentLink = null;

            if (in_array($action, ['pay_now', 'partial_payment'], true) && $order) {
                $paymentLink = $this->paymentLinkForAction($order, $action, (float) ($data['amount'] ?? 0));
                $this->queuePaymentLinkNotifications($order, $customer, $paymentLink, $action);
                $order = $this->ivrOrderMutationService->recordPaymentLinkIntent(
                    $order,
                    $action,
                    (string) ($data['remarks'] ?? 'IVR payment link generated.'),
                    $paymentLink,
                );
            }

            if ($action === 'pay_later' && $order) {
                $order = $this->ivrOrderMutationService->markCod($order, (string) ($data['remarks'] ?? 'COD confirmed from IVR.'));
            }

            if ($action === 'cancel' && $order) {
                $order = $this->ivrOrderMutationService->cancel($order, (string) ($data['remarks'] ?? 'Cancelled from IVR.'));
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
        $virtualNumber = $this->stringFrom($payload, ['VMN', 'vmn', 'To', 'to', 'virtual_number']);
        $executiveNumber = $this->stringFrom($payload, ['EXENO', 'exeno', 'executive_number']);
        $customerNumber = $this->customerNumberFromPayload($payload, $virtualNumber);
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

    /**
     * @param  array<string, mixed>  $payload
     */
    private function customerNumberFromPayload(array $payload, ?string $virtualNumber): ?string
    {
        foreach ([
            'CNUM',
            'cnum',
            'caller_number',
            'CallerNumber',
            'caller',
            'Caller',
            'from_number',
            'customer_number',
            'customer_mobile',
            'mobileno',
            'From',
            'from',
            'CLI',
            'cli',
            'ANI',
            'ani',
        ] as $key) {
            $candidate = $this->stringFrom($payload, [$key]);

            if ($candidate !== null && ! $this->isKnownIvrNumber($candidate, $virtualNumber)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isKnownIvrNumber(?string $value, ?string $virtualNumber = null): bool
    {
        $digits = $this->phoneDigits($value);

        if ($digits === '') {
            return false;
        }

        $knownNumbers = array_filter([
            $virtualNumber,
            ...IvrAgentProfile::query()
                ->get(['executive_number', 'virtual_number'])
                ->flatMap(fn (IvrAgentProfile $profile): array => [$profile->executive_number, $profile->virtual_number])
                ->all(),
        ]);

        foreach ($knownNumbers as $knownNumber) {
            if ($this->phoneDigits($knownNumber) === $digits) {
                return true;
            }
        }

        return false;
    }

    private function resolveCustomer(?string $phone): ?Customer
    {
        if (! $phone) {
            return null;
        }

        return $this->findCustomerByPhone($phone);
    }

    private function findCustomerByPhone(string $phone): ?Customer
    {
        $digits = $this->phoneDigits($phone);

        if ($digits === '') {
            return null;
        }

        $phoneExpr = "SUBSTR(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '+', ''), '-', ''), ' ', ''), -10)";

        return Customer::query()
            ->whereNotNull('phone')
            ->whereRaw("$phoneExpr = ?", [$digits])
            ->first();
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
                ->get()
                ->first(fn (IvrAgentProfile $profile): bool => $this->phoneDigits($profile->executive_number) === $this->phoneDigits($executiveNumber))
            : null;

        if ($requestedProfile?->is_available && $this->hasOpenCapacity($requestedProfile)) {
            return ['assignee' => $requestedProfile->user, 'fallback_from' => null, 'profile' => $requestedProfile];
        }

        $fallbackProfile = IvrAgentProfile::query()
            ->with('user')
            ->where('is_available', true)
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
        if (! empty($data['customer_id'])) {
            $customer = Customer::query()->whereKey($data['customer_id'])->first();

            if ($customer instanceof Customer) {
                $customer->update([
                    'name' => ($data['customer_name'] ?? null) ?: $customer->name,
                    'email' => ($data['customer_email'] ?? null) ?: $customer->email,
                    'phone' => $this->normalizePhone($data['customer_phone'] ?? null) ?: $customer->phone,
                    'alternate_phone' => $this->normalizePhone($data['customer_alternate_phone'] ?? null) ?: $customer->alternate_phone,
                ]);

                return $customer->fresh();
            }
        }

        if ($call->customer) {
            $call->customer->update([
                'name' => ($data['customer_name'] ?? null) ?: $call->customer->name,
                'email' => ($data['customer_email'] ?? null) ?: $call->customer->email,
                'phone' => $this->normalizePhone($data['customer_phone'] ?? null) ?: $call->customer->phone,
                'alternate_phone' => $this->normalizePhone($data['customer_alternate_phone'] ?? null) ?: $call->customer->alternate_phone,
            ]);

            return $call->customer->fresh();
        }

        $phone = $this->normalizePhone($data['customer_phone'] ?? $call->customer_number);

        if (! $phone) {
            return null;
        }

        $email = ($data['customer_email'] ?? null) ?: null;
        $customer = $this->findCustomerByPhone($phone)
            ?: ($email ? Customer::query()->where('email', $email)->first() : null);

        if ($customer instanceof Customer) {
            $customer->update([
                'name' => ($data['customer_name'] ?? null) ?: $customer->name,
                'email' => $email ?: $customer->email,
                'phone' => $phone,
                'alternate_phone' => $this->normalizePhone($data['customer_alternate_phone'] ?? null) ?: $customer->alternate_phone,
            ]);

            return $customer->fresh();
        }

        return Customer::create([
            'name' => ($data['customer_name'] ?? null) ?: 'IVR Customer '.$phone,
            'email' => $email,
            'phone' => $phone,
            'alternate_phone' => $this->normalizePhone($data['customer_alternate_phone'] ?? null),
            'tags' => ['ivr'],
        ]);
    }

    private function paymentLinkForAction(Order $order, string $action, float $requestedAmount): PaymentLink
    {
        if ($action === 'partial_payment') {
            $validationMessage = $this->orderCommercialRulesService->validatePartialAmount($order, $requestedAmount);

            if ($validationMessage !== null) {
                throw new InvalidArgumentException($validationMessage);
            }
        }

        $amount = $action === 'partial_payment' && $requestedAmount > 0 && $requestedAmount < (float) $order->grand_total
            ? $requestedAmount
            : null;

        return $this->paymentLinkDeliveryService->create($order, $amount);
    }

    private function queuePaymentLinkNotifications(Order $order, ?Customer $customer, PaymentLink $paymentLink, string $action): void
    {
        $this->paymentLinkDeliveryService->send(
            $order->setRelation('customer', $customer ?: $order->customer),
            $paymentLink,
            $action === 'partial_payment' ? 'partial_payment' : 'full_payment',
        );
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
