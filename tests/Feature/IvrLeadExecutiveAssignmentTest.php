<?php

namespace Tests\Feature;

use App\Models\IvrAgentProfile;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IvrLeadExecutiveAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_missed_call_still_assigns_lead_to_matching_executive_number(): void
    {
        $user = User::factory()->create(['name' => 'Ankit Mishra']);
        IvrAgentProfile::create([
            'user_id' => $user->id,
            'executive_number' => '7087449879',
            'is_available' => false,
            'max_open_calls' => 0,
        ]);

        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '7888399704',
            'EXENO' => '7087449879',
            'VMN' => '8045678901',
            'RFN' => 'CALL-MISSED-1',
            'STAT' => 'missed',
        ]))->assertOk();

        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-MISSED-1',
            'status' => 'missed',
            'assigned_to' => null,
        ]);

        $lead = Lead::query()->where('source_reference', 'CALL-MISSED-1')->firstOrFail();
        $this->assertSame($user->id, $lead->assigned_to);
    }

    public function test_lead_stays_unassigned_when_executive_number_has_no_mapping(): void
    {
        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '7888399704',
            'EXENO' => '9999999999',
            'RFN' => 'CALL-NOMAP-1',
            'STAT' => 'missed',
        ]))->assertOk();

        $lead = Lead::query()->where('source_reference', 'CALL-NOMAP-1')->firstOrFail();
        $this->assertNull($lead->assigned_to);
    }
}
