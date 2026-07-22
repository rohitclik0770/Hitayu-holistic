<?php

namespace App\Http\Controllers;

use App\Services\IvrCallService;
use App\Services\LeadManagementService;
use App\Services\SupportTicketService;
use App\Services\WebhookLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class IvrWebhookController extends Controller
{
    public function __invoke(Request $request, IvrCallService $ivrCallService, LeadManagementService $leadManagementService, SupportTicketService $supportTicketService, WebhookLogService $webhookLogService): JsonResponse
    {
        try {
            $webhookLogService->recordAudit($request, 'ivr', 'public-webhook');
        } catch (Throwable) {
            // Audit logging must never block IVR call intake.
        }

        $call = $ivrCallService->receiveWebhook($request->all());

        // A call answered by a registered Support Staff executive number is a
        // support interaction, not a sales lead — it only creates a ticket. Every
        // other call keeps behaving exactly as before and creates/updates a Lead.
        $ticket = $supportTicketService->createOrUpdateFromIvr($call);
        $lead = $ticket ? null : $leadManagementService->createOrUpdateFromIvr($call);
        $call = $call->fresh(['assignee.ivrAgentProfile']) ?: $call;

        return response()->json([
            'status' => 'received',
            'call_id' => $call->id,
            'lead_id' => $lead?->id,
            'lead_number' => $lead?->lead_number,
            'ticket_id' => $ticket?->id,
            'ticket_number' => $ticket?->ticket_number,
            'assigned_to' => $call->assignee?->name,
            'assigned_number' => $call->assignee?->ivrAgentProfile?->executive_number,
        ]);
    }
}
