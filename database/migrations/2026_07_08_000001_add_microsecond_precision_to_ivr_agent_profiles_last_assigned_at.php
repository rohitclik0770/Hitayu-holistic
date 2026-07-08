<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Round-robin fallback assignment orders agents by last_assigned_at to pick
    // whoever waited longest. A whole-second column makes every agent assigned
    // within the same second tie, and ties then resolve by an arbitrary DB order
    // instead of rotating — microsecond precision is needed for fair rotation
    // under bursty call volume. SQLite has no fixed column precision so it
    // already stores whatever the app writes; only MySQL needs the ALTER.
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE ivr_agent_profiles MODIFY last_assigned_at TIMESTAMP(6) NULL');
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE ivr_agent_profiles MODIFY last_assigned_at TIMESTAMP NULL');
        }
    }
};
