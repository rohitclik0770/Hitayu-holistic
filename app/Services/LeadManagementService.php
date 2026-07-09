<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadFollowup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentLink;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LeadManagementService
{
    public function __construct(
        private readonly PaymentLinkDeliveryService $paymentLinkDeliveryService,
        private readonly StaffDataScopeService $staffDataScope,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createManual(array $data, ?User $actor = null): Lead
    {
        return DB::transaction(function () use ($data, $actor): Lead {
            $customer = $this->resolveCustomer($data);
            $lead = $this->upsertLead('manual', $data['source_reference'] ?? null, $customer, $data, $actor);
            $this->assignRoundRobin($lead, $actor, 'Manual lead created.');

            return $lead->fresh($this->detailRelations());
        });
    }

    public function createOrUpdateFromIvr(IvrCall $call): Lead
    {
        return DB::transaction(function () use ($call): Lead {
            $existingLead = Lead::query()
                ->where('source', 'ivr')
                ->where(function (Builder $query) use ($call): void {
                    $query->where('source_reference', $call->call_reference)
                        ->orWhere('ivr_call_id', $call->id);
                })
                ->first();

            $data = [
                'customer_name' => $call->customer?->name,
                'phone' => $call->customer?->phone ?: $call->customer_number,
                'email' => $call->customer?->email,
                'source_reference' => $call->call_reference,
                'source_payload' => array_replace(
                    is_array($existingLead?->source_payload) ? $existingLead->source_payload : [],
                    is_array($call->raw_payload) ? $call->raw_payload : [],
                ),
            ];

            // The first (answered) webhook intentionally has no STAT. It must
            // still create the lead immediately. Completion webhooks sharing
            // the RFN enrich that lead without resetting an agent's workflow.
            if (! $existingLead) {
                $data['status'] = 'new';
                $data['payment_status'] = 'pending';
                $data['last_remark'] = trim('IVR call '.$call->status);
            }

            $customer = $call->customer ?: $this->resolveCustomer($data);
            $lead = $this->upsertLead('ivr', $call->call_reference, $customer, $data + [
                'order_id' => $call->order_id,
                'ivr_call_id' => $call->id,
            ]);

            // Ownership of an IVR lead always follows the executive number the webhook
            // reports (EXENO), even for missed/unanswered calls — regardless of whether
            // that agent was available/at capacity for live call routing. If the number
            // isn't mapped to any agent, the lead is left unassigned rather than falling
            // back to round robin, so it doesn't land with the wrong person.
            $executiveUser = $this->resolveUserByExecutiveNumber($call->executive_number);

            if ($executiveUser && (int) $lead->assigned_to !== $executiveUser->id) {
                $this->assignTo($lead, $executiveUser, null, 'IVR lead assigned to executive number '.$call->executive_number.'.', 'ivr_executive_number');
            }

            return $lead->fresh($this->detailRelations());
        });
    }

    public function createOrUpdateFromOrder(Order $order): Lead
    {
        return DB::transaction(function () use ($order): Lead {
            $paymentStatus = $this->enumValue($order->payment_status);
            $isPartial = $paymentStatus === PaymentStatus::Paid->value && (float) $order->payments()->sum('amount') < (float) $order->grand_total;
            $leadStatus = $paymentStatus === PaymentStatus::Paid->value ? 'converted' : 'payment_pending';

            if ($paymentStatus === PaymentStatus::Paid->value && ! $isPartial) {
                $leadStatus = 'converted';
            }

            $lead = $this->upsertLead(
                in_array($order->source, ['shopify', 'manual', 'ivr'], true) ? (string) $order->source : 'shopify',
                $order->shopify_order_id ?: $order->source_reference ?: $order->order_number,
                $order->customer,
                [
                    'order_id' => $order->id,
                    'customer_name' => $order->customer?->name,
                    'phone' => $order->customer?->phone,
                    'email' => $order->customer?->email,
                    'amount' => $order->grand_total,
                    'status' => $isPartial ? 'partial_paid' : $leadStatus,
                    'payment_status' => $isPartial ? 'partial_paid' : ($paymentStatus === PaymentStatus::Paid->value ? 'paid' : 'pending'),
                    'last_remark' => $paymentStatus === PaymentStatus::Paid->value ? 'Shopify paid order synced.' : 'Shopify unpaid order captured as lead.',
                    'source_payload' => $order->raw_payload,
                ],
            );

            if (! $lead->assigned_to && $lead->status !== 'converted') {
                $this->assignRoundRobin($lead, null, 'Shopify unpaid lead auto-assigned.');
            }

            return $lead->fresh($this->detailRelations());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function handleAction(Lead $lead, string $action, array $data, ?User $actor = null): Lead
    {
        return DB::transaction(function () use ($lead, $action, $data, $actor): Lead {
            match ($action) {
                'payment_link' => $this->sendPaymentLink($lead, $actor),
                'pay_later' => $this->markPayLater($lead, $data, $actor),
                'partial_payment' => $this->markPartialPayment($lead, $data, $actor),
                'follow_up', 'reminder' => $this->addFollowup($lead, $data, $actor, $action),
                'complete_followup' => $this->completeFollowup($lead, $data, $actor),
                'reject' => $this->closeLead($lead, 'rejected', $data, $actor),
                'cancel' => $this->closeLead($lead, 'cancelled', $data, $actor),
                'reassign' => $this->assignTo($lead, User::findOrFail((int) $data['assigned_to']), $actor, $data['remarks'] ?? null, 'manual'),
                'note' => $this->activity($lead, 'note_added', $data['remarks'] ?? 'Note added.', $data, $actor),
                'convert' => $this->convertToOrder($lead, $actor, $data['remarks'] ?? null),
                default => null,
            };

            return $lead->fresh($this->detailRelations());
        });
    }

    public function assignRoundRobin(Lead $lead, ?User $actor = null, ?string $remarks = null): ?LeadAssignment
    {
        $users = User::query()
            ->where(function (Builder $query): void {
                $query->whereHas('roles', fn (Builder $roleQuery) => $roleQuery->whereIn('name', ['admin', 'sales', 'sales_team', 'superadmin']))
                    ->orWhereHas('roles.permissions', fn (Builder $permissionQuery) => $permissionQuery->where('name', 'leads.assign'));
            })
            ->orderBy('id')
            ->get();

        if ($users->isEmpty()) {
            return null;
        }

        $lastAssignedTo = LeadAssignment::query()->latest('assigned_at')->value('assigned_to');
        $assignee = $users->first(fn (User $user): bool => is_int($lastAssignedTo) && $user->id > $lastAssignedTo) ?: $users->first();

        return $this->assignTo($lead, $assignee, $actor, $remarks, 'round_robin');
    }

    public function stats(): array
    {
        return [
            'total' => $this->scopedLeadQuery()->count(),
            'new' => $this->scopedLeadQuery()->where('status', 'new')->count(),
            'assigned' => $this->scopedLeadQuery()->whereNotNull('assigned_to')->whereNotIn('status', ['converted', 'rejected', 'cancelled'])->count(),
            'today_followups' => $this->scopedLeadQuery()->whereDate('followup_at', today())->count(),
            'overdue_followups' => $this->scopedLeadQuery()->whereNotNull('followup_at')->where('followup_at', '<', now())->whereNotIn('status', ['converted', 'rejected', 'cancelled'])->count(),
            'payment_pending' => $this->scopedLeadQuery()->where('status', 'payment_pending')->count(),
            'converted' => $this->scopedLeadQuery()->where('status', 'converted')->count(),
            'rejected' => $this->scopedLeadQuery()->whereIn('status', ['rejected', 'cancelled'])->count(),
        ];
    }

    /**
     * @return Builder<Lead>
     */
    private function scopedLeadQuery(): Builder
    {
        return $this->staffDataScope->applyAssignedScope(Lead::query(), 'leads');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upsertLead(string $source, ?string $reference, ?Customer $customer, array $data, ?User $actor = null): Lead
    {
        $phone = $this->normalizePhone($data['phone'] ?? $customer?->phone);
        $query = Lead::query()->where('source', $source);

        if ($reference) {
            $lead = (clone $query)->where('source_reference', $reference)->first();
        } else {
            $lead = null;
        }

        $lead ??= $phone ? (clone $query)->where('phone', $phone)->open()->latest()->first() : null;
        $isNew = ! $lead;
        $lead ??= new Lead(['lead_number' => $this->nextLeadNumber(), 'source' => $source, 'source_reference' => $reference]);

        $lead->fill([
            'customer_id' => $customer?->id,
            'order_id' => $data['order_id'] ?? $lead->order_id,
            'ivr_call_id' => $data['ivr_call_id'] ?? $lead->ivr_call_id,
            'created_by' => $lead->created_by ?: $actor?->id,
            'source' => $source,
            'source_reference' => $reference ?: $lead->source_reference,
            'status' => $data['status'] ?? $lead->status ?? 'new',
            'payment_status' => $data['payment_status'] ?? $lead->payment_status ?? 'pending',
            'lead_type' => $data['lead_type'] ?? $lead->lead_type ?? ((isset($data['product_id'], $data['product_variant_id'])) ? 'product_buying' : 'inquiry'),
            'customer_name' => $data['customer_name'] ?? ($customer instanceof Customer ? $customer->name : null) ?? $lead->customer_name,
            'phone' => $phone ?: $lead->phone,
            'email' => $data['email'] ?? ($customer instanceof Customer ? $customer->email : null) ?? $lead->email,
            'product_id' => $data['product_id'] ?? $lead->product_id,
            'product_variant_id' => $data['product_variant_id'] ?? $lead->product_variant_id,
            'product_name' => $data['product_name'] ?? $this->productName($data) ?? $lead->product_name,
            'sku' => $data['sku'] ?? $this->variantSku($data) ?? $lead->sku,
            'quantity' => (int) ($data['quantity'] ?? $lead->quantity ?: 1),
            'unit_price' => (float) ($data['unit_price'] ?? $this->variantPrice($data) ?? $lead->unit_price ?: 0),
            'amount' => (float) ($data['amount'] ?? $lead->amount ?: (($data['quantity'] ?? 1) * ($data['unit_price'] ?? $this->variantPrice($data) ?? 0))),
            'followup_at' => $data['followup_at'] ?? $lead->followup_at,
            'last_remark' => $data['last_remark'] ?? $lead->last_remark,
            'source_payload' => $data['source_payload'] ?? $lead->source_payload,
        ]);
        $lead->save();

        $this->activity($lead, $isNew ? 'lead_created' : 'lead_updated', $data['last_remark'] ?? ($isNew ? 'Lead created.' : 'Duplicate lead updated.'), $data, $actor);

        return $lead;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveCustomer(array $data): ?Customer
    {
        $phone = $this->normalizePhone($data['phone'] ?? $data['customer_phone'] ?? null);
        $email = $data['email'] ?? $data['customer_email'] ?? null;

        if (! $phone && ! $email) {
            return null;
        }

        return Customer::updateOrCreate(
            $email ? ['email' => $email] : ['phone' => $phone],
            [
                'name' => $data['customer_name'] ?? $data['name'] ?? 'Lead Customer',
                'phone' => $phone,
                'email' => $email,
                'tags' => array_values(array_unique(array_filter([...(array) ($data['tags'] ?? []), 'lead']))),
            ],
        );
    }

    private function resolveUserByExecutiveNumber(?string $executiveNumber): ?User
    {
        $digits = $this->phoneDigits($executiveNumber);

        if ($digits === '') {
            return null;
        }

        return IvrAgentProfile::query()
            ->with('user')
            ->get()
            ->first(fn (IvrAgentProfile $profile): bool => $this->phoneDigits($profile->executive_number) === $digits)
            ?->user;
    }

    private function phoneDigits(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    private function assignTo(Lead $lead, User $assignee, ?User $actor = null, ?string $remarks = null, string $type = 'manual'): LeadAssignment
    {
        LeadAssignment::where('lead_id', $lead->id)->where('is_active', true)->update(['is_active' => false, 'unassigned_at' => now()]);

        $assignment = LeadAssignment::create([
            'lead_id' => $lead->id,
            'assigned_to' => $assignee->id,
            'assigned_by' => $actor?->id,
            'assignment_type' => $type,
            'remarks' => $remarks,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        $lead->update([
            'assigned_to' => $assignee->id,
            'assigned_at' => $assignment->assigned_at,
            'status' => in_array($lead->status, ['new', null], true) ? 'assigned' : $lead->status,
            'last_remark' => $remarks ?: $lead->last_remark,
        ]);

        $this->activity($lead, $type === 'round_robin' ? 'assigned' : 'reassigned', $remarks ?: 'Lead assigned.', ['assigned_to' => $assignee->id], $actor);

        return $assignment;
    }

    private function sendPaymentLink(Lead $lead, ?User $actor = null): PaymentLink
    {
        $order = $lead->order instanceof Order ? $lead->order : $this->convertToOrder($lead, $actor, 'Order created for payment link.');
        $link = $this->paymentLinkDeliveryService->create($order);
        $this->paymentLinkDeliveryService->send($link->order ?: $order->fresh('customer'), $link);

        $lead->update(['status' => 'payment_pending', 'payment_status' => 'pending', 'last_remark' => 'Payment link generated.']);
        $this->activity($lead, 'payment_link_sent', 'Payment link generated.', ['payment_link_id' => $link->id, 'url' => $link->url], $actor);

        return $link;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function markPayLater(Lead $lead, array $data, ?User $actor = null): void
    {
        $lead->update(['status' => 'payment_pending', 'payment_status' => 'pay_later', 'last_remark' => $data['remarks'] ?? 'Customer will pay later.']);
        $this->activity($lead, 'pay_later_marked', $data['remarks'] ?? 'Pay later marked.', $data, $actor);
    }

    private function markPartialPayment(Lead $lead, array $data, ?User $actor = null): void
    {
        $lead->update(['status' => 'partial_paid', 'payment_status' => 'partial_paid', 'last_remark' => $data['remarks'] ?? 'Partial payment marked.']);
        $this->activity($lead, 'partial_payment_marked', $data['remarks'] ?? 'Partial payment marked.', $data, $actor);
    }

    private function addFollowup(Lead $lead, array $data, ?User $actor, string $event): LeadFollowup
    {
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id,
            'user_id' => $actor?->id,
            'followup_at' => Carbon::parse($data['followup_at']),
            'remarks' => $data['remarks'],
        ]);

        $lead->update(['status' => 'follow_up', 'followup_at' => $followup->followup_at, 'last_remark' => $data['remarks']]);
        $this->activity($lead, $event === 'reminder' ? 'reminder_added' : 'followup_added', $data['remarks'], ['followup_at' => $followup->followup_at], $actor);

        return $followup;
    }

    private function completeFollowup(Lead $lead, array $data, ?User $actor): void
    {
        $followup = $lead->followups()->where('is_completed', false)->latest('followup_at')->first();

        if ($followup) {
            $followup->update(['is_completed' => true, 'completed_at' => now()]);
        }

        $lead->update(['last_remark' => $data['remarks']]);
        $this->activity($lead, 'followup_completed', $data['remarks'], ['followup_id' => $followup instanceof LeadFollowup ? $followup->id : null], $actor);
    }

    private function closeLead(Lead $lead, string $status, array $data, ?User $actor): void
    {
        $lead->update(['status' => $status, 'last_remark' => $data['remarks']]);
        $this->activity($lead, $status, $data['remarks'], $data, $actor);
    }

    private function convertToOrder(Lead $lead, ?User $actor = null, ?string $remarks = null): Order
    {
        if ($lead->order instanceof Order) {
            $order = $lead->order;
        } else {
            $customer = $lead->customer instanceof Customer ? $lead->customer : new Customer([
                'name' => $lead->customer_name ?: 'Lead Customer',
                'phone' => $lead->phone,
                'email' => $lead->email,
                'tags' => ['lead'],
            ]);
            $customer->save();
            $amount = $lead->amount ?: ($lead->quantity * $lead->unit_price);
            $order = new Order([
                'customer_id' => $customer->id,
                'order_number' => 'LEAD-'.now()->format('YmdHis').'-'.$lead->id,
                'source' => $lead->source,
                'source_reference' => $lead->lead_number,
                'status' => $lead->payment_status === 'paid' ? OrderStatus::VerificationPending : OrderStatus::PaymentPending,
                'payment_status' => $lead->payment_status === 'paid' ? PaymentStatus::Paid : PaymentStatus::Pending,
                'subtotal' => $amount,
                'grand_total' => $amount,
                'currency' => 'INR',
                'ordered_at' => now(),
                'assigned_to' => $lead->assigned_to,
                'assigned_at' => $lead->assigned_at,
                'raw_payload' => ['lead_id' => $lead->id],
            ]);
            $order->save();

            $item = new OrderItem([
                'order_id' => $order->id,
                'product_id' => $lead->product_id,
                'product_variant_id' => $lead->product_variant_id,
                'sku' => $lead->sku,
                'name' => $lead->product_name ?: 'Lead Order Item',
                'quantity' => max(1, (int) $lead->quantity),
                'unit_price' => $lead->unit_price,
                'line_total' => $amount,
                'raw_payload' => ['lead_id' => $lead->id],
            ]);
            $item->save();
        }

        $lead->update(['order_id' => $order->id, 'status' => 'converted', 'converted_at' => now(), 'last_remark' => $remarks ?: 'Lead converted to order.']);
        $this->activity($lead, 'converted_to_order', $remarks ?: 'Lead converted to order.', ['order_id' => $order->id], $actor);

        return $order;
    }

    private function activity(Lead $lead, string $event, ?string $description = null, array $payload = [], ?User $actor = null): void
    {
        $lead->activities()->create([
            'user_id' => $actor?->id,
            'event' => $event,
            'description' => $description,
            'payload' => $payload,
        ]);
    }

    private function productName(array $data): ?string
    {
        if (! ($data['product_id'] ?? null)) {
            return null;
        }

        return Product::query()->whereKey($data['product_id'])->value('name');
    }

    private function variantSku(array $data): ?string
    {
        if (! ($data['product_variant_id'] ?? null)) {
            return null;
        }

        return ProductVariant::query()->whereKey($data['product_variant_id'])->value('sku');
    }

    private function variantPrice(array $data): ?float
    {
        if (! ($data['product_variant_id'] ?? null)) {
            return null;
        }

        return (float) ProductVariant::query()->whereKey($data['product_variant_id'])->value('price');
    }

    private function nextLeadNumber(): string
    {
        return 'LD-'.now()->format('Ymd').'-'.str_pad((string) ((Lead::withTrashed()->whereDate('created_at', today())->count()) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function normalizePhone(mixed $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        if ($digits === '') {
            return null;
        }

        $digits = strlen($digits) > 10 ? substr($digits, -10) : $digits;

        return '+91'.$digits;
    }

    private function enumValue(mixed $value): string
    {
        return $value instanceof \BackedEnum ? (string) $value->value : (string) $value;
    }

    private function detailRelations(): array
    {
        return ['customer.orders.items', 'order.items', 'ivrCall', 'assignee', 'assignments.assignee', 'followups.user', 'activities.user'];
    }
}
