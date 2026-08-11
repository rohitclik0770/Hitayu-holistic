<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\IvrCallAction;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\SupportStaff;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class IvrCallService
{
    public function __construct(
        private readonly PaymentLinkDeliveryService $paymentLinkDeliveryService,
        private readonly IvrOrderMutationService $ivrOrderMutationService,
        private readonly OrderCommercialRulesService $orderCommercialRulesService,
        private readonly IvrWebhookPayloadParser $payloadParser,
        private readonly CallStatusNotificationService $callStatusNotificationService,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function receiveWebhook(array $payload): IvrCall
    {
        $data = $this->payloadParser->normalize($payload);
        $statusChanged = false;

        $call = DB::transaction(function () use ($data, $payload, &$statusChanged): IvrCall {
            $existing = $data['call_reference']
                ? IvrCall::query()->where('call_reference', $data['call_reference'])->lockForUpdate()->first()
                : null;

            // The IVR provider fires this webhook multiple times per call (allocation,
            // re-route, completion), and each event only carries the fields relevant to
            // that stage. Fall back to the already-stored value for anything missing
            // from this particular payload so a later/earlier event can't null out data
            // an earlier/later one already captured.
            $customerNumber = $data['customer_number'] ?? $existing?->customer_number;
            $executiveNumber = $data['executive_number'] ?? $existing?->executive_number;

            $customer = $this->resolveCustomer($customerNumber);
            $order = $customer ? $this->latestRelevantOrder($customer) : $existing?->order;

            $executiveChanged = ! $existing
                || $this->payloadParser->phoneDigits($executiveNumber) !== $this->payloadParser->phoneDigits($existing->executive_number);

            // If an earlier event fell back to a stand-in agent because the true EXENO
            // owner was busy/unavailable, re-check on every repeat event whether that
            // owner has since freed up and move the call to them. Once the call is
            // already sitting with its true owner (no fallback recorded), skip
            // re-resolving so pings that change nothing can't bounce it between stand-ins.
            $stillOnFallback = $existing && ! $executiveChanged && $existing->fallback_from !== null;

            $assignment = match (true) {
                $executiveChanged => $this->resolveAssignee($executiveNumber, $existing?->id),
                $stillOnFallback => $this->upgradeToRequestedAgent($executiveNumber, $existing),
                default => ['assignee' => $existing->assignee, 'fallback_from' => $existing->fallbackFrom, 'profile' => null],
            };

            $attributes = $this->buildCallAttributes($data, $payload, $existing, $customer, $order, $assignment, $customerNumber, $executiveNumber);

            $call = $data['call_reference']
                ? IvrCall::updateOrCreate(['call_reference' => $data['call_reference']], $attributes)
                : IvrCall::create($attributes + ['call_reference' => 'ivr-'.Str::uuid()->toString()]);

            $reassigned = ! $existing || $attributes['assigned_to'] !== $existing->assigned_to;

            if ($reassigned && $assignment['profile']) {
                $assignment['profile']->update(['last_assigned_at' => now()]);
            }

            // Eloquent's change tracking (wasChanged) is only synced on the
            // update path, not on insert, so a brand-new call would never be
            // reported as "changed" even though it has just gained its first
            // status. Compare against the pre-write record instead.
            $statusChanged = ! $existing || $existing->status !== $attributes['status'];

            return $call->fresh(['customer.orders.items', 'order.items', 'assignee', 'fallbackFrom', 'actions.paymentLink']);
        });

        // Notified outside the transaction so the call row is guaranteed
        // committed before recipients see it via the link in the notification.
        if ($statusChanged && ! $this->isSupportExecutiveNumber($call->executive_number)) {
            $this->callStatusNotificationService->notify($call);
        }

        return $call;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $payload
     * @param  array{assignee: User|null, fallback_from: User|null, profile: IvrAgentProfile|null}  $assignment
     * @return array<string, mixed>
     */
    private function buildCallAttributes(array $data, array $payload, ?IvrCall $existing, ?Customer $customer, ?Order $order, array $assignment, ?string $customerNumber, ?string $executiveNumber): array
    {
        $assignedTo = $assignment['assignee'] ? $assignment['assignee']->id : null;
        // The provider's first webhook is fired only after an agent answers
        // the call, but that event intentionally does not contain STAT.
        // Represent it as answered immediately so the live call appears in
        // CRM while it is still ongoing.
        $status = $data['status'] ?? ($existing ? $existing->status : null) ?? 'answered';
        $reassigned = ! $existing || $assignedTo !== $existing->assigned_to;

        return [
            'customer_id' => $customer ? $customer->id : ($existing ? $existing->customer_id : null),
            'order_id' => $order ? $order->id : ($existing ? $existing->order_id : null),
            'assigned_to' => $assignedTo,
            'fallback_from' => $assignment['fallback_from'] ? $assignment['fallback_from']->id : null,
            'provider' => (string) config('services.ivr.provider', 'ivr'),
            'direction' => 'inbound',
            'customer_number' => $customerNumber,
            'virtual_number' => $data['virtual_number'] ?? ($existing ? $existing->virtual_number : null),
            'executive_number' => $executiveNumber,
            'status' => $status,
            'started_at' => $data['started_at'] ?? ($existing ? $existing->started_at : null),
            'ended_at' => $data['ended_at'] ?? ($existing ? $existing->ended_at : null),
            'duration_seconds' => $data['duration_seconds'] ?? ($existing ? $existing->duration_seconds : null),
            'recording_file' => $data['recording_file'] ?? ($existing ? $existing->recording_file : null),
            'assigned_at' => match (true) {
                ! $assignedTo => null,
                $reassigned => now(),
                default => $existing->assigned_at,
            },
            // Each webhook only contains the fields available at that call
            // stage. Keep the answered-event payload when the completion
            // event arrives, while allowing the latter to enrich it.
            'raw_payload' => array_replace(
                is_array($existing?->raw_payload) ? $existing->raw_payload : [],
                $payload,
            ),
        ];
    }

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

            if ($action === 'follow_up' && ! empty($data['followup_action_id'])) {
                $followUp = $call->actions()
                    ->whereKey((int) $data['followup_action_id'])
                    ->where('action', 'follow_up')
                    ->firstOrFail();

                $followUp->update([
                    'user_id' => $user->id,
                    'followup_at' => $data['followup_at'] ?? $followUp->followup_at,
                    'remarks' => $data['remarks'] ?? $followUp->remarks,
                    'payload' => Arr::except($data, ['_token']),
                ]);

                $call->update([
                    'assigned_to' => $call->assigned_to ?: $user->id,
                    'handled_at' => now(),
                    'outcome' => 'follow_up',
                    'remarks' => $data['remarks'] ?? null,
                ]);

                return $followUp->refresh();
            }

            if ($action === 'cancel_follow_up') {
                $followUp = $call->actions()
                    ->whereKey((int) ($data['followup_action_id'] ?? 0))
                    ->where('action', 'follow_up')
                    ->firstOrFail();

                $followUp->update([
                    'user_id' => $user->id,
                    'action' => 'follow_up_cancelled',
                    'remarks' => $data['remarks'] ?? 'Follow-up cancelled.',
                    'payload' => Arr::except($data, ['_token']),
                ]);

                $call->update([
                    'assigned_to' => $call->assigned_to ?: $user->id,
                    'outcome' => 'follow_up_cancelled',
                    'remarks' => $data['remarks'] ?? 'Follow-up cancelled.',
                ]);

                return $followUp->refresh();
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

    private function resolveCustomer(?string $phone): ?Customer
    {
        if (! $phone) {
            return null;
        }

        return $this->findCustomerByPhone($phone);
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
    private function resolveAssignee(?string $executiveNumber, ?int $excludingCallId = null, bool $allowFallback = true): array
    {
        $supportStaff = $this->supportStaffByExecutiveNumber($executiveNumber);

        if ($supportStaff instanceof SupportStaff) {
            return ['assignee' => $supportStaff->user, 'fallback_from' => null, 'profile' => null];
        }

        $requestedProfile = $executiveNumber
            ? IvrAgentProfile::query()
                ->with('user')
                ->get()
                ->first(fn (IvrAgentProfile $profile): bool => $this->payloadParser->phoneDigits($profile->executive_number) === $this->payloadParser->phoneDigits($executiveNumber))
            : null;

        if ($requestedProfile?->is_available && $this->hasOpenCapacity($requestedProfile, $excludingCallId)) {
            return ['assignee' => $requestedProfile->user, 'fallback_from' => null, 'profile' => $requestedProfile];
        }

        if (! $allowFallback) {
            return ['assignee' => null, 'fallback_from' => $requestedProfile?->user, 'profile' => null];
        }

        $fallbackProfile = IvrAgentProfile::query()
            ->with('user')
            ->where('is_available', true)
            ->orderBy('priority')
            ->orderByRaw('last_assigned_at is null desc')
            ->orderBy('last_assigned_at')
            ->get()
            ->first(fn (IvrAgentProfile $profile): bool => $this->hasOpenCapacity($profile, $excludingCallId));

        return [
            'assignee' => $fallbackProfile?->user,
            'fallback_from' => $requestedProfile?->user,
            'profile' => $fallbackProfile,
        ];
    }

    /**
     * Checks whether the true EXENO owner has since become available/free of
     * capacity and, if so, moves the call to them. Never falls further back to a
     * different stand-in — that would bounce the call between agents on every
     * repeat webhook event even though nothing actually changed.
     *
     * @return array{assignee: User|null, fallback_from: User|null, profile: IvrAgentProfile|null}
     */
    private function upgradeToRequestedAgent(?string $executiveNumber, IvrCall $existing): array
    {
        $resolved = $this->resolveAssignee($executiveNumber, $existing->id, allowFallback: false);

        if ($resolved['assignee']) {
            return $resolved;
        }

        return ['assignee' => $existing->assignee, 'fallback_from' => $existing->fallbackFrom, 'profile' => null];
    }

    private function isSupportExecutiveNumber(?string $executiveNumber): bool
    {
        return $this->supportStaffByExecutiveNumber($executiveNumber) instanceof SupportStaff;
    }

    private function supportStaffByExecutiveNumber(?string $executiveNumber): ?SupportStaff
    {
        $digits = $this->payloadParser->phoneDigits($executiveNumber);

        if ($digits === '') {
            return null;
        }

        return SupportStaff::query()
            ->with('user')
            ->get()
            ->first(fn (SupportStaff $profile): bool => $this->payloadParser->phoneDigits($profile->ivr_number) === $digits);
    }

    private function hasOpenCapacity(IvrAgentProfile $profile, ?int $excludingCallId = null): bool
    {
        $openCalls = IvrCall::query()
            ->where('assigned_to', $profile->user_id)
            ->whereNull('handled_at')
            ->when($excludingCallId, fn ($query) => $query->where('id', '!=', $excludingCallId))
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
                    'phone' => $this->payloadParser->normalizePhone($data['customer_phone'] ?? null) ?: $customer->phone,
                    'alternate_phone' => $this->payloadParser->normalizePhone($data['customer_alternate_phone'] ?? null) ?: $customer->alternate_phone,
                ]);

                return $customer->fresh();
            }
        }

        if ($call->customer) {
            $call->customer->update([
                'name' => ($data['customer_name'] ?? null) ?: $call->customer->name,
                'email' => ($data['customer_email'] ?? null) ?: $call->customer->email,
                'phone' => $this->payloadParser->normalizePhone($data['customer_phone'] ?? null) ?: $call->customer->phone,
                'alternate_phone' => $this->payloadParser->normalizePhone($data['customer_alternate_phone'] ?? null) ?: $call->customer->alternate_phone,
            ]);

            return $call->customer->fresh();
        }

        $phone = $this->payloadParser->normalizePhone($data['customer_phone'] ?? $call->customer_number);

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
                'alternate_phone' => $this->payloadParser->normalizePhone($data['customer_alternate_phone'] ?? null) ?: $customer->alternate_phone,
            ]);

            return $customer->fresh();
        }

        return Customer::create([
            'name' => ($data['customer_name'] ?? null) ?: 'IVR Customer '.$phone,
            'email' => $email,
            'phone' => $phone,
            'alternate_phone' => $this->payloadParser->normalizePhone($data['customer_alternate_phone'] ?? null),
            'tags' => ['ivr'],
        ]);
    }

    private function paymentLinkForAction(Order $order, string $action, float $requestedAmount): PaymentLink
    {
        $pending = $this->ivrPendingAmount($order);

        if ($pending <= 0.01) {
            throw new InvalidArgumentException('This order is already fully paid; no further payment link is required.');
        }

        if ($action === 'partial_payment') {
            $validationMessage = $this->orderCommercialRulesService->validatePartialAmount($order, $requestedAmount, $pending);

            if ($validationMessage !== null) {
                throw new InvalidArgumentException($validationMessage);
            }

            $amount = $requestedAmount > 0 && $requestedAmount < $pending ? $requestedAmount : $pending;

            return $this->paymentLinkDeliveryService->create($order, $amount);
        }

        $amount = $pending < (float) $order->grand_total ? $pending : null;

        return $this->paymentLinkDeliveryService->create($order, $amount);
    }

    private function ivrPendingAmount(Order $order): float
    {
        return round(max(0, (float) $order->grand_total - $order->collectedAmount()), 2);
    }

    private function queuePaymentLinkNotifications(Order $order, ?Customer $customer, PaymentLink $paymentLink, string $action): void
    {
        $this->paymentLinkDeliveryService->send(
            $order->setRelation('customer', $customer ?: $order->customer),
            $paymentLink,
            $action === 'partial_payment' ? 'partial_payment' : 'full_payment',
        );
    }
}
