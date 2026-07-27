<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            if (! Schema::hasColumn('product_variants', 'total_stock')) {
                $table->unsignedInteger('total_stock')->default(0)->after('meta');
            }

            if (! Schema::hasColumn('product_variants', 'reserved_stock')) {
                $table->unsignedInteger('reserved_stock')->default(0)->after('total_stock');
            }

            if (! Schema::hasColumn('product_variants', 'out_stock')) {
                $table->unsignedInteger('out_stock')->default(0)->after('reserved_stock');
            }
        });

        $reservedByVariant = DB::table('stock_reservations')
            ->select('product_variant_id', DB::raw('SUM(quantity) as quantity'))
            ->where('status', 'reserved')
            ->groupBy('product_variant_id')
            ->pluck('quantity', 'product_variant_id');

        DB::table('product_variants')->orderBy('id')->chunkById(200, function ($variants) use ($reservedByVariant): void {
            foreach ($variants as $variant) {
                $reserved = (int) ($reservedByVariant[$variant->id] ?? 0);
                $meta = json_decode((string) $variant->meta, true);
                $available = max(0, (int) data_get($meta, 'quantity_available', 0));
                $reserved = max(0, $reserved);

                DB::table('product_variants')->where('id', $variant->id)->update([
                    'reserved_stock' => $reserved,
                    'total_stock' => $available + $reserved,
                    'out_stock' => 0,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            if (Schema::hasColumn('product_variants', 'out_stock')) {
                $table->dropColumn('out_stock');
            }

            if (Schema::hasColumn('product_variants', 'reserved_stock')) {
                $table->dropColumn('reserved_stock');
            }

            if (Schema::hasColumn('product_variants', 'total_stock')) {
                $table->dropColumn('total_stock');
            }
        });
    }
};
