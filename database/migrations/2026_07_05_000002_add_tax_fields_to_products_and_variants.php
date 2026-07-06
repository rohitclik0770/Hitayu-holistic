<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'gst_rate')) {
                $table->decimal('gst_rate', 5, 2)->nullable()->after('hsn_code');
            }

            if (! Schema::hasColumn('products', 'tax_included')) {
                $table->boolean('tax_included')->default(false)->after('gst_rate');
            }
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            if (! Schema::hasColumn('product_variants', 'hsn_code')) {
                $table->string('hsn_code')->nullable()->after('sku')->index();
            }

            if (! Schema::hasColumn('product_variants', 'gst_rate')) {
                $table->decimal('gst_rate', 5, 2)->nullable()->after('price');
            }

            if (! Schema::hasColumn('product_variants', 'tax_included')) {
                $table->boolean('tax_included')->nullable()->after('gst_rate');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn(['hsn_code', 'gst_rate', 'tax_included']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['gst_rate', 'tax_included']);
        });
    }
};
