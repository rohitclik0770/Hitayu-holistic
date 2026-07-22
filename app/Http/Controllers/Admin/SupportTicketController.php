<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportTicketRequest;
use App\Http\Requests\SupportTicketActionRequest;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\StaffDataScopeService;
use App\Services\SupportTicketService;
use App\Support\PermissionRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function index(Request $request, SupportTicketService $supportTicketService, StaffDataScopeService $staffDataScope, ?string $segment = null): View
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());
        $showDashboard = $segment === null;
        $activeSegment = $segment ?: 'all';

        $query = SupportTicket::query()
            ->with(['customer', 'order', 'ivrCall', 'assignee'])
            ->when(true, fn ($query) => $staffDataScope->applyAssignedScope($query, 'support_tickets', user: Auth::user()))
            ->when($activeSegment !== 'all', fn ($query) => $this->applySegment($query, $activeSegment))
            ->when($request->filled('source'), fn ($query) => $query->where('source', $request->string('source')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->string('category')))
            ->when($request->filled('priority'), fn ($query) => $query->where('priority', $request->string('priority')))
            ->when($request->filled('assigned_to') && $visibleUserIds->contains($request->integer('assigned_to')), fn ($query) => $query->where('assigned_to', $request->integer('assigned_to')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('date_to')))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = (string) $request->string('search');
                $query->where(function ($query) use ($search): void {
                    $query->where('ticket_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%")
                        ->orWhere('source_reference', 'like', "%{$search}%");
                });
            })
            ->latest();

        return view('admin.support.index', [
            'tickets' => $query->get(),
            'stats' => $supportTicketService->stats(),
            'staffWorkload' => $supportTicketService->staffWorkload(),
            'recentTickets' => $supportTicketService->recentTickets(),
            'segment' => $activeSegment,
            'showDashboard' => $showDashboard,
            'sources' => SupportTicket::SOURCES,
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
            'statuses' => SupportTicket::STATUSES,
            'users' => User::query()->whereIn('id', $visibleUserIds)->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['search', 'source', 'status', 'category', 'priority', 'assigned_to', 'date_from', 'date_to']),
        ]);
    }

    public function store(StoreSupportTicketRequest $request, SupportTicketService $supportTicketService): RedirectResponse
    {
        $ticket = $supportTicketService->createManual($request->validated(), Auth::user());

        return redirect()->route('support.show', $ticket)->with('success', 'Support ticket created successfully.');
    }

    public function show(SupportTicket $supportTicket, StaffDataScopeService $staffDataScope): View
    {
        abort_unless($this->canAccessTicket($supportTicket, $staffDataScope), 403);

        return view('admin.support.show', [
            'ticket' => $supportTicket->load(['customer.addresses', 'order.items', 'ivrCall', 'assignee', 'creator', 'followups.user', 'activities.user']),
            'users' => User::query()->whereIn('id', $staffDataScope->visibleUserIds(Auth::user()))->orderBy('name')->get(['id', 'name']),
            'statuses' => SupportTicket::STATUSES,
        ]);
    }

    public function action(SupportTicketActionRequest $request, SupportTicket $supportTicket, SupportTicketService $supportTicketService, StaffDataScopeService $staffDataScope): RedirectResponse
    {
        abort_unless($this->canAccessTicket($supportTicket, $staffDataScope), 403);

        $action = $request->validated('action');
        $this->ensureActionAllowed($action);

        if ($action === 'reassign') {
            abort_unless($staffDataScope->visibleUserIds(Auth::user())->contains((int) $request->validated('assigned_to')), 403);
        }

        $updatedTicket = $supportTicketService->handleAction($supportTicket, $action, $request->validated(), Auth::user());

        return redirect()->route('support.show', $updatedTicket)->with('success', 'Support ticket updated successfully.');
    }

    private function applySegment($query, string $segment): void
    {
        match ($segment) {
            'open' => $query->where('status', 'open'),
            'in-progress' => $query->where('status', 'in_progress'),
            'on-hold' => $query->where('status', 'on_hold'),
            'follow-ups' => $query->whereNotNull('followup_at')->open(),
            'ivr' => $query->where('source', 'ivr'),
            'resolved' => $query->where('status', 'resolved'),
            'closed' => $query->where('status', 'closed'),
            default => null,
        };
    }

    private function ensureActionAllowed(string $action): void
    {
        $permission = match ($action) {
            'reassign' => 'support.assign',
            'resolve', 'close' => 'support.resolve',
            default => 'support.edit',
        };

        abort_unless(PermissionRegistrar::userCan($permission), 403);
    }

    private function canAccessTicket(SupportTicket $ticket, StaffDataScopeService $staffDataScope): bool
    {
        if ($staffDataScope->canViewAll(Auth::user())) {
            return true;
        }

        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        return $visibleUserIds->contains((int) $ticket->assigned_to)
            || $visibleUserIds->contains((int) $ticket->created_by);
    }
}
