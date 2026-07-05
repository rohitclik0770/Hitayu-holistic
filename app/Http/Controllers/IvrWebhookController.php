<?php

namespace App\Http\Controllers;

use App\Services\IvrCallService;
use App\Services\LeadManagementService;
use App\Services\WebhookLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class IvrWebhookController extends Controller
{
    public function __invoke(Request $request, IvrCallService $ivrCallService, LeadManagementService $leadManagementService, WebhookLogService $webhookLogService): JsonResponse
    {
        try {
            $webhookLogService->recordAudit($request, 'ivr', 'public-webhook');
        } catch (Throwable) {
            // Audit logging must never block IVR call intake.
        }

        $call = $ivrCallService->receiveWebhook($request->all());
        $lead = $leadManagementService->createOrUpdateFromIvr($call);

        return response()->json([
            'status' => 'received',
            'call_id' => $call->id,
            'lead_id' => $lead->id,
            'lead_number' => $lead->lead_number,
            'assigned_to' => $call->assignee?->name,
            'assigned_number' => $call->assignee?->ivrAgentProfile?->executive_number,
        ]);
    }
}
