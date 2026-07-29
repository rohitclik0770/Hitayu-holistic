<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ivr_agent_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('executive_number')->nullable()->index();
            $table->string('virtual_number')->nullable()->index();
            $table->boolean('is_available')->default(true)->index();
            $table->unsignedSmallInteger('priority')->default(100)->index();
            $table->unsignedSmallInteger('max_open_calls')->default(1000);
            $table->timestamp('last_assigned_at')->nullable()->index();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('ivr_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('fallback_from')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider')->default('ivr')->index();
            $table->string('call_reference')->nullable()->unique();
            $table->string('direction')->default('inbound')->index();
            $table->string('customer_number')->nullable()->index();
            $table->string('virtual_number')->nullable()->index();
            $table->string('executive_number')->nullable()->index();
            $table->string('status')->nullable()->index();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('recording_file')->nullable();
            $table->timestamp('assigned_at')->nullable()->index();
            $table->timestamp('handled_at')->nullable()->index();
            $table->string('outcome')->nullable()->index();
            $table->text('remarks')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });

        Schema::create('ivr_call_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ivr_call_id')->constrained('ivr_calls')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_link_id')->nullable()->constrained('payment_links')->nullOnDelete();
            $table->string('action')->index();
            $table->string('status')->default('completed')->index();
            $table->decimal('amount', 12, 2)->nullable();
            $table->timestamp('followup_at')->nullable()->index();
            $table->text('remarks')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ivr_call_actions');
        Schema::dropIfExists('ivr_calls');
        Schema::dropIfExists('ivr_agent_profiles');
    }
};
