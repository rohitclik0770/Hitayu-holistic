<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $product_id
 * @property int $product_variant_id
 * @property int $qty
 * @property int $received_qty
 * @property float $price
 * @property float $gst_rate
 */
class PurchaseOrderItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'gst_rate' => 'float',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function pendingQty(): int
    {
        return max(0, $this->qty - $this->received_qty);
    }
}
