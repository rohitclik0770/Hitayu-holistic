<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'active_section')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('active_section', 50)->default('all')->after('last_login_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'active_section')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('active_section');
            });
        }
    }
};
