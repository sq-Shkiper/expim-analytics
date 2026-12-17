<?php

namespace App\Domain\Pricing;

/**
 * Затраты на единицу товара, от которых считается цена. Ставки - в процентах от цены, суммы - в копейках.
 */
final class CostInputs
{
    public function __construct(
        public readonly int $unitCost,
        public readonly float $commissionRate,
        public readonly float $advertisingRate,
        public readonly int $logisticsPerUnit,
        public readonly int $otherPerUnit = 0,
    ) {
    }

    public function withUnitCost(int $unitCost): self
    {
        return new self($unitCost, $this->commissionRate, $this->advertisingRate, $this->logisticsPerUnit, $this->otherPerUnit);
    }

    public function percentOfPrice(): float
    {
        return $this->commissionRate + $this->advertisingRate;
    }

    public function fixedPerUnit(): int
    {
        return $this->unitCost + $this->logisticsPerUnit + $this->otherPerUnit;
    }
}
