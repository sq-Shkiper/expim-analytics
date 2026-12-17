<?php

namespace App\Domain\Pricing;

/**
 * Цена от маржи и маржа от цены. Маржа - доля прибыли в цене продажи, как и в отчётах.
 *
 * Прибыль = Ц - Ц × (комиссия% + реклама%) - логистика - прочее - себестоимость, отсюда
 * Ц = (себестоимость + логистика + прочее) / (1 - (комиссия% + реклама% + маржа%) / 100).
 */
final class PriceCalculator
{
    /**
     * @return int|null цена в копейках, null - маржа недостижима при таких ставках
     */
    public function priceForMargin(CostInputs $inputs, float $margin, int $roundingRubles = 1): ?int
    {
        $denominator = 1 - ($inputs->percentOfPrice() + $margin) / 100;

        if ($denominator <= 0) {
            return null;
        }

        $step = max(1, $roundingRubles) * 100;

        // Округление вверх: после округления маржа не опускается ниже заданной.
        return (int) (ceil($inputs->fixedPerUnit() / $denominator / $step) * $step);
    }

    public function economics(CostInputs $inputs, int $price): UnitEconomics
    {
        return new UnitEconomics(
            price: $price,
            commission: (int) round($price * $inputs->commissionRate / 100),
            advertising: (int) round($price * $inputs->advertisingRate / 100),
            logistics: $inputs->logisticsPerUnit,
            other: $inputs->otherPerUnit,
            cost: $inputs->unitCost,
        );
    }

    /**
     * Максимально достижимая маржа: при бесконечной цене фиксированные затраты стремятся к нулю.
     */
    public function marginCeiling(CostInputs $inputs): float
    {
        return 100 - $inputs->percentOfPrice();
    }
}
