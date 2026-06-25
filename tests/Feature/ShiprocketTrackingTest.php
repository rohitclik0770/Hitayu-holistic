<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Jobs\ProcessShiprocketTrackingJob;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ShiprocketTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ShiprocketTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_awb_response_is_idempotent_and_updates_delivery_status(): void
    {
        $order = Order::factory()->create(['status' => 'IN_TRANSIT']);
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'awb_code' => '141123221084922',
            'current_status' => ShipmentStatus::InTransit,
        ]);
        $response = [
            'tracking_data' => [
                'shipment_status' => 7,
                'track_url' => 'https://shiprocket.co/tracking/141123221084922',
                'shipment_track' => [[
                    'shipment_id' => 236612717,
                    'order_id' => 237157589,
                    'awb_code' => '141123221084922',
                    'courier_company_id' => 51,
                    'courier_name' => 'Xpressbees Surface',
                    'current_status' => 'Delivered',
                    'delivered_date' => '2022-07-19 11:37:00',
                ]],
                'shipment_track_activities' => [
                    [
                        'date' => '2022-07-19 11:37:00',
                        'status' => 'DLVD',
                        'activity' => 'Delivered',
                        'location' => 'Madanapalli',
                        'sr-status' => '7',
                        'sr-status-label' => 'DELIVERED',
                    ],
                    [
                        'date' => '2022-07-19 08:57:00',
                        'status' => 'OFD',
                        'activity' => 'Out for delivery',
                        'location' => 'Madanapalli',
                        'sr-status' => '17',
                        'sr-status-label' => 'OUT FOR DELIVERY',
                    ],
                ],
            ],
        ];

        $service = app(ShiprocketTrackingService::class);
        $service->recordTrackingResponse($shipment, $response);
        $service->recordTrackingResponse($shipment->refresh(), $response);

        $this->assertDatabaseCount('shipment_tracking_events', 2);
        $this->assertSame(ShipmentStatus::Delivered, $shipment->refresh()->current_status);
        $this->assertSame('DELIVERED', $order->refresh()->status->value);
        $this->assertSame(7, $shipment->shiprocket_status_id);
    }

    public function test_neutral_tracking_webhook_validates_shiprocket_api_key(): void
    {
        Queue::fake();
        config()->set('services.shiprocket.webhook_token', 'tracking-secret');

        $this->postJson(route('api.webhooks.carrier.tracking'), ['awb' => 'AWB123'])
            ->assertUnauthorized();

        $this->postJson(route('api.webhooks.carrier.tracking'), ['awb' => 'AWB123'], [
            'x-api-key' => 'tracking-secret',
        ])->assertOk()->assertJson(['status' => 'ok']);

        Queue::assertPushed(ProcessShiprocketTrackingJob::class, 1);
    }

    public function test_shiprocket_stage_dashboard_renders_tracking_orders(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create(['order_number' => '#SR1001']);
        Shipment::create([
            'order_id' => $order->id,
            'awb_code' => 'AWB1001',
            'courier_name' => 'Delhivery Surface',
            'current_status' => ShipmentStatus::InTransit,
            'current_status_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('erp.shiprocket.segment', ['segment' => 'orders', 'stage' => 'in-transit']))
            ->assertOk()
            ->assertSee('Shiprocket')
            ->assertSee('#SR1001')
            ->assertSee('AWB1001')
            ->assertSee('Delhivery Surface');
    }

    public function test_shiprocket_overview_dashboard_renders_metrics(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('erp.shiprocket.segment', 'overview'))
            ->assertOk()
            ->assertSee('Today')
            ->assertSee('Shipment Details')
            ->assertSee('NDR Details')
            ->assertSee('COD Status');
    }

    public function test_dispatch_placeholder_flow_is_replaced_by_shiprocket_navigation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('erp.shiprocket.segment', 'overview'))
            ->assertOk()
            ->assertSee('Shiprocket')
            ->assertSee('Orders')
            ->assertDontSee('>Overview<', false)
            ->assertDontSee('Dispatch Flow')
            ->assertDontSee('Ready To Dispatch');

        $this->assertFalse(Route::has('dispatch-dashboard'));
        $this->assertFalse(Route::has('dispatch.ready-to-dispatch'));
    }
}
