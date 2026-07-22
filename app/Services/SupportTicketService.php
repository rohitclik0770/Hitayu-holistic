<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\IvrCall;
use App\Models\SupportStaff;
use App\Models\SupportTicket;
use App\Models\SupportTicketFollowup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SupportTicketService
{
    public function __construct(
        private readonly StaffDataScopeService $staffDataScope,
        private readonly CallStatusNotificationService $callStatusNotificationService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createManual(array $data, ?User $actor = null): SupportTicket
    {
        return DB::transaction(function () use ($data, $actor): SupportTicket {
            $customer = $this->resolveCustomer($data);
            $ticket = $this->upsertTicket('manual', $data['source_reference'] ?? null, $customer, $data, $actor);

            if (! $ticket->assigned_to) {
                $this->assignRoundRobin($ticket, $actor, 'Manual ticket created.');
            }

            return $ticket->fresh($this->detailRelations());
        });
    }

    /**
     * Only creates/updates a ticket when the call's executive number is
     * registered to a Support Staff member. Returns null otherwise so the
     * caller can fall back to the existing Lead-creation flow for the call.
     */
    public function createOrUpdateFromIvr(IvrCall $call): ?SupportTicket
    {
        $staff = $this->resolveStaffByExecutiveNumber($call->executive_number);

        if (! $staff) {
            return null;
        }

        $ticket = DB::transaction(function () use ($call, $staff): SupportTicket {
            $data = [
                'customer_name' => $call->customer?->name,
                'phone' => $call->customer?->phone ?: $call->customer_number,
                'email' => $call->customer?->email,
                'source_reference' => $call->call_reference,
                'subject' => 'IVR call - '.($call->status ?: 'received'),
                'status' => 'open',
                'last_remark' => trim('IVR call '.$call->status),
                'source_payload' => $call->raw_payload,
            ];

            $customer = $call->customer ?: $this->resolveCustomer($data);
            $ticket = $this->upsertTicket('ivr', $call->call_reference, $customer, $data + [
                'order_id' => $call->order_id,
                'ivr_call_id' => $call->id,
            ]);

            // Ownership always follows the executive number the webhook reports,
            // mirroring the IVR lead assignment policy, so a ticket never lands
            // with the wrong support staff member even if they're at capacity.
            if ((int) $ticket->assigned_to !== $staff->user_id) {
                $this->assignTo($ticket, $staff->user, null, 'Support ticket assigned to executive number '.$call->executive_number.'.', 'ivr_executive_number');
            }

            if ((int) $call->assigned_to !== $staff->user_id || $call->fallback_from !== null) {
                $call->update([
                    'assigned_to' => $staff->user_id,
                    'fallback_from' => null,
                    'assigned_at' => $call->assigned_at ?: now(),
                ]);
            }

            return $ticket->fresh($this->detailRelations());
        });

        $notifiableCall = $ticket->ivrCall?->fresh(['assignee', 'fallbackFrom', 'customer', 'supportTicket']);

        if ($notifiableCall instanceof IvrCall) {
            $this->callStatusNotificationService->notify($notifiableCall);
        }

        return $ticket;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function handleAction(SupportTicket $ticket, string $action, array $data, ?User $actor = null): SupportTicket
    {
        return DB::transaction(function () use ($ticket, $action, $data, $actor): SupportTicket {
            match ($action) {
                'follow_up', 'reminder' => $this->addFollowup($ticket, $data, $actor, $action),
                'complete_followup' => $this->completeFollowup($ticket, $data, $actor),
                'reassign' => $this->assignTo($ticket, User::findOrFail((int) $data['assigned_to']), $actor, $data['remarks'] ?? null, 'manual'),
                'status' => $this->changeStatus($ticket, (string) $data['status'], $data, $actor),
                'resolve' => $this->resolveTicket($ticket, $data, $actor),
                'close' => $this->closeTicket($ticket, $data, $actor),
                'note' => $this->activity($ticket, 'note_added', $data['remarks'] ?? 'Note added.', $data, $actor),
                'update_customer' => $this->updateCustomerDetails($ticket, $data, $actor),
                default => null,
            };

            return $ticket->fresh($this->detailRelations());
        });
    }

    public function assignRoundRobin(SupportTicket $ticket, ?User $actor = null, ?string $remarks = null): ?SupportStaff
    {
        $profile = SupportStaff::query()
            ->with('user')
            ->where('is_available', true)
            ->orderBy('priority')
            ->orderByRaw('last_assigned_at is null desc')
            ->orderBy('last_assigned_at')
            ->get()
            ->first(fn (SupportStaff $profile): bool => $this->hasOpenCapacity($profile));

        if (! $profile) {
            return null;
        }

        $this->assignTo($ticket, $profile->user, $actor, $remarks, 'round_robin');
        $profile->update(['last_assigned_at' => now()]);

        return $profile;
    }

    public function stats(): array
    {
        return [
            'total' => $this->scopedTicketQuery()->count(),
            'open' => $this->scopedTicketQuery()->where('status', 'open')->count(),
            'in_progress' => $this->scopedTicketQuery()->where('status', 'in_progress')->count(),
            'on_hold' => $this->scopedTicketQuery()->where('status', 'on_hold')->count(),
            'today_created' => $this->scopedTicketQuery()->whereDate('created_at', today())->count(),
            'today_followups' => $this->scopedTicketQuery()->whereDate('followup_at', today())->count(),
            'overdue_followups' => $this->scopedTicketQuery()->whereNotNull('followup_at')->where('followup_at', '<', now())->whereNotIn('status', ['resolved', 'closed'])->count(),
            'resolved' => $this->scopedTicketQuery()->where('status', 'resolved')->count(),
            'closed' => $this->scopedTicketQuery()->where('status', 'closed')->count(),
            'ivr_sourced' => $this->scopedTicketQuery()->where('source', 'ivr')->count(),
        ];
    }

    /**
     * Ticket counts per support staff member, used by the support dashboard's
     * workload panel (mirrors the IVR dashboard's executive performance table).
     *
     * @return Collection<int, array{profile: SupportStaff, open_count: int<0, max>, resolved_count: int<0, max>}>
     */
    public function staffWorkload(): Collection
    {
        $visibleUserIds = $this->staffDataScope->visibleUserIds();

        return SupportStaff::query()
            ->with('user')
            ->whereIn('user_id', $visibleUserIds)
            ->orderBy('priority')
            ->get()
            ->map(fn (SupportStaff $profile): array => [
                'profile' => $profile,
                'open_count' => SupportTicket::query()->where('assigned_to', $profile->user_id)->whereNotIn('status', ['resolved', 'closed'])->count(),
                'resolved_count' => SupportTicket::query()->where('assigned_to', $profile->user_id)->where('status', 'resolved')->count(),
            ]);
    }

    /**
     * @return Collection<int, SupportTicket>
     */
    public function recentTickets(int $limit = 6): Collection
    {
        return $this->scopedTicketQuery()->with(['assignee'])->latest()->take($limit)->get();
    }

    /**
     * @return Builder<SupportTicket>
     */
    private function scopedTicketQuery(): Builder
    {
        return $this->staffDataScope->applyAssignedScope(SupportTicket::query(), 'support_tickets');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upsertTicket(string $source, ?string $reference, ?Customer $customer, array $data, ?User $actor = null): SupportTicket
    {
        $phone = $this->normalizePhone($data['phone'] ?? $customer?->phone);
        $query = SupportTicket::query()->where('source', $source);

        $ticket = $reference ? (clone $query)->where('source_reference', $reference)->first() : null;
        $ticket ??= $phone ? (clone $query)->where('phone', $phone)->open()->latest()->first() : null;
        $isNew = ! $ticket;
        $ticket ??= new SupportTicket(['ticket_number' => $this->nextTicketNumber(), 'source' => $source, 'source_reference' => $reference]);

        $ticket->fill([
            'customer_id' => $customer?->id,
            'order_id' => $data['order_id'] ?? $ticket->order_id,
            'ivr_call_id' => $data['ivr_call_id'] ?? $ticket->ivr_call_id,
            'created_by' => $ticket->created_by ?: $actor?->id,
            'source' => $source,
            'source_reference' => $reference ?: $ticket->source_reference,
            'status' => $data['status'] ?? $ticket->status ?? 'open',
            'category' => $data['category'] ?? $ticket->category ?? 'general',
            'priority' => $data['priority'] ?? $ticket->priority ?? 'medium',
            'customer_name' => $data['customer_name'] ?? ($customer instanceof Customer ? $customer->name : null) ?? $ticket->customer_name,
            'phone' => $phone ?: $ticket->phone,
            'email' => $data['email'] ?? ($customer instanceof Customer ? $customer->email : null) ?? $ticket->email,
            'subject' => $data['subject'] ?? $ticket->subject,
            'description' => $data['description'] ?? $ticket->description,
            'followup_at' => $data['followup_at'] ?? $ticket->followup_at,
            'last_remark' => $data['last_remark'] ?? $ticket->last_remark,
            'source_payload' => $data['source_payload'] ?? $ticket->source_payload,
        ]);
        $ticket->save();

        $this->activity($ticket, $isNew ? 'ticket_created' : 'ticket_updated', $data['last_remark'] ?? ($isNew ? 'Ticket created.' : 'Duplicate ticket updated.'), $data, $actor);

        return $ticket;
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
                'name' => $data['customer_name'] ?? $data['name'] ?? 'Support Customer',
                'phone' => $phone,
                'email' => $email,
                'tags' => array_values(array_unique(array_filter([...(array) ($data['tags'] ?? []), 'support']))),
            ],
        );
    }

    private function resolveStaffByExecutiveNumber(?string $executiveNumber): ?SupportStaff
    {
        $digits = $this->phoneDigits($executiveNumber);

        if ($digits === '') {
            return null;
        }

        return SupportStaff::query()
            ->with('user')
            ->get()
            ->first(fn (SupportStaff $profile): bool => $this->phoneDigits($profile->ivr_number) === $digits);
    }

    private function hasOpenCapacity(SupportStaff $profile): bool
    {
        $open = SupportTicket::query()
            ->where('assigned_to', $profile->user_id)
            ->whereNotIn('status', ['resolved', 'closed'])
            ->count();

        return $open < $profile->max_open_tickets;
    }

    private function phoneDigits(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    private function assignTo(SupportTicket $ticket, User $assignee, ?User $actor = null, ?string $remarks = null, string $type = 'manual'): SupportTicket
    {
        $ticket->update([
            'assigned_to' => $assignee->id,
            'assigned_at' => now(),
            'status' => in_array($ticket->status, ['open', null], true) ? 'in_progress' : $ticket->status,
            'last_remark' => $remarks ?: $ticket->last_remark,
        ]);

        $this->activity($ticket, $type === 'round_robin' ? 'assigned' : 'reassigned', $remarks ?: 'Ticket assigned.', ['assigned_to' => $assignee->id], $actor);

        return $ticket;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function addFollowup(SupportTicket $ticket, array $data, ?User $actor, string $event): SupportTicketFollowup
    {
        $followup = SupportTicketFollowup::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $actor?->id,
            'followup_at' => Carbon::parse($data['followup_at']),
            'remarks' => $data['remarks'],
        ]);

        $ticket->update(['followup_at' => $followup->followup_at, 'last_remark' => $data['remarks']]);
        $this->activity($ticket, $event === 'reminder' ? 'reminder_added' : 'followup_added', $data['remarks'], ['followup_at' => $followup->followup_at], $actor);

        return $followup;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function completeFollowup(SupportTicket $ticket, array $data, ?User $actor): void
    {
        $followup = $ticket->followups()->where('is_completed', false)->latest('followup_at')->first();

        if ($followup) {
            $followup->update(['is_completed' => true, 'completed_at' => now()]);
        }

        $ticket->update(['last_remark' => $data['remarks']]);
        $this->activity($ticket, 'followup_completed', $data['remarks'], ['followup_id' => $followup instanceof SupportTicketFollowup ? $followup->id : null], $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function changeStatus(SupportTicket $ticket, string $status, array $data, ?User $actor): void
    {
        $ticket->update(['status' => $status, 'last_remark' => $data['remarks'] ?? $ticket->last_remark]);
        $this->activity($ticket, 'status_changed', $data['remarks'] ?? "Status changed to {$status}.", ['status' => $status], $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveTicket(SupportTicket $ticket, array $data, ?User $actor): void
    {
        $ticket->update([
            'status' => 'resolved',
            'resolved_at' => now(),
            'resolution_notes' => $data['remarks'] ?? $ticket->resolution_notes,
            'last_remark' => $data['remarks'] ?? $ticket->last_remark,
        ]);
        $this->activity($ticket, 'resolved', $data['remarks'] ?? 'Ticket resolved.', $data, $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function closeTicket(SupportTicket $ticket, array $data, ?User $actor): void
    {
        $ticket->update(['status' => 'closed', 'closed_at' => now(), 'last_remark' => $data['remarks'] ?? $ticket->last_remark]);
        $this->activity($ticket, 'closed', $data['remarks'] ?? 'Ticket closed.', $data, $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateCustomerDetails(SupportTicket $ticket, array $data, ?User $actor): void
    {
        $name = trim((string) ($data['customer_name'] ?? ''));
        $phone = $this->normalizePhone($data['phone'] ?? null);
        $email = trim((string) ($data['email'] ?? '')) ?: null;

        $ticket->loadMissing(['customer', 'ivrCall.customer']);
        $ticketCustomer = $ticket->customer;
        $customer = $ticketCustomer instanceof Customer ? $ticketCustomer : null;
        $ivrCall = $ticket->ivrCall;
        if (! $customer && $ivrCall instanceof IvrCall) {
            $ivrCustomer = $ivrCall->customer;
            $customer = $ivrCustomer instanceof Customer ? $ivrCustomer : null;
        }
        $customer ??= $this->resolveCustomer([
            'customer_name' => $name,
            'phone' => $phone,
            'email' => $email,
        ]);

        if ($customer) {
            $customer->update([
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
            ]);
        }

        $ticket->update([
            'customer_id' => $customer?->id ?: $ticket->customer_id,
            'customer_name' => $name,
            'phone' => $phone,
            'email' => $email,
            'last_remark' => $data['remarks'] ?? $ticket->last_remark,
        ]);

        $this->activity(
            $ticket,
            'customer_details_updated',
            $data['remarks'] ?? 'Customer details updated.',
            [
                'customer_name' => $name,
                'phone' => $phone,
                'email' => $email,
                'customer_id' => $customer?->id,
            ],
            $actor,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function activity(SupportTicket $ticket, string $event, ?string $description = null, array $payload = [], ?User $actor = null): void
    {
        $ticket->activities()->create([
            'user_id' => $actor?->id,
            'event' => $event,
            'description' => $description,
            'payload' => $payload,
        ]);
    }

    private function nextTicketNumber(): string
    {
        return 'TCKT-'.now()->format('Ymd').'-'.str_pad((string) ((SupportTicket::withTrashed()->whereDate('created_at', today())->count()) + 1), 4, '0', STR_PAD_LEFT);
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

    /**
     * @return array<int, string>
     */
    private function detailRelations(): array
    {
        return ['customer', 'order', 'ivrCall', 'assignee', 'followups.user', 'activities.user'];
    }
}
