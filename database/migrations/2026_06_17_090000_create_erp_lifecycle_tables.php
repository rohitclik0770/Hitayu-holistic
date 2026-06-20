<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'source')) {
                $table->string('source')->default('shopify')->index()->after('order_number');
            }

            if (! Schema::hasColumn('orders', 'source_reference')) {
                $table->string('source_reference')->nullable()->index()->after('source');
            }

            if (! Schema::hasColumn('orders', 'assigned_to')) {
                $table->foreignId('assigned_to')->nullable()->after('shipping_address_id')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('orders', 'assigned_at')) {
                $table->timestamp('assigned_at')->nullable()->after('assigned_to');
            }

            if (! Schema::hasColumn('orders', 'deleted_by')) {
                $table->foreignId('deleted_by')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('shipments', function (Blueprint $table): void {
            if (! Schema::hasColumn('shipments', 'label_url')) {
                $table->string('label_url')->nullable()->after('tracking_url');
            }

            if (! Schema::hasColumn('shipments', 'manifest_url')) {
                $table->string('manifest_url')->nullable()->after('label_url');
            }

            if (! Schema::hasColumn('shipments', 'invoice_url')) {
                $table->string('invoice_url')->nullable()->after('manifest_url');
            }

            if (! Schema::hasColumn('shipments', 'deleted_by')) {
                $table->foreignId('deleted_by')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            }
        });

        Schema::create('status_master', function (Blueprint $table): void {
            $table->id();
            $table->string('module')->index();
            $table->string('code')->index();
            $table->string('label');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('color')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['module', 'code']);
        });

        Schema::create('order_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignment_type')->default('round_robin')->index();
            $table->text('remarks')->nullable();
            $table->timestamp('assigned_at')->useCurrent()->index();
            $table->timestamp('unassigned_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('order_followups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome')->index();
            $table->timestamp('followup_at')->nullable()->index();
            $table->text('remarks');
            $table->boolean('is_completed')->default(false)->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider')->index();
            $table->string('transaction_id')->nullable()->unique();
            $table->string('payment_mode')->nullable()->index();
            $table->string('status')->index();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('currency', 10)->default('INR');
            $table->json('gateway_response')->nullable();
            $table->timestamp('transaction_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('payment_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider')->default('payu')->index();
            $table->string('link_id')->nullable()->unique();
            $table->string('url');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status')->default('created')->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();
        });

        Schema::create('call_recordings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('call_log_id')->nullable()->constrained('call_logs')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recording_url');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('status')->default('available')->index();
            $table->timestamp('recorded_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('sms_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider')->nullable()->index();
            $table->string('recipient')->index();
            $table->string('template_code')->nullable()->index();
            $table->text('message');
            $table->string('status')->default('queued')->index();
            $table->json('provider_response')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('whatsapp_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider')->nullable()->index();
            $table->string('recipient')->index();
            $table->string('message_type')->default('template')->index();
            $table->string('template_code')->nullable()->index();
            $table->text('message')->nullable();
            $table->string('media_url')->nullable();
            $table->string('status')->default('queued')->index();
            $table->json('provider_response')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('communication_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('channel')->index();
            $table->string('event')->index();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('provider_template_id')->nullable();
            $table->text('body');
            $table->json('variables')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('auditable_type')->nullable()->index();
            $table->unsignedBigInteger('auditable_id')->nullable()->index();
            $table->string('event')->index();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('trigger_event')->index();
            $table->json('conditions')->nullable();
            $table->json('actions');
            $table->unsignedInteger('delay_minutes')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('group')->index();
            $table->string('key')->index();
            $table->json('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['group', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('automation_rules');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('communication_templates');
        Schema::dropIfExists('whatsapp_logs');
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('call_recordings');
        Schema::dropIfExists('payment_links');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('order_followups');
        Schema::dropIfExists('order_assignments');
        Schema::dropIfExists('status_master');

        Schema::table('shipments', function (Blueprint $table): void {
            foreach (['invoice_url', 'manifest_url', 'label_url', 'deleted_by'] as $column) {
                if (Schema::hasColumn('shipments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            foreach (['source', 'source_reference', 'assigned_to', 'assigned_at', 'deleted_by'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
