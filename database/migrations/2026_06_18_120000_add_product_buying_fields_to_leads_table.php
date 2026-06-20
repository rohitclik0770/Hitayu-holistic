<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->string('lead_type')->default('inquiry')->after('payment_status')->index();
            $table->foreignId('product_id')->nullable()->after('email')->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_variant_id');
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn('lead_type');
        });
    }
};
