<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->string('lead_number')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ivr_call_id')->nullable()->constrained('ivr_calls')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->index();
            $table->string('source_reference')->nullable()->index();
            $table->string('status')->default('new')->index();
            $table->string('payment_status')->default('pending')->index();
            $table->string('customer_name')->nullable()->index();
            $table->string('phone')->nullable()->index();
            $table->string('email')->nullable();
            $table->string('product_name')->nullable();
            $table->string('sku')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamp('assigned_at')->nullable()->index();
            $table->timestamp('followup_at')->nullable()->index();
            $table->timestamp('converted_at')->nullable()->index();
            $table->text('last_remark')->nullable();
            $table->json('source_payload')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['source', 'source_reference']);
        });

        Schema::create('lead_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignment_type')->default('round_robin')->index();
            $table->text('remarks')->nullable();
            $table->timestamp('assigned_at')->useCurrent()->index();
            $table->timestamp('unassigned_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('lead_followups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('followup_at')->index();
            $table->text('remarks');
            $table->boolean('is_completed')->default(false)->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event')->index();
            $table->text('description')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_activities');
        Schema::dropIfExists('lead_followups');
        Schema::dropIfExists('lead_assignments');
        Schema::dropIfExists('leads');
    }
};
