<?php

namespace App\Services;

use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\IvrCallAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class IvrDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $todayCalls = IvrCall::query()->whereDate('started_at', today());
        $executives = $this->ivrStaffProfiles();

        return [
            'metrics' => [
                'today_calls' => (clone $todayCalls)->count(),
                'answered' => (clone $todayCalls)->whereIn('status', ['answered', 'completed', 'connected'])->count(),
                'open_calls' => IvrCall::query()->whereNull('handled_at')->count(),
                'handled_today' => IvrCall::query()->whereDate('handled_at', today())->count(),
                'missed' => (clone $todayCalls)->whereIn('status', ['missed', 'no-answer', 'busy', 'failed'])->count(),
                'average_duration' => (int) ((clone $todayCalls)->avg('duration_seconds') ?? 0),
                'available_agents' => (clone $executives)->where('is_available', true)->count(),
                'total_agents' => (clone $executives)->count(),
                'pay_now' => $this->todayActions('pay_now'),
                'pay_later' => $this->todayActions('pay_later'),
                'follow_ups' => $this->todayActions('follow_up'),
                'cancelled' => $this->todayActions('cancel'),
            ],
            'agents' => (clone $executives)
                ->with('user')
                ->withCount(['calls as open_calls_count' => fn ($query) => $query->whereNull('handled_at')])
                ->orderBy('priority')
                ->limit(8)
                ->get(),
            'executiveStats' => (clone $executives)
                ->with('user')
                ->withCount([
                    'calls as open_calls_count' => fn ($query) => $query->whereNull('handled_at'),
                    'calls as answered_calls_count' => fn ($query) => $query
                        ->whereDate('started_at', today())
                        ->whereIn('status', ['answered', 'completed', 'connected']),
                    'calls as missed_calls_count' => fn ($query) => $query
                        ->whereDate('started_at', today())
                        ->whereIn('status', ['missed', 'no-answer', 'busy', 'failed']),
                    'calls as handled_calls_count' => fn ($query) => $query->whereDate('handled_at', today()),
                ])
                ->withAvg([
                    'calls as average_duration_seconds' => fn ($query) => $query->whereDate('started_at', today()),
                ], 'duration_seconds')
                ->orderByDesc('is_available')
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

    private function ivrStaffProfiles(): Builder
    {
        return IvrAgentProfile::query()
            ->whereHas('user', function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    if (Schema::hasColumn('users', 'user_type')) {
                        $query->where('user_type', 'ivr_staff');
                    }

                    $query->orWhereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery->where('name', 'ivr_staff'));
                });
            });
    }

    private function todayActions(string $action): int
    {
        return IvrCallAction::query()->where('action', $action)->whereDate('created_at', today())->count();
    }
}
