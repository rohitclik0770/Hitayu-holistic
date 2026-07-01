<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_channels', function (Blueprint $table): void {
            if (! Schema::hasColumn('ecommerce_channels', 'domain_aliases')) {
                $table->json('domain_aliases')->nullable()->after('store_domain');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_channels', function (Blueprint $table): void {
            if (Schema::hasColumn('ecommerce_channels', 'domain_aliases')) {
                $table->dropColumn('domain_aliases');
            }
        });
    }
};
