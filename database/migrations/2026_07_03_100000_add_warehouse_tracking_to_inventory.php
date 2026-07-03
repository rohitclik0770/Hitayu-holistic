<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table): void {
            if (! Schema::hasColumn('warehouses', 'channel_id')) {
                $table->foreignId('channel_id')->nullable()->after('id')->constrained('ecommerce_channels')->nullOnDelete();
            }

            if (! Schema::hasColumn('warehouses', 'shopify_location_id')) {
                $table->string('shopify_location_id')->nullable()->after('channel_id')->index();
            }

            if (! Schema::hasColumn('warehouses', 'source')) {
                $table->string('source')->default('crm')->after('pincode')->index();
            }

            if (! Schema::hasColumn('warehouses', 'raw_payload')) {
                $table->json('raw_payload')->nullable()->after('is_active');
            }
        });

        if (! Schema::hasTable('warehouse_stocks')) {
            Schema::create('warehouse_stocks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
                $table->integer('quantity')->default(0);
                $table->timestamp('synced_at')->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamps();

                $table->unique(['warehouse_id', 'product_variant_id']);
                $table->index(['product_variant_id', 'quantity']);
            });
        }

        Schema::table('stock_ledgers', function (Blueprint $table): void {
            if (! Schema::hasColumn('stock_ledgers', 'warehouse_id')) {
                $table->foreignId('warehouse_id')->nullable()->after('channel_id')->constrained()->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_ledgers', function (Blueprint $table): void {
            if (Schema::hasColumn('stock_ledgers', 'warehouse_id')) {
                $table->dropConstrainedForeignId('warehouse_id');
            }
        });

        Schema::dropIfExists('warehouse_stocks');
    }
};
