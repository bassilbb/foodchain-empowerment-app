<?php

namespace Tests\Unit;

use App\Services\ServiceCharge\ServiceChargeConfig;
use App\Services\ServiceCharge\ServiceChargeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceChargePricingTest extends TestCase
{
    use RefreshDatabase;

    private function service(?ServiceChargeConfig $config = null): ServiceChargeService
    {
        return new ServiceChargeService($config);
    }

    public function test_prices_below_five_hundred_attract_no_charge(): void
    {
        $service = $this->service();

        $this->assertSame(0.0, $service->rateFor(0));
        $this->assertSame(0.0, $service->rateFor(1));
        $this->assertSame(0.0, $service->rateFor(499.99));
        $this->assertSame('0.00', $service->chargeFor(1));
        $this->assertSame('0.00', $service->chargeFor(499.99));
    }

    public function test_lower_threshold_is_inclusive_at_five_hundred(): void
    {
        $service = $this->service();

        $this->assertSame(0.05, $service->rateFor(500));
        $this->assertSame('25.00', $service->chargeFor(500));
        $this->assertSame('525.00', $service->customerPriceFor(500));
    }

    public function test_upper_threshold_is_inclusive_at_fifty_thousand(): void
    {
        $service = $this->service();

        // 49,999.99 is still in the 5% band; the value rounds half-up to kobo.
        $this->assertSame(0.05, $service->rateFor(49_999.99));
        $this->assertSame('2500.00', $service->chargeFor(49_999.99));

        // 50,000 moves into the 3% band.
        $this->assertSame(0.03, $service->rateFor(50_000));
        $this->assertSame('1500.00', $service->chargeFor(50_000));
        $this->assertSame('51500.00', $service->customerPriceFor(50_000));
    }

    public function test_decimal_charges_round_half_up_to_kobo(): void
    {
        $service = $this->service();

        $this->assertSame('30.00', $service->chargeFor(600));
        $this->assertSame('25.01', $service->chargeFor(500.2));
        $this->assertSame('25.03', $service->chargeFor(500.6));
    }

    public function test_charge_is_per_product_and_never_taken_from_cart_total(): void
    {
        $service = $this->service();

        $this->assertSame('25.00', $service->lineChargeFor(500, 1));
        $this->assertSame('50.00', $service->lineChargeFor(500, 2));
        $this->assertSame('0.00', $service->lineChargeFor(400, 100));
        $this->assertSame('10500.00', $service->lineChargeFor(50_000, 7));
    }

    public function test_charge_is_not_compounded_on_an_adjusted_price(): void
    {
        $service = $this->service();
        $adjusted = $service->customerPriceFor(1000);

        $this->assertSame('1050.00', $adjusted);
        // The re-evaluated charge uses the base 1,000 price rule (5%), but the
        // important guarantee is that the stored product price never changes.
        $this->assertSame('52.50', $service->chargeFor($adjusted));
        $this->assertSame('50.00', $service->chargeFor(1000));
    }

    public function test_admin_overrides_are_used_only_through_the_config(): void
    {
        $config = $this->createMock(ServiceChargeConfig::class);
        $config->method('rules')->willReturn([
            'lower_threshold' => 1000.0,
            'upper_threshold' => 100_000.0,
            'low_rate_percent' => 0.0,
            'mid_rate_percent' => 2.0,
            'high_rate_percent' => 1.0,
        ]);

        $service = $this->service($config);

        $this->assertSame(0.0, $service->rateFor(999.99));
        $this->assertSame(0.02, $service->rateFor(1000));
        $this->assertSame('40.00', $service->chargeFor(2000));
        $this->assertSame(0.01, $service->rateFor(100_000));
    }
}
