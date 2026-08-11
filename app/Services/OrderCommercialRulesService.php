<?php

namespace App\Services;

use App\Models\Order;

class OrderCommercialRulesService
{
    public const PROVIDER_KEY = 'order_commercials';

    public const PARTIAL_MINIMUM_BELOW_4000_PERCENT_KEY = 'partial_payment_minimum_below_4000_percent';

    public const PARTIAL_MINIMUM_ABOVE_4000_PERCENT_KEY = 'partial_payment_minimum_above_4000_percent';

    public const DISCOUNT_BELOW_4000_PERCENT_KEY = 'discount_below_4000_percent';

    public const DISCOUNT_ABOVE_4000_PERCENT_KEY = 'discount_above_4000_percent';

    public const PARTIAL_PAYMENT_FULL_PAYMENT_THRESHOLD = 5000.0;

    public function __construct(
        private readonly IntegrationSettingsService $integrationSettingsService,
    ) {}

    public function minimumPartialPercent(float $subtotal): float
    {
        return match (true) {
            $subtotal >= 4000 && $subtotal < self::PARTIAL_PAYMENT_FULL_PAYMENT_THRESHOLD => 50.0,
            $subtotal < 3000 => 30.0,
            $subtotal < 4000 => $this->percentageSetting(self::PARTIAL_MINIMUM_BELOW_4000_PERCENT_KEY),
            default => $this->percentageSetting(self::PARTIAL_MINIMUM_ABOVE_4000_PERCENT_KEY),
        };
    }

    public function minimumPartialAmount(Order $order): float
    {
        $total = (float) $order->grand_total;

        return $this->percentageAmount($total, $this->minimumPartialPercent($total));
    }

    public function validatePartialAmount(Order $order, float $amount, ?float $pendingAmount = null): ?string
    {
        $total = (float) $order->grand_total;

        if ($total >= self::PARTIAL_PAYMENT_FULL_PAYMENT_THRESHOLD) {
            return 'Partial payment is not available for orders of INR 5,000.00 or above. Use Pay Now for full payment.';
        }

        $pending = $pendingAmount ?? $order->pendingAmount();

        if ($pending <= 0.01) {
            return 'This order is already fully paid.';
        }

        if ($amount >= $pending) {
            return sprintf(
                'Partial payment amount must be less than the pending balance (INR %s).',
                number_format($pending, 2),
            );
        }

        $minimum = $this->minimumPartialAmount($order);

        if ($minimum > 0 && $amount + 0.01 < $minimum) {
            return sprintf(
                'Partial payment amount must be at least %.2f%% of the order total (INR %s).',
                $this->minimumPartialPercent($total),
                number_format($minimum, 2),
            );
        }

        return null;
    }

    /**
     * @return array{subtotal: float, discount_total: float, grand_total: float, discount_percent: float}
     */
    public function totalsForSubtotal(float $subtotal): array
    {
        $subtotal = round(max(0, $subtotal), 2);
        $discountPercent = $this->discountPercentForSubtotal($subtotal);
        $discountTotal = min($subtotal, $this->percentageAmount($subtotal, $discountPercent));

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'grand_total' => round(max(0, $subtotal - $discountTotal), 2),
            'discount_percent' => $discountPercent,
        ];
    }

    private function discountPercentForSubtotal(float $subtotal): float
    {
        return $subtotal < 4000
            ? $this->percentageSetting(self::DISCOUNT_BELOW_4000_PERCENT_KEY)
            : $this->percentageSetting(self::DISCOUNT_ABOVE_4000_PERCENT_KEY);
    }

    private function percentageSetting(string $settingKey): float
    {
        $value = $this->integrationSettingsService->value(self::PROVIDER_KEY, $settingKey, '0');

        return min(100, max(0, is_numeric($value) ? (float) $value : 0.0));
    }

    private function percentageAmount(float $amount, float $percent): float
    {
        return round(max(0, $amount) * min(100, max(0, $percent)) / 100, 2);
    }
}
