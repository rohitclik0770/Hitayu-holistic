<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\PaymentLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderActionService
{
    public function __construct(
        private readonly OrderAssignmentService $orderAssignmentService,
        private readonly OrderWorkflowService $orderWorkflowService,
        private readonly PayUService $payUService,
    ) {}

    public function convert(Order $order, string $remarks): Order
    {
        return $this->markConverted($order, $remarks);
    }

    public function payNow(Order $order, string $remarks): PaymentLink
    {
        if ($this->paymentValue($order) === PaymentStatus::Paid->value) {
            throw new InvalidArgumentException('This order is already paid.');
        }

        $this->markConverted($order, $remarks);

        return $order->paymentLinks()
            ->whereIn('status', ['created', 'sent'])
            ->latest('id')
            ->first() ?: $this->payUService->generatePaymentLink($order->fresh());
    }

    public function payLater(Order $order, string $remarks): Order
    {
        $order->forceFill(['payment_status' => PaymentStatus::Pending])->save();

        return $this->markConverted($order, $remarks);
    }

    public function payPartial(Order $order, float $amount, string $remarks): PaymentLink
    {
        if ($this->paymentValue($order) === PaymentStatus::Paid->value) {
            throw new InvalidArgumentException('This order is already paid.');
        }

        if ($amount >= (float) $order->grand_total) {
            throw new InvalidArgumentException('Partial payment amount must be less than the order total.');
        }

        $this->markConverted($order, $remarks);
        $paymentLink = $this->payUService->generatePaymentLink($order->fresh());
        $paymentLink->update(['amount' => $amount]);

        return $paymentLink->fresh();
    }

    public function reject(Order $order, string $remarks): Order
    {
        $order->forceFill([
            'tags' => array_values(array_unique(array_filter([...(array) $order->tags, 'customer_rejected']))),
            'notes' => $this->appendNote($order, 'Rejected by customer: '.$remarks),
        ])->save();

        return $this->orderWorkflowService->transition($order->refresh(), OrderStatus::Cancelled, 'Rejected by customer: '.$remarks, [
            'action' => 'customer_rejected',
        ]);
    }

    public function queueIvrCall(Order $order): IvrCall
    {
        return DB::transaction(function () use ($order): IvrCall {
            $profile = $this->nextIvrProfile();
            $customerNumber = $order->customer?->phone ?: $order->shippingAddress?->phone;

            if (! $customerNumber) {
                throw new InvalidArgumentException('Customer phone number is required before queuing an IVR call.');
            }

            $this->assignOrderToUser($order, $profile->user, 'ivr_round_robin', 'Assigned automatically for IVR calling.');
            $profile->update(['last_assigned_at' => now()]);

            return $this->createOutboundCall($order, $profile, $customerNumber);
        });
    }

    public function assign(Order $order, int $assignedTo, ?string $remarks = null): User
    {
        $assignee = User::query()->findOrFail($assignedTo);

        if (! $this->orderAssignmentService->isOrderStaff($assignee)) {
            throw new InvalidArgumentException('Orders can only be assigned to order staff.');
        }

        DB::transaction(fn () => $this->assignOrderToUser($order, $assignee, 'manual', $remarks));

        return $assignee;
    }

    private function markConverted(Order $order, string $remarks): Order
    {
        $targetStatus = $this->paymentValue($order) === PaymentStatus::Paid->value
            ? OrderStatus::VerificationPending
            : OrderStatus::PaymentPending;

        $order->forceFill([
            'tags' => array_values(array_unique(array_filter([...(array) $order->tags, 'converted_to_order']))),
            'notes' => $this->appendNote($order, $remarks),
        ])->save();

        return $this->orderWorkflowService->transition($order->refresh(), $targetStatus, $remarks, [
            'action' => 'convert_to_order',
            'source' => $order->source,
        ]);
    }

    private function paymentValue(Order $order): ?string
    {
        return $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : $order->payment_status;
    }

    private function nextIvrProfile(): IvrAgentProfile
    {
        $profile = IvrAgentProfile::query()
            ->with('user')
            ->where('is_available', true)
            ->whereHas('user.roles', fn ($query) => $query->where('name', 'order_staff'))
            ->whereDoesntHave('user.roles', fn ($query) => $query->whereIn('name', ['admin', 'superadmin']))
            ->orderBy('priority')
            ->orderByRaw('last_assigned_at is null desc')
            ->orderBy('last_assigned_at')
            ->get()
            ->first(fn (IvrAgentProfile $profile): bool => $this->hasOpenCallCapacity($profile));

        if (! $profile) {
            throw new InvalidArgumentException('No available IVR executive has open call capacity.');
        }

        return $profile;
    }

    private function hasOpenCallCapacity(IvrAgentProfile $profile): bool
    {
        $openCalls = IvrCall::query()
            ->where('assigned_to', $profile->user_id)
            ->whereNull('handled_at')
            ->count();

        return $openCalls < $profile->max_open_calls;
    }

    private function createOutboundCall(Order $order, IvrAgentProfile $profile, string $customerNumber): IvrCall
    {
        return IvrCall::create([
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'assigned_to' => $profile->user_id,
            'provider' => (string) config('services.ivr.provider', 'ivr'),
            'call_reference' => 'outbound-'.Str::uuid()->toString(),
            'direction' => 'outbound',
            'customer_number' => $customerNumber,
            'virtual_number' => $profile->virtual_number,
            'executive_number' => $profile->executive_number,
            'status' => 'queued',
            'started_at' => now(),
            'assigned_at' => now(),
            'raw_payload' => ['source' => 'order_list', 'action' => 'call_customer'],
        ])->fresh('assignee');
    }

    private function assignOrderToUser(Order $order, User $assignee, string $type, ?string $remarks = null): void
    {
        OrderAssignment::query()
            ->where('order_id', $order->id)
            ->where('is_active', true)
            ->update(['is_active' => false, 'unassigned_at' => now()]);

        $assignment = OrderAssignment::create([
            'order_id' => $order->id,
            'assigned_to' => $assignee->id,
            'assigned_by' => auth()->id(),
            'assignment_type' => $type,
            'remarks' => $remarks,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        $order->forceFill([
            'assigned_to' => $assignee->id,
            'assigned_at' => $assignment->assigned_at,
        ])->save();
    }

    private function appendNote(Order $order, string $note): string
    {
        return trim(implode("\n", array_filter([
            $order->notes,
            now()->format('d M Y H:i').' - '.$note,
        ])));
    }
}
