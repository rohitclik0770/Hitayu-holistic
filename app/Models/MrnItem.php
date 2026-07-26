<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $mrn_id
 * @property int|null $purchase_order_item_id
 * @property int $product_id
 * @property int $product_variant_id
 * @property int $qty
 * @property float $price
 * @property int $return_qty
 */
class MrnItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Mrn, $this>
     */
    public function mrn(): BelongsTo
    {
        return $this->belongsTo(Mrn::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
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

    public function returnableQty(): int
    {
        return max(0, $this->qty - $this->return_qty);
    }
}
