<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;

class OrderItemPriceDisplayService
{
    /**
     * @return array{unit_price: float, discount_total: float, gst_rate: float|null, tax_included: bool, tax_total: float, total: float}
     */
    public function forItem(OrderItem $item, ?Order $order = null): array
    {
        $order ??= $item->order;

        $quantity = max(1, (int) $item->quantity);
        $grossUnitPrice = round(max(0, (float) $item->unit_price), 2);
        $lineTotal = round(max(0, (float) ($item->line_total ?: $grossUnitPrice * $quantity)), 2);
        $gstRate = $this->itemGstRate($item);
        $taxIncluded = $this->itemTaxIncluded($item);
        $discountTotal = $this->itemDiscountTotal($item, $order, $lineTotal);
        $taxableTotal = max(0, $lineTotal - $discountTotal);
        $taxTotal = $this->taxTotal($item, $taxableTotal, $gstRate, $taxIncluded);

        return [
            'unit_price' => $this->displayAmount($grossUnitPrice, $gstRate, $taxIncluded),
            'discount_total' => $this->displayAmount($discountTotal, $gstRate, $taxIncluded),
            'gst_rate' => $gstRate,
            'tax_included' => $taxIncluded,
            'tax_total' => $taxTotal,
            'total' => round(max(0, $taxableTotal + ($taxIncluded ? 0 : $taxTotal)), 2),
        ];
    }

    /**
     * @return array{unit_price: float, gst_rate: float|null, tax_included: bool, total: float}
     */
    public function forLead(Lead $lead): array
    {
        $gstRate = $this->leadGstRate($lead);
        $taxIncluded = $this->leadTaxIncluded($lead);
        $unitPrice = round(max(0, (float) $lead->unit_price), 2);

        return [
            'unit_price' => $this->displayAmount($unitPrice, $gstRate, $taxIncluded),
            'gst_rate' => $gstRate,
            'tax_included' => $taxIncluded,
            'total' => round(max(0, (float) $lead->amount), 2),
        ];
    }

    private function itemDiscountTotal(OrderItem $item, ?Order $order, float $lineTotal): float
    {
        $rawDiscountTotal = data_get($item->raw_payload, 'total_discount');

        if (is_numeric($rawDiscountTotal)) {
            return round(max(0, (float) $rawDiscountTotal), 2);
        }

        $subtotal = (float) $order->subtotal;
        $orderDiscount = (float) $order->discount_total;

        if ($subtotal <= 0 || $orderDiscount <= 0) {
            return 0.0;
        }

        return round(max(0, ($lineTotal / $subtotal) * $orderDiscount), 2);
    }

    private function itemGstRate(OrderItem $item): ?float
    {
        $variant = $item->productVariant;
        $product = $item->product;
        $value = $this->usesProviderTax($item, $item->order) ? data_get($item->raw_payload, 'tax_percentage') : null;
        $value ??= ($variant instanceof ProductVariant ? $variant->gst_rate : null)
            ?? ($product instanceof Product ? $product->gst_rate : null)
            ?? app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');

        return is_numeric($value) ? (float) $value : null;
    }

    private function itemTaxIncluded(OrderItem $item): bool
    {
        $variant = $item->productVariant;
        $product = $item->product;
        $value = ($variant instanceof ProductVariant ? $variant->tax_included : null)
            ?? ($product instanceof Product ? $product->tax_included : null)
            ?? data_get($item->raw_payload, 'tax_included')
            ?? (app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included');

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function leadGstRate(Lead $lead): ?float
    {
        $variant = $lead->productVariant;
        $product = $lead->product;
        $value = ($variant instanceof ProductVariant ? $variant->gst_rate : null)
            ?? ($product instanceof Product ? $product->gst_rate : null)
            ?? app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');

        return is_numeric($value) ? (float) $value : null;
    }

    private function leadTaxIncluded(Lead $lead): bool
    {
        $variant = $lead->productVariant;
        $product = $lead->product;
        $value = ($variant instanceof ProductVariant ? $variant->tax_included : null)
            ?? ($product instanceof Product ? $product->tax_included : null)
            ?? (app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included');

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function taxTotal(OrderItem $item, float $taxableTotal, ?float $gstRate, bool $taxIncluded): float
    {
        $savedTaxTotal = round(max(0, (float) $item->tax_total), 2);

        if (($this->usesProviderTax($item, $item->order) && is_numeric(data_get($item->raw_payload, 'tax_total'))) || $savedTaxTotal > 0 || $gstRate === null || $gstRate <= 0) {
            return $savedTaxTotal;
        }

        if ($taxIncluded) {
            return round($taxableTotal - ($taxableTotal / (1 + ($gstRate / 100))), 2);
        }

        return round($taxableTotal * $gstRate / 100, 2);
    }

    private function displayAmount(float $amount, ?float $gstRate, bool $taxIncluded): float
    {
        if (! $taxIncluded || $gstRate === null || $gstRate <= 0) {
            return round(max(0, $amount), 2);
        }

        return round(max(0, $amount / (1 + ($gstRate / 100))), 2);
    }

    private function usesProviderTax(OrderItem $item, ?Order $order): bool
    {
        return ($order instanceof Order && $order->source === SrCheckoutAbandonedCheckoutService::SOURCE)
            || data_get($item->raw_payload, 'source') === SrCheckoutAbandonedCheckoutService::SOURCE;
    }
}
