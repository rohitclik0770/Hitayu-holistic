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
}
