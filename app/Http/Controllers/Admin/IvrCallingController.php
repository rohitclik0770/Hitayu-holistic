<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordIvrCallActionRequest;
use App\Http\Requests\StoreIvrAgentRequest;
use App\Http\Requests\UpdateIvrAvailabilityRequest;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Services\IvrCallDeskService;
use App\Services\IvrCallService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class IvrCallingController extends Controller
{
    public function index(Request $request, IvrCallDeskService $callDeskService): View
    {
        return view('admin.ivr.index', $callDeskService->data($request));
    }

    public function storeAgent(StoreIvrAgentRequest $request): RedirectResponse
    {
        $data = $request->validated();

        IvrAgentProfile::updateOrCreate(
            ['user_id' => $data['user_id']],
            [
                'executive_number' => $data['executive_number'] ?? null,
                'priority' => $data['priority'],
                'max_open_calls' => $data['max_open_calls'],
                'is_available' => (bool) ($data['is_available'] ?? false),
            ],
        );

        return back()->with('success', 'IVR executive updated successfully.');
    }

    public function toggleAvailability(UpdateIvrAvailabilityRequest $request, IvrCallService $ivrCallService): RedirectResponse
    {
        $data = $request->validated();

        $ivrCallService->setAgentAvailability(Auth::user(), (bool) $data['is_available'], $data['executive_number'] ?? null);

        return back()->with('success', 'Your IVR availability has been updated.');
    }

    public function recordAction(RecordIvrCallActionRequest $request, IvrCall $ivrCall, IvrCallService $ivrCallService): RedirectResponse
    {
        $data = $request->validated();

        $action = $ivrCallService->recordAction($ivrCall, Auth::user(), $data);
        $message = match ($action->action) {
            'order_enquiry' => 'Order enquiry saved successfully.',
            'complaint' => 'Complaint or customer query saved successfully.',
            'pay_now' => 'PayU payment link generated for full payment.',
            'partial_payment' => 'PayU partial payment link generated.',
            'pay_later' => 'Order marked as pay later.',
            'follow_up' => 'Follow-up saved successfully.',
            'cancel' => 'Cancellation remarks saved successfully.',
            default => 'Call action saved successfully.',
        };

        return back()->with('success', $message);
    }

}
