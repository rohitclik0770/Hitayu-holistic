<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_context_assigns_tenant_id_to_new_records(): void
    {
        $tenant = Tenant::create([
            'name' => 'Hitayu Holistic',
            'slug' => 'hitayu-holistic',
        ]);

        app(TenantContext::class)->set($tenant);

        $order = Order::factory()->create(['order_number' => '#TENANT-1001']);

        $this->assertSame($tenant->id, $order->tenant_id);
        $this->assertDatabaseHas('orders', [
            'order_number' => '#TENANT-1001',
            'tenant_id' => $tenant->id,
        ]);
    }

    public function test_tenant_scoped_queries_do_not_leak_other_tenant_orders(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A', 'slug' => 'tenant-a']);
        $tenantB = Tenant::create(['name' => 'Tenant B', 'slug' => 'tenant-b']);

        app(TenantContext::class)->set($tenantA);
        Order::factory()->create(['order_number' => '#TENANT-A']);

        app(TenantContext::class)->set($tenantB);
        Order::factory()->create(['order_number' => '#TENANT-B']);

        $this->assertSame(['#TENANT-B'], Order::query()->pluck('order_number')->all());

        app(TenantContext::class)->set($tenantA);
        $this->assertSame(['#TENANT-A'], Order::query()->pluck('order_number')->all());

        app(TenantContext::class)->clear();
        $this->assertCount(2, Order::query()->whereIn('order_number', ['#TENANT-A', '#TENANT-B'])->get());
    }
}
