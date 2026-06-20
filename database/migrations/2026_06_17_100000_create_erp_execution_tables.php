<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_partners', function (Blueprint $table): void {
            $table->id();
            $table->string('provider')->default('shiprocket')->index();
            $table->string('provider_courier_id')->nullable()->index();
            $table->string('name');
            $table->string('service_type')->nullable()->index();
            $table->decimal('rating', 4, 2)->nullable();
            $table->boolean('cod_supported')->default(false);
            $table->boolean('prepaid_supported')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('packing_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('packed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sku')->nullable()->index();
            $table->string('item_name');
            $table->unsignedInteger('quantity_expected')->default(1);
            $table->unsignedInteger('quantity_packed')->default(0);
            $table->boolean('is_packed')->default(false)->index();
            $table->text('remarks')->nullable();
            $table->timestamp('packed_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('shipment_tracking_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('awb_code')->nullable()->index();
            $table->string('status')->index();
            $table->string('location')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('tracked_at')->nullable()->index();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });

        Schema::table('shipments', function (Blueprint $table): void {
            if (! Schema::hasColumn('shipments', 'pickup_token')) {
                $table->string('pickup_token')->nullable()->after('pickup_scheduled_at');
            }

            if (! Schema::hasColumn('shipments', 'current_shipping_status')) {
                $table->string('current_shipping_status')->nullable()->index()->after('current_status');
            }

            if (! Schema::hasColumn('shipments', 'expected_delivery_date')) {
                $table->date('expected_delivery_date')->nullable()->index()->after('current_status_at');
            }

            if (! Schema::hasColumn('shipments', 'delivered_date')) {
                $table->date('delivered_date')->nullable()->index()->after('expected_delivery_date');
            }

            if (! Schema::hasColumn('shipments', 'rto_date')) {
                $table->date('rto_date')->nullable()->index()->after('delivered_date');
            }

            if (! Schema::hasColumn('shipments', 'raw_response')) {
                $table->json('raw_response')->nullable()->after('invoice_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            foreach (['pickup_token', 'current_shipping_status', 'expected_delivery_date', 'delivered_date', 'rto_date', 'raw_response'] as $column) {
                if (Schema::hasColumn('shipments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('shipment_tracking_histories');
        Schema::dropIfExists('packing_items');
        Schema::dropIfExists('courier_partners');
    }
};
