<?php

namespace Tests\Feature;

use App\Models\WebhookLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IvrWebhookTest extends TestCase
{
    use RefreshDatabase;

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
}
