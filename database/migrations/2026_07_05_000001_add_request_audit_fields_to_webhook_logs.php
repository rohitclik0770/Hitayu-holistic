<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_logs', function (Blueprint $table): void {
            $table->string('request_method', 10)->nullable()->after('event_id');
            $table->text('request_url')->nullable()->after('request_method');
            $table->longText('raw_body')->nullable()->after('payload');
        });
    }

    public function down(): void
    {
        Schema::table('webhook_logs', function (Blueprint $table): void {
            $table->dropColumn(['request_method', 'request_url', 'raw_body']);
        });
    }
};
