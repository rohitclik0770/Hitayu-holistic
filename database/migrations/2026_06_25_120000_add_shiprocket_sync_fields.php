<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->unsignedInteger('shiprocket_status_id')->nullable()->index()->after('current_shipping_status');
            $table->timestamp('last_synced_at')->nullable()->index()->after('current_status_at');
            $table->text('sync_error')->nullable()->after('last_synced_at');
        });

        Schema::table('shipment_tracking_events', function (Blueprint $table): void {
            $table->string('external_event_key', 64)->nullable()->unique()->after('event_code');
            $table->unsignedInteger('shiprocket_status_id')->nullable()->index()->after('external_event_key');
        });
    }

    public function down(): void
    {
        Schema::table('shipment_tracking_events', function (Blueprint $table): void {
            $table->dropUnique(['external_event_key']);
            $table->dropColumn(['external_event_key', 'shiprocket_status_id']);
        });

        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropColumn(['shiprocket_status_id', 'last_synced_at', 'sync_error']);
        });
    }
};
