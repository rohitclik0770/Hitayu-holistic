<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $product_id
 * @property int|null $channel_id
 * @property string|null $name
 * @property string|null $sku
 * @property float|null $price
 * @property string|null $hsn_code
 * @property float|null $gst_rate
 * @property bool|null $tax_included
 * @property int $total_stock
 * @property int $reserved_stock
 * @property int $out_stock
 * @property-read int $available_stock
 */
class ProductVariant extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'price' => 'float',
            'weight' => 'float',
            'gst_rate' => 'float',
            'tax_included' => 'bool',
        ];
    }

    public function getAvailableStockAttribute(): int
    {
        return max(0, (int) $this->total_stock - (int) $this->reserved_stock - (int) $this->out_stock);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<EcommerceChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(EcommerceChannel::class, 'channel_id');
    }

    /**
     * @return HasMany<WarehouseStock, $this>
     */
    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }
}
