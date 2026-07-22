<?php

namespace Tests\Feature;

use App\Models\IvrAgentProfile;
use App\Models\Lead;
use App\Models\SupportStaff;
use App\Models\User;
use App\Models\WebhookLog;
use App\Notifications\CallAnsweredNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class IvrWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_answered_event_without_status_creates_lead_immediately_and_completion_event_only_enriches_it(): void
    {
        $firstResponse = $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'VMN' => '01140000000',
            'EXENO' => '9876543210',
            'RFN' => 'CALL-TWO-STAGE-1',
        ]))->assertOk();

        $leadId = $firstResponse->json('lead_id');

        $this->assertNotNull($leadId);
        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-TWO-STAGE-1',
            'customer_number' => '+919810244068',
            'status' => 'answered',
            'recording_file' => null,
        ]);
        $this->assertDatabaseHas('leads', [
            'id' => $leadId,
            'source_reference' => 'CALL-TWO-STAGE-1',
            'status' => 'new',
        ]);

        Lead::query()->findOrFail($leadId)->update([
            'status' => 'follow_up',
            'last_remark' => 'Agent scheduled a follow-up.',
        ]);

        $secondResponse = $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'VMN' => '01140000000',
            'Time' => '2026-07-09 10:00:00',
            'END' => '2026-07-09 10:02:05',
            'DURATION' => '125',
            'EXENO' => '9876543210',
            'STAT' => 'ANSWERED',
            'REC' => 'CALL-TWO-STAGE-1.mp3',
            'RFN' => 'CALL-TWO-STAGE-1',
        ]))->assertOk();

        $this->assertSame($leadId, $secondResponse->json('lead_id'));
        $this->assertDatabaseCount('ivr_calls', 1);
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-TWO-STAGE-1',
            'customer_number' => '+919810244068',
            'status' => 'answered',
            'duration_seconds' => 125,
            'recording_file' => 'https://ivrbox.com/multidtmf-recordings/answered/CALL-TWO-STAGE-1.mp3',
        ]);
        $this->assertDatabaseHas('leads', [
            'id' => $leadId,
            'status' => 'follow_up',
        ]);

        $lead = Lead::query()->findOrFail($leadId);
        $this->assertSame('Agent scheduled a follow-up.', $lead->last_remark);
        $this->assertSame('9876543210', data_get($lead->source_payload, 'EXENO'));
        $this->assertSame('ANSWERED', data_get($lead->source_payload, 'STAT'));
    }

    public function test_public_ivr_webhook_accepts_provider_query_parameters(): void
    {
        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'Time' => '2026-06-24 10:00:00',
            'VMN' => '01140000000',
            'END' => '2026-06-24 10:03:05',
            'DURATION' => '185',
            'EXENO' => '9810244068',
            'RFN' => 'CALL-REF-123',
            'STAT' => 'answered',
            'REC' => 'https://ivr.example.test/recordings/CALL-REF-123.mp3',
        ]))->assertOk()
            ->assertJson([
                'status' => 'received',
            ]);

        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-REF-123',
            'customer_number' => '+919810244068',
            'virtual_number' => '+911140000000',
            'executive_number' => '+919810244068',
            'status' => 'answered',
            'duration_seconds' => 185,
            'recording_file' => 'https://ivr.example.test/recordings/CALL-REF-123.mp3',
        ]);
        $this->assertDatabaseHas('leads', [
            'source' => 'ivr',
            'source_reference' => 'CALL-REF-123',
            'phone' => '+919810244068',
        ]);

        $log = WebhookLog::query()
            ->where('provider', 'ivr')
            ->where('topic', 'public-webhook')
            ->firstOrFail();

        $this->assertSame('GET', $log->request_method);
        $this->assertStringContainsString('/webhook?', (string) $log->request_url);
        $this->assertStringContainsString('RFN=CALL-REF-123', (string) $log->request_url);
        $this->assertSame('CALL-REF-123', data_get($log->payload, 'RFN'));
        $this->assertIsString($log->raw_body);
        $this->assertNotEmpty($log->headers);
    }

    public function test_public_ivr_webhook_audits_post_headers_payload_and_raw_body(): void
    {
        $body = json_encode([
            'mobileno' => '9810244068',
            'RFN' => 'CALL-REF-POST',
            'STAT' => 'answered',
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/webhook?source=ivr-provider', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_IVR_TRACE' => 'trace-123',
        ], $body)->assertOk()
            ->assertJson(['status' => 'received']);

        $log = WebhookLog::query()
            ->where('provider', 'ivr')
            ->where('topic', 'public-webhook')
            ->where('payload->RFN', 'CALL-REF-POST')
            ->firstOrFail();

        $this->assertSame('POST', $log->request_method);
        $this->assertStringContainsString('/webhook?source=ivr-provider', (string) $log->request_url);
        $this->assertSame('trace-123', data_get($log->headers, 'x-ivr-trace.0'));
        $this->assertSame('CALL-REF-POST', data_get($log->payload, 'RFN'));
        $this->assertSame($body, $log->raw_body);
    }

    public function test_public_ivr_webhook_builds_full_recording_url_from_file_name(): void
    {
        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'RFN' => 'CALL-REF-REC-NAME',
            'STAT' => 'answered',
            'REC' => '20260624100000-9810244068.mp3',
        ]))->assertOk();

        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-REF-REC-NAME',
            'recording_file' => 'https://ivrbox.com/multidtmf-recordings/answered/20260624100000-9810244068.mp3',
        ]);
    }

    public function test_public_ivr_webhook_prefers_caller_number_when_mobileno_is_did(): void
    {
        $user = User::factory()->create();
        IvrAgentProfile::create([
            'user_id' => $user->id,
            'executive_number' => '9810244068',
            'virtual_number' => '1206121321',
            'is_available' => true,
        ]);

        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '1206121321',
            'CNUM' => '7388645993',
            'VMN' => '8045678901',
            'EXENO' => '9810244068',
            'RFN' => 'CALL-DID-SWAP-1',
            'STAT' => 'answered',
        ]))->assertOk();

        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-DID-SWAP-1',
            'customer_number' => '+917388645993',
            'virtual_number' => '+918045678901',
        ]);
        $this->assertDatabaseHas('leads', [
            'source' => 'ivr',
            'source_reference' => 'CALL-DID-SWAP-1',
            'phone' => '+917388645993',
        ]);
    }

    public function test_public_ivr_webhook_does_not_use_known_did_as_customer_number(): void
    {
        $user = User::factory()->create();
        IvrAgentProfile::create([
            'user_id' => $user->id,
            'executive_number' => '9810244068',
            'virtual_number' => '1206121321',
            'is_available' => true,
        ]);

        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '1206121321',
            'VMN' => '8045678901',
            'EXENO' => '9810244068',
            'RFN' => 'CALL-DID-ONLY-1',
            'STAT' => 'answered',
        ]))->assertOk();

        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-DID-ONLY-1',
            'customer_number' => null,
            'virtual_number' => '+918045678901',
        ]);
        $this->assertDatabaseMissing('leads', [
            'source' => 'ivr',
            'source_reference' => 'CALL-DID-ONLY-1',
            'phone' => '+911206121321',
        ]);
    }

    public function test_support_ivr_call_is_assigned_to_support_staff_not_fallback_ivr_agent(): void
    {
        Notification::fake();

        $fallbackAgent = User::factory()->create(['name' => 'Sales IVR Agent']);
        IvrAgentProfile::create([
            'user_id' => $fallbackAgent->id,
            'executive_number' => '9000000001',
            'virtual_number' => '1206121321',
            'is_available' => true,
            'max_open_calls' => 5,
        ]);
        $supportUser = User::factory()->create(['name' => 'Support Executive']);
        SupportStaff::create([
            'user_id' => $supportUser->id,
            'ivr_number' => '9000000002',
            'is_available' => true,
            'max_open_tickets' => 10,
        ]);

        $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'VMN' => '01140000000',
            'EXENO' => '9000000002',
            'RFN' => 'CALL-SUPPORT-ASSIGNMENT-1',
            'STAT' => 'answered',
        ]))->assertOk()
            ->assertJson([
                'lead_id' => null,
                'assigned_to' => 'Support Executive',
            ]);

        $this->assertDatabaseHas('support_tickets', [
            'source' => 'ivr',
            'source_reference' => 'CALL-SUPPORT-ASSIGNMENT-1',
            'assigned_to' => $supportUser->id,
        ]);
        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-SUPPORT-ASSIGNMENT-1',
            'customer_number' => '+919810244068',
            'executive_number' => '+919000000002',
            'assigned_to' => $supportUser->id,
            'fallback_from' => null,
        ]);
        $this->assertDatabaseMissing('ivr_calls', [
            'call_reference' => 'CALL-SUPPORT-ASSIGNMENT-1',
            'assigned_to' => $fallbackAgent->id,
        ]);
        $this->assertDatabaseMissing('leads', [
            'source' => 'ivr',
            'source_reference' => 'CALL-SUPPORT-ASSIGNMENT-1',
        ]);
        Notification::assertSentTo($supportUser, CallAnsweredNotification::class);
        Notification::assertNotSentTo($fallbackAgent, CallAnsweredNotification::class);
    }

    public function test_support_ivr_ticket_receives_recording_from_completion_webhook(): void
    {
        $supportUser = User::factory()->create(['name' => 'Support Recording Executive']);
        SupportStaff::create([
            'user_id' => $supportUser->id,
            'ivr_number' => '9000000004',
            'is_available' => true,
            'max_open_tickets' => 10,
        ]);

        $firstResponse = $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'VMN' => '01140000000',
            'EXENO' => '9000000004',
            'RFN' => 'CALL-SUPPORT-REC-1',
        ]))->assertOk();

        $ticketId = $firstResponse->json('ticket_id');

        $this->assertNotNull($ticketId);
        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-SUPPORT-REC-1',
            'recording_file' => null,
        ]);

        $secondResponse = $this->getJson('/webhook?'.http_build_query([
            'mobileno' => '9810244068',
            'VMN' => '01140000000',
            'Time' => '2026-07-09 10:00:00',
            'END' => '2026-07-09 10:03:00',
            'DURATION' => '180',
            'EXENO' => '9000000004',
            'STAT' => 'ANSWERED',
            'REC' => 'CALL-SUPPORT-REC-1.mp3',
            'RFN' => 'CALL-SUPPORT-REC-1',
        ]))->assertOk();

        $this->assertSame($ticketId, $secondResponse->json('ticket_id'));
        $this->assertDatabaseCount('support_tickets', 1);
        $this->assertDatabaseHas('ivr_calls', [
            'call_reference' => 'CALL-SUPPORT-REC-1',
            'duration_seconds' => 180,
            'recording_file' => 'https://ivrbox.com/multidtmf-recordings/answered/CALL-SUPPORT-REC-1.mp3',
        ]);
        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticketId,
            'source' => 'ivr',
            'source_reference' => 'CALL-SUPPORT-REC-1',
        ]);
    }

    public function test_api_ivr_call_status_does_not_create_lead_for_support_call(): void
    {
        $supportUser = User::factory()->create(['name' => 'API Support Executive']);
        SupportStaff::create([
            'user_id' => $supportUser->id,
            'ivr_number' => '9000000003',
            'is_available' => true,
            'max_open_tickets' => 10,
        ]);

        $this->postJson('/api/webhooks/ivr/call-status', [
            'mobileno' => '9810244068',
            'VMN' => '01140000000',
            'EXENO' => '9000000003',
            'RFN' => 'CALL-API-SUPPORT-NO-LEAD-1',
            'STAT' => 'answered',
        ])->assertOk()
            ->assertJson([
                'lead_id' => null,
                'lead_number' => null,
                'assigned_to' => 'API Support Executive',
            ])
            ->assertJsonStructure([
                'ticket_id',
                'ticket_number',
            ]);

        $this->assertDatabaseHas('support_tickets', [
            'source' => 'ivr',
            'source_reference' => 'CALL-API-SUPPORT-NO-LEAD-1',
            'assigned_to' => $supportUser->id,
        ]);
        $this->assertDatabaseMissing('leads', [
            'source' => 'ivr',
            'source_reference' => 'CALL-API-SUPPORT-NO-LEAD-1',
        ]);
    }
}
