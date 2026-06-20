<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('handle')->nullable()->after('shopify_product_id');
            $table->string('vendor')->nullable()->after('name');
            $table->string('product_type')->nullable()->after('vendor');
            $table->text('description')->nullable()->after('product_type');
            $table->string('image_url')->nullable()->after('description');
            $table->json('tags')->nullable()->after('image_url');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn([
                'handle',
                'vendor',
                'product_type',
                'description',
                'image_url',
                'tags',
            ]);
        });
    }
};
