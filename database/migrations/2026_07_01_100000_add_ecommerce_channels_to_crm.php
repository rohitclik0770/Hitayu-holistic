<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('provider')->default('shopify')->index();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('store_domain')->nullable()->index();
            $table->json('domain_aliases')->nullable();

            $table->string('external_channel_id')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        foreach (['customers', 'products', 'product_variants', 'orders', 'shipments', 'webhook_logs'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'channel_id')) {
                    $table->foreignId('channel_id')->nullable()->after('id')->constrained('ecommerce_channels')->nullOnDelete();
                }
            });
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['shopify_order_id']);
            $table->dropUnique(['order_number']);
            $table->index('shopify_order_id');
            $table->index('order_number');
            $table->unique(['channel_id', 'shopify_order_id']);
            $table->unique(['channel_id', 'order_number']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['channel_id', 'shopify_order_id']);
            $table->dropUnique(['channel_id', 'order_number']);
            $table->dropIndex(['shopify_order_id']);
            $table->dropIndex(['order_number']);
            $table->unique('shopify_order_id');
            $table->unique('order_number');
        });

        foreach (['webhook_logs', 'shipments', 'orders', 'product_variants', 'products', 'customers'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (Schema::hasColumn($tableName, 'channel_id')) {
                    $table->dropConstrainedForeignId('channel_id');
                }
            });
        }

        Schema::dropIfExists('ecommerce_channels');
    }
};
