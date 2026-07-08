<?php

namespace Tests\Feature;

use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IvrFallbackRoundRobinTest extends TestCase
{
    use RefreshDatabase;

    public function test_fallback_assignment_rotates_between_equal_priority_agents(): void
    {
        $agent1 = User::factory()->create(['name' => 'Agent One']);
        $agent2 = User::factory()->create(['name' => 'Agent Two']);

        IvrAgentProfile::create([
            'user_id' => $agent1->id,
            'executive_number' => '9000000001',
            'priority' => 100,
            'max_open_calls' => 5,
            'is_available' => true,
        ]);
        IvrAgentProfile::create([
            'user_id' => $agent2->id,
            'executive_number' => '9000000002',
            'priority' => 100,
            'max_open_calls' => 5,
            'is_available' => true,
        ]);

        // No EXENO in the payload at all, so resolveAssignee always falls back.
        $assignees = [];
        foreach (range(1, 4) as $i) {
            $this->getJson('/webhook?'.http_build_query([
                'mobileno' => '70000000'.$i,
                'RFN' => 'CALL-RR-'.$i,
                'STAT' => 'missed',
            ]))->assertOk();

            $assignees[] = IvrCall::query()
                ->where('call_reference', 'CALL-RR-'.$i)
                ->value('assigned_to');
        }

        $this->assertSame([$agent1->id, $agent2->id, $agent1->id, $agent2->id], $assignees);
    }

    public function test_repeat_webhook_upgrades_call_to_true_owner_once_they_free_up(): void
    {
        $trueOwner = User::factory()->create(['name' => 'True Owner']);
        $standIn = User::factory()->create(['name' => 'Stand In']);

        $ownerProfile = IvrAgentProfile::create([
            'user_id' => $trueOwner->id,
            'executive_number' => '9000000003',
            'priority' => 100,
            'max_open_calls' => 1,
            'is_available' => false,
        ]);
        IvrAgentProfile::create([
            'user_id' => $standIn->id,
            'executive_number' => '9000000004',
            'priority' => 200,
            'max_open_calls' => 5,
            'is_available' => true,
        ]);

        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '7000000009',
            'EXENO' => '9000000003',
            'RFN' => 'CALL-UPGRADE-1',
            'STAT' => 'missed',
        ]))->assertOk();

        $call = IvrCall::query()->where('call_reference', 'CALL-UPGRADE-1')->first();
        $this->assertSame($standIn->id, $call->assigned_to);
        $this->assertSame($trueOwner->id, $call->fallback_from);

        $ownerProfile->update(['is_available' => true]);

        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '7000000009',
            'EXENO' => '9000000003',
            'RFN' => 'CALL-UPGRADE-1',
            'STAT' => 'missed',
        ]))->assertOk();

        $call->refresh();
        $this->assertSame($trueOwner->id, $call->assigned_to);
        $this->assertNull($call->fallback_from);
    }
}
