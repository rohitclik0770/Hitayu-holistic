<?php

namespace Tests\Feature;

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
    }
}
