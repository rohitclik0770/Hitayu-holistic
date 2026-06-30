<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_links', function (Blueprint $table): void {
            if (! Schema::hasColumn('payment_links', 'due_at')) {
                $table->timestamp('due_at')->nullable()->after('expires_at')->index();
            }

            if (! Schema::hasColumn('payment_links', 'reminder_stage')) {
                $table->string('reminder_stage')->nullable()->after('status')->index();
            }

            if (! Schema::hasColumn('payment_links', 'reminder_count')) {
                $table->unsignedSmallInteger('reminder_count')->default(0)->after('reminder_stage');
            }

            if (! Schema::hasColumn('payment_links', 'last_reminder_sent_at')) {
                $table->timestamp('last_reminder_sent_at')->nullable()->after('reminder_count')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payment_links', function (Blueprint $table): void {
            foreach (['last_reminder_sent_at', 'reminder_count', 'reminder_stage', 'due_at'] as $column) {
                if (Schema::hasColumn('payment_links', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
