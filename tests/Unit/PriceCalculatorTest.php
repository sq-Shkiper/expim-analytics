<?php

namespace Tests\Unit;

use App\Domain\Pricing\CostInputs;
use App\Domain\Pricing\PriceCalculator;
use PHPUnit\Framework\TestCase;

class PriceCalculatorTest extends TestCase
{
    public function test_price_for_margin_and_back(): void
    {
        $calculator = new PriceCalculator();
        $inputs = new CostInputs(unitCost: 1000_00, commissionRate: 10, advertisingRate: 5, logisticsPerUnit: 50_00);

        // (1000 + 50) / (1 - (10 + 5 + 25) / 100) = 1750
        $price = $calculator->priceForMargin($inputs, 25);
        $this->assertSame(1750_00, $price);

        $economics = $calculator->economics($inputs, $price);
        $this->assertSame(437_50, $economics->profit());
        $this->assertEqualsWithDelta(25.0, $economics->margin(), 0.001);
    }

    public function test_rounding_goes_up_and_unreachable_margin_returns_null(): void
    {
        $calculator = new PriceCalculator();
        $inputs = new CostInputs(unitCost: 600_00, commissionRate: 10, advertisingRate: 3.33, logisticsPerUnit: 60_00);

        $price = $calculator->priceForMargin($inputs, 30, 10);
        $this->assertSame(0, $price % 10_00);
        $this->assertGreaterThanOrEqual(30.0, $calculator->economics($inputs, $price)->margin());

        $this->assertNull($calculator->priceForMargin($inputs, 87));
    }
}
