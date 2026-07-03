<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Jobs\ProcessShiprocketTrackingJob;
use App\Jobs\SyncShiprocketOrdersJob;
use App\Jobs\SyncShiprocketShipmentJob;
use App\Models\IntegrationSetting;
use App\Models\Order;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ShiprocketTrackingService;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ShiprocketTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_awb_response_is_idempotent_and_updates_delivery_status(): void
    {
        $order = Order::factory()->create(['source' => 'ivr', 'status' => 'IN_TRANSIT']);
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
        config()->set('services.shiprocket.webhook_queue_enabled', true);
        config()->set('services.shiprocket.queue', 'shiprocket');
        $this->enableIntegrationToggle('shiprocket', 'tracking_webhooks_enabled');

        $this->postJson(route('api.webhooks.carrier.tracking'), ['awb' => 'AWB123'])
            ->assertUnauthorized();

        $this->postJson(route('api.webhooks.carrier.tracking'), ['awb' => 'AWB123'], [
            'x-api-key' => 'tracking-secret',
        ])->assertOk()->assertJson(['status' => 'queued']);

        Queue::assertPushedOn('shiprocket', ProcessShiprocketTrackingJob::class);
    }

    public function test_tracking_webhook_can_process_without_queue(): void
    {
        Queue::fake();
        config()->set('services.shiprocket.webhook_token', '');
        config()->set('services.shiprocket.webhook_queue_enabled', false);
        $this->enableIntegrationToggle('shiprocket', 'tracking_webhooks_enabled');

        $order = Order::factory()->create(['source' => 'ivr', 'status' => 'IN_TRANSIT']);
        Shipment::create([
            'order_id' => $order->id,
            'awb_code' => 'DIRECT-AWB',
            'current_status' => ShipmentStatus::InTransit,
            'current_status_at' => now()->subHour(),
        ]);

        $this->postJson(route('api.webhooks.shiprocket.tracking'), [
            'awb' => 'DIRECT-AWB',
            'current_status' => 'Delivered',
            'current_status_id' => 7,
            'current_timestamp' => now()->toISOString(),
        ])->assertOk()->assertJson(['status' => 'processed']);

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('shipments', [
            'awb_code' => 'DIRECT-AWB',
            'current_status' => ShipmentStatus::Delivered->value,
        ]);
    }

    public function test_tracking_webhook_can_update_ivr_orders_without_updating_shopify_orders(): void
    {
        config()->set('services.shiprocket.webhook_token', '');
        config()->set('services.shiprocket.webhook_queue_enabled', false);
        $this->enableIntegrationToggle('shiprocket', 'tracking_webhooks_enabled');
        $this->enableIntegrationToggle('shiprocket', 'tracking_webhooks_ivr_orders_enabled');

        $ivrOrder = Order::factory()->create(['source' => 'ivr', 'status' => 'IN_TRANSIT']);
        $shopifyOrder = Order::factory()->create(['source' => 'shopify', 'status' => 'IN_TRANSIT']);
        $oldStatusAt = now()->subHour();
        $ivrShipment = Shipment::create([
            'order_id' => $ivrOrder->id,
            'awb_code' => 'IVR-SOURCE-AWB',
            'current_status' => ShipmentStatus::InTransit,
            'current_status_at' => $oldStatusAt,
        ]);
        $shopifyShipment = Shipment::create([
            'order_id' => $shopifyOrder->id,
            'awb_code' => 'SHOPIFY-SOURCE-AWB',
            'current_status' => ShipmentStatus::InTransit,
            'current_status_at' => $oldStatusAt,
        ]);

        $this->postJson(route('api.webhooks.shiprocket.tracking'), [
            'awb' => 'IVR-SOURCE-AWB',
            'current_status' => 'Delivered',
            'current_status_id' => 7,
            'current_timestamp' => now()->toISOString(),
        ])->assertOk()->assertJson(['status' => 'processed']);

        $this->postJson(route('api.webhooks.shiprocket.tracking'), [
            'awb' => 'SHOPIFY-SOURCE-AWB',
            'current_status' => 'Delivered',
            'current_status_id' => 7,
            'current_timestamp' => now()->toISOString(),
        ])->assertOk()->assertJson(['status' => 'processed']);

        $this->assertSame(ShipmentStatus::Delivered, $ivrShipment->refresh()->current_status);
        $this->assertSame('DELIVERED', $ivrOrder->refresh()->status->value);
        $this->assertSame(ShipmentStatus::InTransit, $shopifyShipment->refresh()->current_status);
        $this->assertSame('IN_TRANSIT', $shopifyOrder->refresh()->status->value);

        $this->enableIntegrationToggle('shiprocket', 'tracking_webhooks_shopify_orders_enabled');

        $this->postJson(route('api.webhooks.shiprocket.tracking'), [
            'awb' => 'SHOPIFY-SOURCE-AWB',
            'current_status' => 'Delivered',
            'current_status_id' => 7,
            'current_timestamp' => now()->addMinute()->toISOString(),
        ])->assertOk()->assertJson(['status' => 'processed']);

        $this->assertSame(ShipmentStatus::Delivered, $shopifyShipment->refresh()->current_status);
        $this->assertSame('DELIVERED', $shopifyOrder->refresh()->status->value);
    }

    public function test_manual_shiprocket_sync_actions_can_be_queued(): void
    {
        Queue::fake();
        config()->set('services.shiprocket.queue', 'shiprocket');
        $this->enableIntegrationToggle('shiprocket', 'sync_enabled');

        $user = $this->crmAdminUser();
        $order = Order::factory()->create();
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'awb_code' => 'QUEUE-AWB',
            'current_status' => ShipmentStatus::InTransit,
        ]);

        $this->actingAs($user)
            ->post(route('erp.shiprocket.sync-all'), ['mode' => 'queue', 'limit' => 25])
            ->assertRedirect();

        Queue::assertPushedOn('shiprocket', SyncShiprocketOrdersJob::class);

        $this->actingAs($user)
            ->post(route('erp.shiprocket.sync-shipment', $shipment), ['mode' => 'queue'])
            ->assertRedirect();

        Queue::assertPushedOn('shiprocket', SyncShiprocketShipmentJob::class);
    }

    public function test_manual_tracking_sync_can_run_directly(): void
    {
        Cache::flush();
        config()->set('services.shiprocket.base_url', 'https://shiprocket.test/v1/external');
        config()->set('services.shiprocket.email', 'api@example.com');
        config()->set('services.shiprocket.password', 'secret');
        $this->enableIntegrationToggle('shiprocket', 'sync_enabled');

        Http::fake([
            'https://shiprocket.test/v1/external/auth/login' => Http::response(['token' => 'test-token']),
            'https://shiprocket.test/v1/external/courier/track/awb/DIRECT-SYNC-AWB' => Http::response([
                'tracking_data' => [
                    'shipment_status' => 7,
                    'shipment_track' => [[
                        'shipment_id' => 991,
                        'order_id' => 881,
                        'awb_code' => 'DIRECT-SYNC-AWB',
                        'courier_name' => 'Delhivery Surface',
                        'current_status' => 'Delivered',
                        'delivered_date' => now()->toDateTimeString(),
                    ]],
                    'shipment_track_activities' => [],
                ],
            ]),
        ]);

        $user = $this->crmAdminUser();
        $order = Order::factory()->create(['status' => 'IN_TRANSIT']);
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'awb_code' => 'DIRECT-SYNC-AWB',
            'current_status' => ShipmentStatus::InTransit,
        ]);

        $this->actingAs($user)
            ->post(route('erp.shiprocket.sync-shipment', $shipment), ['mode' => 'direct'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(ShipmentStatus::Delivered, $shipment->refresh()->current_status);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'courier/track/awb/DIRECT-SYNC-AWB'));
    }

    public function test_shiprocket_stage_dashboard_renders_tracking_orders(): void
    {
        $user = $this->crmAdminUser();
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
            ->assertSee('data-yajra-url', false);

        $this->actingAs($user)
            ->getJson(route('erp.shiprocket.segment', [
                'segment' => 'orders',
                'stage' => 'in-transit',
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'search' => ['value' => '', 'regex' => false],
                'columns' => [
                    ['data' => 'DT_RowIndex', 'name' => 'DT_RowIndex', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
                    ['data' => 'order_summary', 'name' => 'order_id', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                    ['data' => 'package_summary', 'name' => 'awb_code', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                    ['data' => 'status_summary', 'name' => 'current_status', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                    ['data' => 'actions', 'name' => 'actions', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
                ],
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('#SR1001')
            ->assertSee('AWB1001')
            ->assertSee('Delhivery Surface');
    }

    public function test_shiprocket_stage_buckets_match_shiprocket_order_tabs(): void
    {
        $user = $this->crmAdminUser();
        $readyOrder = Order::factory()->create(['order_number' => '#READY']);
        $transitOrder = Order::factory()->create(['order_number' => '#TRANSIT']);
        $pickupExceptionOrder = Order::factory()->create(['order_number' => '#PICKUP-EXCEPTION']);
        $rtoOrder = Order::factory()->create(['order_number' => '#RTO']);

        Shipment::create([
            'order_id' => $readyOrder->id,
            'awb_code' => 'READY-AWB',
            'current_status' => ShipmentStatus::AwbAssigned,
            'current_status_at' => now(),
        ]);
        Shipment::create([
            'order_id' => $transitOrder->id,
            'awb_code' => 'TRANSIT-AWB',
            'current_status' => ShipmentStatus::InTransit,
            'current_status_at' => now(),
        ]);
        Shipment::create([
            'order_id' => $pickupExceptionOrder->id,
            'awb_code' => 'PICKUP-EXCEPTION-AWB',
            'current_status' => ShipmentStatus::PickupException,
            'current_shipping_status' => 'PICKUP EXCEPTION',
            'current_status_at' => now(),
        ]);
        Shipment::create([
            'order_id' => $rtoOrder->id,
            'awb_code' => 'RTO-AWB',
            'current_status' => ShipmentStatus::RtoInTransit,
            'current_shipping_status' => 'RTO IN TRANSIT',
            'current_status_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson($this->shiprocketStageJsonUrl('ready-to-ship'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('#READY')
            ->assertDontSee('#TRANSIT');

        $this->actingAs($user)
            ->getJson($this->shiprocketStageJsonUrl('pickups-manifests'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('#PICKUP-EXCEPTION')
            ->assertSee('PICKUP EXCEPTION');

        $this->actingAs($user)
            ->getJson($this->shiprocketStageJsonUrl('rto'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('#RTO')
            ->assertSee('RTO IN TRANSIT');
    }

    public function test_shiprocket_api_labels_are_normalized_to_shiprocket_tabs(): void
    {
        $service = app(ShiprocketTrackingService::class);

        $this->assertSame(ShipmentStatus::PickupException, $service->normalizeStatusLabel('PICKUP EXCEPTION'));
        $this->assertSame(ShipmentStatus::ManifestGenerated, $service->normalizeStatusLabel('MANIFEST GENERATED'));
        $this->assertSame(ShipmentStatus::LabelGenerated, $service->normalizeStatusLabel('LABEL GENERATED'));
        $this->assertSame(ShipmentStatus::RtoInTransit, $service->normalizeStatusLabel('RTO IN TRANSIT'));
        $this->assertSame(ShipmentStatus::ReachedDestinationHub, $service->normalizeStatusLabel('REACHED DESTINATION HUB'));
    }

    public function test_shiprocket_overview_dashboard_renders_metrics(): void
    {
        $user = $this->crmAdminUser();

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
        $user = $this->crmAdminUser();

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

    private function shiprocketStageJsonUrl(string $stage): string
    {
        return route('erp.shiprocket.segment', [
            'segment' => 'orders',
            'stage' => $stage,
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => '', 'regex' => false],
            'columns' => [
                ['data' => 'DT_RowIndex', 'name' => 'DT_RowIndex', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'order_summary', 'name' => 'order_id', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'customer_summary', 'name' => 'customer_summary', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'product_summary', 'name' => 'product_summary', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'package_summary', 'name' => 'awb_code', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'payment_summary', 'name' => 'payment_summary', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'status_summary', 'name' => 'current_status', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'sync_summary', 'name' => 'last_synced_at', 'searchable' => true, 'orderable' => true, 'search' => ['value' => '', 'regex' => false]],
                ['data' => 'actions', 'name' => 'actions', 'searchable' => false, 'orderable' => false, 'search' => ['value' => '', 'regex' => false]],
            ],
        ]);
    }

    private function crmAdminUser(): User
    {
        $this->seed(CrmPermissionSeeder::class);

        $user = User::factory()->create();
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $user->roles()->syncWithoutDetaching([$adminRole->id]);

        return $user;
    }

    private function enableIntegrationToggle(string $providerKey, string $settingKey): void
    {
        IntegrationSetting::updateOrCreate(
            ['provider_key' => $providerKey, 'setting_key' => $settingKey],
            [
                'provider_name' => str($providerKey)->headline()->toString(),
                'provider_icon' => 'ti ti-plug-connected',
                'label' => str($settingKey)->headline()->toString(),
                'value' => '1',
                'is_required' => false,
                'is_secret' => false,
                'is_active' => true,
            ],
        );
    }
}
