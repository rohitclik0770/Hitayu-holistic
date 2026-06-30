<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(
            ['slug' => 'hitayu-holistic'],
            [
                'name' => 'Hitayu Holistic',
                'legal_name' => 'Hitayu Holistic',
                'billing_email' => config('admin_users.admin.email'),
                'is_active' => true,
                'settings' => [
                    'timezone' => 'Asia/Kolkata',
                    'currency' => 'INR',
                ],
            ],
        );

        $tenant->domains()->firstOrCreate(
            ['domain' => parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost'],
            ['is_primary' => true, 'verified_at' => now()],
        );

        $plan = Plan::query()->firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'currency' => 'INR',
                'is_active' => true,
            ],
        );

        foreach ([
            'shopify_multi_store' => 'Shopify multi-store',
            'shiprocket_sync' => 'Shiprocket sync',
            'ivr_call_center' => 'IVR call center',
            'whatsapp_automation' => 'WhatsApp automation',
            'payment_links' => 'Payment links',
            'reports' => 'Reports',
            'ai_insights' => 'AI insights',
        ] as $key => $name) {
            $plan->features()->firstOrCreate(
                ['feature_key' => $key],
                ['name' => $name, 'is_enabled' => true],
            );
        }

        $tenant->subscriptions()->firstOrCreate(
            ['plan_id' => $plan->id, 'status' => 'active'],
            ['starts_at' => now()],
        );
    }
}
