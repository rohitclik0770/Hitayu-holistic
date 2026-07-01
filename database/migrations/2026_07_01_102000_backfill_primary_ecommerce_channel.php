<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_channels')) {
            return;
        }

        $channelId = DB::table('ecommerce_channels')
            ->where('code', 'hitayu-shopify')
            ->orWhere('store_domain', '4a127f-2.myshopify.com')
            ->value('id');

        if (! $channelId) {
            $channelId = DB::table('ecommerce_channels')->insertGetId([
                'provider' => 'shopify',
                'code' => 'hitayu-shopify',
                'name' => 'Hitayu (Shopify)',
                'store_domain' => '4a127f-2.myshopify.com',
                'domain_aliases' => json_encode(['hitayuholistic.com', 'www.hitayuholistic.com'], JSON_THROW_ON_ERROR),
                'external_channel_id' => '5368',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['customers', 'products', 'product_variants', 'orders', 'shipments', 'webhook_logs'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'channel_id')) {
                DB::table($tableName)
                    ->whereNull('channel_id')
                    ->update(['channel_id' => $channelId]);
            }
        }
    }

    public function down(): void
    {
        // Do not unset channel ownership on rollback; later records may depend on it.
    }
};
