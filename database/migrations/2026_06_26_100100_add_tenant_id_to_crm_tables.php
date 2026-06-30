<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = [
        'users',
        'login_histories',
        'customers',
        'customer_addresses',
        'products',
        'product_variants',
        'orders',
        'order_assignments',
        'order_followups',
        'order_items',
        'order_status_histories',
        'warehouses',
        'warehouse_bins',
        'stock_ledgers',
        'stock_reservations',
        'shipments',
        'shipment_tracking_events',
        'shipment_tracking_histories',
        'shipment_exceptions',
        'payments',
        'payment_links',
        'payment_transactions',
        'payment_webhook_events',
        'notification_templates',
        'notification_logs',
        'webhook_logs',
        'integration_logs',
        'call_logs',
        'activity_logs',
        'integration_settings',
        'ivr_agent_profiles',
        'ivr_calls',
        'ivr_call_actions',
        'leads',
        'lead_assignments',
        'lead_followups',
        'lead_activities',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'tenant_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('tenant_id')->nullable()->after('id')->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables) as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'tenant_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('tenant_id');
            });
        }
    }
};
