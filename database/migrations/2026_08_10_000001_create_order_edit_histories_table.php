<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_edit_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('previous_total', 12, 2)->default(0);
            $table->decimal('new_total', 12, 2)->default(0);
            $table->decimal('previous_shipping_total', 12, 2)->default(0);
            $table->decimal('new_shipping_total', 12, 2)->default(0);
            $table->decimal('previous_discount_total', 12, 2)->default(0);
            $table->decimal('new_discount_total', 12, 2)->default(0);
            $table->decimal('previous_tax_total', 12, 2)->default(0);
            $table->decimal('new_tax_total', 12, 2)->default(0);
            $table->string('payment_action')->nullable();
            $table->text('remarks')->nullable();
            $table->json('before_snapshot')->nullable();
            $table->json('after_snapshot')->nullable();
            $table->json('change_summary')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_edit_histories');
    }
};
