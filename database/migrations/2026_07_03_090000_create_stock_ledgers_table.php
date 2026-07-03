<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_ledgers')) {
            Schema::table('stock_ledgers', function (Blueprint $table): void {
                if (! Schema::hasColumn('stock_ledgers', 'product_id')) {
                    $table->foreignId('product_id')->nullable()->after('id')->constrained()->nullOnDelete();
                }

                if (! Schema::hasColumn('stock_ledgers', 'channel_id')) {
                    $table->foreignId('channel_id')->nullable()->after('product_variant_id')->constrained('ecommerce_channels')->nullOnDelete();
                }

                if (! Schema::hasColumn('stock_ledgers', 'product_name')) {
                    $table->string('product_name')->default('Product')->after('order_id');
                }

                if (! Schema::hasColumn('stock_ledgers', 'sku')) {
                    $table->string('sku')->nullable()->after('product_name')->index();
                }

                if (! Schema::hasColumn('stock_ledgers', 'previous_stock')) {
                    $table->integer('previous_stock')->default(0)->after('sku');
                }

                if (! Schema::hasColumn('stock_ledgers', 'updated_stock')) {
                    $table->integer('updated_stock')->default(0)->after('previous_stock');
                }

                if (! Schema::hasColumn('stock_ledgers', 'quantity_changed')) {
                    $table->integer('quantity_changed')->default(0)->after('updated_stock');
                }

                if (! Schema::hasColumn('stock_ledgers', 'source_channel')) {
                    $table->string('source_channel')->default('Other channels')->after('movement_type')->index();
                }

                if (! Schema::hasColumn('stock_ledgers', 'reference_id')) {
                    $table->string('reference_id')->nullable()->after('source_channel')->index();
                }

                if (! Schema::hasColumn('stock_ledgers', 'actor_type')) {
                    $table->string('actor_type')->default('system')->after('reference_id')->index();
                }

                if (! Schema::hasColumn('stock_ledgers', 'meta')) {
                    $table->json('meta')->nullable()->after('note');
                }
            });

            DB::statement('UPDATE stock_ledgers SET quantity_changed = ABS(quantity_delta) WHERE quantity_changed = 0 AND quantity_delta IS NOT NULL');
            DB::statement('UPDATE stock_ledgers SET updated_stock = balance_after WHERE updated_stock = 0 AND balance_after IS NOT NULL');
            DB::statement('UPDATE stock_ledgers SET previous_stock = balance_after - quantity_delta WHERE previous_stock = 0 AND balance_after IS NOT NULL AND quantity_delta IS NOT NULL');

            return;
        }

        Schema::create('stock_ledgers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('channel_id')->nullable()->constrained('ecommerce_channels')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('sku')->nullable()->index();
            $table->integer('previous_stock');
            $table->integer('updated_stock');
            $table->integer('quantity_changed');
            $table->string('movement_type')->index();
            $table->string('source_channel')->index();
            $table->string('reference_id')->nullable()->index();
            $table->string('actor_type')->default('system')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['product_variant_id', 'created_at']);
            $table->index(['source_channel', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_ledgers');
    }
};
