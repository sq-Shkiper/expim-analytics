<?php

namespace App\Domain\Pricing;

use App\Domain\Reports\ProfitRow;

/**
 * Что будет при цене X: экономика единицы, прогноз по остатку и сравнение с фактом за период.
 */
final class Scenario
{
    /**
     * @param  array<int, array{batch: object, economics: UnitEconomics}>  $stock
     */
    public function __construct(
        public readonly int $price,
        public readonly UnitEconomics $unit,
        public readonly array $stock,
        public readonly ProfitRow $actual,
        public readonly ProfitRow $whatIf,
        public readonly ?int $minPrice,
        public readonly ?int $targetPrice,
        public readonly float $minMargin,
    ) {
    }

    public function stockRevenue(): int
    {
        return array_sum(array_map(fn ($row) => $row['batch']->remaining * $row['economics']->price, $this->stock));
    }

    public function stockProfit(): int
    {
        return array_sum(array_map(fn ($row) => $row['batch']->remaining * $row['economics']->profit(), $this->stock));
    }

    public function stockMargin(): ?float
    {
        return $this->stockRevenue() > 0 ? $this->stockProfit() / $this->stockRevenue() * 100 : null;
    }

    public function belowMinimum(): bool
    {
        return $this->unit->margin() !== null && $this->unit->margin() < $this->minMargin;
    }

    public function isLoss(): bool
    {
        return $this->unit->profit() < 0;
    }
}
