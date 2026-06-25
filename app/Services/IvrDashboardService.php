<?php

namespace App\Services;

use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\IvrCallAction;

class IvrDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $todayCalls = IvrCall::query()->whereDate('started_at', today());

        return [
            'metrics' => [
                'today_calls' => (clone $todayCalls)->count(),
                'answered' => (clone $todayCalls)->whereIn('status', ['answered', 'completed', 'connected'])->count(),
                'open_calls' => IvrCall::query()->whereNull('handled_at')->count(),
                'handled_today' => IvrCall::query()->whereDate('handled_at', today())->count(),
                'missed' => (clone $todayCalls)->whereIn('status', ['missed', 'no-answer', 'busy', 'failed'])->count(),
                'average_duration' => (int) ((clone $todayCalls)->avg('duration_seconds') ?? 0),
                'available_agents' => IvrAgentProfile::query()->where('is_available', true)->count(),
                'total_agents' => IvrAgentProfile::query()->count(),
                'pay_now' => $this->todayActions('pay_now'),
                'pay_later' => $this->todayActions('pay_later'),
                'follow_ups' => $this->todayActions('follow_up'),
                'cancelled' => $this->todayActions('cancel'),
            ],
            'agents' => IvrAgentProfile::query()
                ->with('user')
                ->withCount(['calls as open_calls_count' => fn ($query) => $query->whereNull('handled_at')])
                ->orderBy('priority')
                ->limit(8)
                ->get(),
            'recentCalls' => IvrCall::query()
                ->with(['customer', 'assignee'])
                ->latest('started_at')
                ->limit(8)
                ->get(),
        ];
    }

    private function todayActions(string $action): int
    {
        return IvrCallAction::query()->where('action', $action)->whereDate('created_at', today())->count();
    }
}
