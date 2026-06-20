<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeadWebhookRequest;
use App\Services\LeadManagementService;
use Illuminate\Http\JsonResponse;

class LeadWebhookController extends Controller
{
    public function __invoke(LeadWebhookRequest $request, string $source, LeadManagementService $leadManagementService): JsonResponse
    {
        abort_unless(in_array($source, ['whatsapp', 'website', 'manual'], true), 404);

        $data = $request->validated();

        $lead = $leadManagementService->createManual($data + [
            'source' => $source,
            'source_payload' => $request->all(),
        ]);

        return response()->json([
            'status' => 'received',
            'lead_id' => $lead->id,
            'lead_number' => $lead->lead_number,
        ]);
    }
}
