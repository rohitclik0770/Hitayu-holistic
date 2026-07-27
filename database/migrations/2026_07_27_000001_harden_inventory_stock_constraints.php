<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_reservations')) {
            $duplicateGroups = DB::table('stock_reservations')
                ->select('order_id', 'product_variant_id', DB::raw('MIN(id) as keep_id'), DB::raw('SUM(quantity) as total_quantity'), DB::raw('MAX(updated_at) as latest_updated_at'))
                ->groupBy('order_id', 'product_variant_id')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            foreach ($duplicateGroups as $group) {
                DB::table('stock_reservations')
                    ->where('id', $group->keep_id)
                    ->update([
                        'quantity' => max(0, (int) $group->total_quantity),
                        'updated_at' => $group->latest_updated_at ?: now(),
                    ]);

                DB::table('stock_reservations')
                    ->where('order_id', $group->order_id)
                    ->where('product_variant_id', $group->product_variant_id)
                    ->where('id', '!=', $group->keep_id)
                    ->delete();
            }

            Schema::table('stock_reservations', function (Blueprint $table): void {
                $table->unique(['order_id', 'product_variant_id'], 'stock_res_order_variant_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_reservations')) {
            Schema::table('stock_reservations', function (Blueprint $table): void {
                $table->dropUnique('stock_res_order_variant_unique');
            });
        }
    }
};
