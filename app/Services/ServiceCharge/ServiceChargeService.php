<?php

namespace App\Services\ServiceCharge;

/**
 * Centralised, decimal-safe service charge calculations.
 *
 * Every amount is evaluated from the ORIGINAL (pre-charge) price of a single
 * product. The charge is then embedded into the price the customer sees — it
 * is never exposed as a separate line and never written back to the product.
 */
class ServiceChargeService
{
    private ServiceChargeConfig $config;

    public function __construct(?ServiceChargeConfig $config = null)
    {
        $this->config = $config ?? app(ServiceChargeConfig::class);
    }

    /**
     * Rate as a fraction (0.05, 0.03 or 0) for one product's original price.
     */
    public function rateFor($originalPrice): float
    {
        $price = $this->decimal($originalPrice);
        $rules = $this->config->rules();

        if (bccomp($price, $this->decimal($rules['lower_threshold']), 2) < 0) {
            return round($rules['low_rate_percent'] / 100, 4);
        }

        if (bccomp($price, $this->decimal($rules['upper_threshold']), 2) < 0) {
            return round($rules['mid_rate_percent'] / 100, 4);
        }

        return round($rules['high_rate_percent'] / 100, 4);
    }

    /** Rate as a whole number percent (5.0, 3.0 or 0.0). */
    public function ratePercentFor($originalPrice): float
    {
        return round($this->rateFor($originalPrice) * 100, 2);
    }

    /** Service charge for ONE unit, rounded to two decimals. */
    public function chargeFor($originalPrice): string
    {
        $price = $this->decimal($originalPrice);
        $rate = $this->decimal($this->rateFor($originalPrice));

        return $this->roundMoney(bcmul($price, $rate, 4));
    }

    /** Customer-facing unit price (original price + embedded charge). */
    public function customerPriceFor($originalPrice): string
    {
        return $this->roundMoney(bcadd($this->decimal($originalPrice), $this->chargeFor($originalPrice), 4));
    }

    /** Total charge for a line: charge-per-unit multiplied by quantity. */
    public function lineChargeFor($originalPrice, int $quantity): string
    {
        return $this->roundMoney(bcmul($this->chargeFor($originalPrice), max(0, $quantity), 4));
    }

    /**
     * Immutable pricing snapshot for one product at a point in time.
     *
     * @return array{original_price: string, rate: float, rate_percent: float, charge_per_unit: string, adjusted_unit_price: string}
     */
    public function snapshotFor($originalPrice): array
    {
        $price = $this->decimal($originalPrice);

        return [
            'original_price' => $price,
            'rate' => $this->rateFor($price),
            'rate_percent' => $this->ratePercentFor($price),
            'charge_per_unit' => $this->chargeFor($price),
            'adjusted_unit_price' => $this->customerPriceFor($price),
        ];
    }

    /** Normalise any numeric input to a bcmath-safe 2-decimal string. */
    public function decimal($value): string
    {
        if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', trim($value)) === 1) {
            return $this->roundMoney(trim($value));
        }

        return $this->roundMoney(number_format((float) $value, 8, '.', ''));
    }

    /**
     * Round half-up to 2 decimals. bcadd() truncates at the requested scale,
     * so 0.005 is added first to avoid banker's/float drift on money values.
     */
    private function roundMoney(string $amount): string
    {
        $negative = bccomp($amount, '0', 8) < 0;
        $absolute = ltrim($amount, '-');
        $rounded = bcadd($absolute, '0.005', 2);

        return $negative && bccomp($rounded, '0', 2) > 0 ? '-'.$rounded : $rounded;
    }
}
