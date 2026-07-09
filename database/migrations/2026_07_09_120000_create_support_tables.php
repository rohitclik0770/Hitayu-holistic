<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_staff', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('ivr_number')->nullable()->index();
            $table->string('department')->nullable();
            $table->boolean('is_available')->default(true)->index();
            $table->unsignedSmallInteger('priority')->default(100)->index();
            $table->unsignedSmallInteger('max_open_tickets')->default(10);
            $table->timestamp('last_assigned_at')->nullable()->index();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('ticket_number')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ivr_call_id')->nullable()->constrained('ivr_calls')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->index();
            $table->string('source_reference')->nullable()->index();
            $table->string('category')->default('general')->index();
            $table->string('priority')->default('medium')->index();
            $table->string('status')->default('open')->index();
            $table->string('customer_name')->nullable()->index();
            $table->string('phone')->nullable()->index();
            $table->string('email')->nullable();
            $table->string('subject')->nullable();
            $table->text('description')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamp('assigned_at')->nullable()->index();
            $table->timestamp('followup_at')->nullable()->index();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamp('closed_at')->nullable()->index();
            $table->text('last_remark')->nullable();
            $table->json('source_payload')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['source', 'source_reference']);
        });

        Schema::create('support_ticket_followups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('followup_at')->index();
            $table->text('remarks');
            $table->boolean('is_completed')->default(false)->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('support_ticket_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event')->index();
            $table->text('description')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_activities');
        Schema::dropIfExists('support_ticket_followups');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_staff');
    }
};
