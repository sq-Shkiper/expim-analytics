<?php

namespace App\Domain\Pricing;

use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitRow;
use App\Models\Marketplace;
use App\Models\PricingRule;
use App\Models\ProductMarketplace;
use Illuminate\Support\Collection;

/**
 * Всё, что известно о товаре на площадке для расчёта цены: ставки с источниками,
 * партии на складе, текущая цена, правило и факт продаж за период истории.
 */
final class PricingContext
{
    /**
     * @param  Collection<int, object>  $batches  остаток по партиям в порядке списания FIFO
     */
    public function __construct(
        public readonly ProductMarketplace $listing,
        public readonly Marketplace $marketplace,
        public readonly ?PricingRule $rule,
        public readonly Period $historyPeriod,
        public readonly ProfitRow $history,
        public readonly Rate $commission,
        public readonly Rate $advertising,
        public readonly Rate $logistics,
        public readonly Rate $other,
        public readonly Rate $unitCost,
        public readonly Collection $batches,
        public readonly ?int $currentPrice,
        public readonly string $currentPriceSource,
    ) {
    }

    public function inputs(): CostInputs
    {
        return new CostInputs(
            (int) $this->unitCost->value,
            (float) $this->commission->value,
            (float) $this->advertising->value,
            (int) $this->logistics->value,
            (int) $this->other->value,
        );
    }

    public function targetMargin(): float
    {
        return $this->rule?->mode === PricingRule::MODE_MARGIN && $this->rule->target_margin !== null
            ? $this->rule->target_margin
            : $this->marketplace->target_margin;
    }

    public function hasIndividualRule(): bool
    {
        return $this->rule !== null;
    }

    public function stockQuantity(): int
    {
        return (int) $this->batches->sum('remaining');
    }
}
