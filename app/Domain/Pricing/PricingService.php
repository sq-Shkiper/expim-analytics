<?php

namespace App\Domain\Pricing;

use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitReport;
use App\Domain\Reports\ProfitRow;
use App\Domain\Reports\StockReport;
use App\Models\PriceChange;
use App\Models\PricingRule;
use App\Models\ProductMarketplace;
use App\Models\Purchase;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PricingService
{
    public function __construct(
        private readonly PriceCalculator $calculator,
        private readonly ProfitReport $profitReport,
        private readonly StockReport $stockReport,
    ) {
    }

    public static function historyPeriod(int $days = 90): Period
    {
        $today = CarbonImmutable::today();

        return new Period($today->subDays($days - 1), $today);
    }

    /**
     * Контексты по всем карточкам товаров сразу: отчёты считаются один раз, а не на каждую строку.
     *
     * @return Collection<int, PricingContext>
     */
    public function contexts(?Period $period = null, ?Collection $listings = null, bool $withRules = true): Collection
    {
        $period ??= self::historyPeriod();
        $listings ??= ProductMarketplace::with(['product', 'marketplace'])->get()
            ->sortBy(fn ($l) => [$l->product->name, $l->marketplace->name])->values();

        $rows = $this->profitReport->rows($period);
        $byMarketplace = $this->profitReport->groupBy($rows, 'marketplace_id', 'marketplace_name')->keyBy('marketplace_id');
        $batches = $this->stockReport->batches(CarbonImmutable::today()->toDateString())->groupBy('product_id');
        $rules = ($withRules ? PricingRule::all() : collect())->keyBy(fn ($r) => $r->product_id.':'.$r->marketplace_id);

        return $listings->map(fn (ProductMarketplace $listing) => $this->build(
            $listing,
            $period,
            $rows->first(fn ($r) => $r->product_id === $listing->product_id && $r->marketplace_id === $listing->marketplace_id) ?? new ProfitRow(),
            $byMarketplace->get($listing->marketplace_id) ?? new ProfitRow(),
            $batches->get($listing->product_id, collect())->values(),
            $rules->get($listing->product_id.':'.$listing->marketplace_id),
        ));
    }

    public function context(ProductMarketplace $listing, ?Period $period = null, bool $withRules = true): PricingContext
    {
        return $this->contexts($period, collect([$listing->loadMissing(['product', 'marketplace'])]), $withRules)->first();
    }

    /**
     * Ставки, введённые пользователем в калькуляторе, имеют приоритет над контекстом.
     */
    public function scenario(PricingContext $ctx, int $price, ?CostInputs $inputs = null): Scenario
    {
        $inputs ??= $ctx->inputs();
        $rounding = $ctx->marketplace->price_rounding;

        $stock = $ctx->batches->map(fn ($batch) => [
            'batch' => $batch,
            'economics' => $this->calculator->economics($inputs->withUnitCost($batch->unit_cost), $price),
        ])->all();

        $actual = $ctx->history;
        $whatIf = ProfitRow::sum(collect([$actual]));
        $whatIf->revenue = $actual->units * $price;
        $whatIf->commission = (int) round($whatIf->revenue * $inputs->commissionRate / 100);
        $whatIf->advertising = (int) round($whatIf->revenue * $inputs->advertisingRate / 100);
        $whatIf->logistics = $actual->units * $inputs->logisticsPerUnit;
        $whatIf->other = $actual->units * $inputs->otherPerUnit;

        return new Scenario(
            price: $price,
            unit: $this->calculator->economics($inputs, $price),
            stock: $stock,
            actual: $actual,
            whatIf: $whatIf,
            minPrice: $this->calculator->priceForMargin($inputs, $ctx->marketplace->min_margin, $rounding),
            targetPrice: $this->calculator->priceForMargin($inputs, $ctx->targetMargin(), $rounding),
            minMargin: $ctx->marketplace->min_margin,
        );
    }

    /**
     * Цена, которую система предлагает: фиксированная из индивидуального расчёта или по целевой марже.
     */
    public function recommendedPrice(PricingContext $ctx, ?float $margin = null): ?int
    {
        if ($margin === null && $ctx->rule?->mode === PricingRule::MODE_PRICE) {
            return $ctx->rule->fixed_price;
        }

        return $this->calculator->priceForMargin($ctx->inputs(), $margin ?? $ctx->targetMargin(), $ctx->marketplace->price_rounding);
    }

    public function saveRule(ProductMarketplace $listing, array $data): PricingRule
    {
        return PricingRule::updateOrCreate(
            ['product_id' => $listing->product_id, 'marketplace_id' => $listing->marketplace_id],
            $data,
        );
    }

    public function deleteRule(ProductMarketplace $listing): void
    {
        PricingRule::where('product_id', $listing->product_id)->where('marketplace_id', $listing->marketplace_id)->delete();
    }

    public function applyPrice(ProductMarketplace $listing, int $price, string $source, ?float $margin = null, ?string $comment = null): ?PriceChange
    {
        if ($listing->price === $price) {
            return null;
        }

        return DB::transaction(function () use ($listing, $price, $source, $margin, $comment) {
            $change = PriceChange::create([
                'product_id' => $listing->product_id,
                'marketplace_id' => $listing->marketplace_id,
                'old_price' => $listing->price,
                'new_price' => $price,
                'margin' => $margin !== null ? round($margin, 2) : null,
                'source' => $source,
                'comment' => $comment,
            ]);

            $listing->update(['price' => $price, 'price_updated_at' => now()]);

            return $change;
        });
    }

    /**
     * Массовая установка цены по марже. Товары с индивидуальным расчётом не трогаем:
     * их настроили вручную, и общее изменение не должно это перезатирать.
     *
     * @param  int[]  $listingIds
     * @return array{applied: int, skipped: int, impossible: int}
     */
    public function massApply(array $listingIds, float $margin): array
    {
        $result = ['applied' => 0, 'skipped' => 0, 'impossible' => 0];
        $listings = ProductMarketplace::with(['product', 'marketplace'])->whereIn('id', $listingIds)->get();

        foreach ($this->contexts(null, $listings) as $ctx) {
            if ($ctx->hasIndividualRule()) {
                $result['skipped']++;

                continue;
            }

            $price = $this->recommendedPrice($ctx, $margin);

            if ($price === null) {
                $result['impossible']++;

                continue;
            }

            $this->applyPrice($ctx->listing, $price, 'mass', $this->calculator->economics($ctx->inputs(), $price)->margin(), "маржа {$margin}%");
            $result['applied']++;
        }

        return $result;
    }

    private function build(
        ProductMarketplace $listing,
        Period $period,
        ProfitRow $pair,
        ProfitRow $market,
        Collection $batches,
        ?PricingRule $rule,
    ): PricingContext {
        $mp = $listing->marketplace;
        $pairLabel = 'по продажам товара: '.$pair->units.' шт.';
        $marketLabel = 'среднее по площадке';

        $percent = fn (?float $override, int $pairValue, int $marketValue, float $default) => match (true) {
            $override !== null => new Rate($override, 'индивидуально'),
            $pair->revenue > 0 => new Rate(round($pairValue / $pair->revenue * 100, 2), $pairLabel),
            $market->revenue > 0 => new Rate(round($marketValue / $market->revenue * 100, 2), $marketLabel),
            default => new Rate($default, 'настройка площадки'),
        };

        $perUnit = fn (?int $override, int $pairValue, int $marketValue, int $default) => match (true) {
            $override !== null => new Rate($override, 'индивидуально'),
            $pair->units > 0 => new Rate(intdiv($pairValue, $pair->units), $pairLabel),
            $market->units > 0 => new Rate(intdiv($marketValue, $market->units), $marketLabel),
            default => new Rate($default, 'настройка площадки'),
        };

        if ($batches->isNotEmpty()) {
            $unitCost = new Rate($batches->first()->unit_cost, 'следующая партия FIFO от '.CarbonImmutable::parse($batches->first()->received_at)->format('d.m'));
        } else {
            $last = Purchase::where('product_id', $listing->product_id)->latest('received_at')->value('unit_cost');
            $unitCost = new Rate((int) $last, $last ? 'остатка нет, последняя закупка' : 'нет закупок');
        }

        $lastSalePrice = Sale::where('product_id', $listing->product_id)
            ->where('marketplace_id', $listing->marketplace_id)
            ->latest('sold_at')->latest('id')->value('unit_price');

        return new PricingContext(
            listing: $listing,
            marketplace: $mp,
            rule: $rule,
            historyPeriod: $period,
            history: $pair,
            commission: $percent($rule?->commission_rate, $pair->commission, $market->commission, $mp->commission_rate),
            advertising: $percent($rule?->advertising_rate, $pair->advertising, $market->advertising, $mp->advertising_rate),
            logistics: $perUnit($rule?->logistics_per_unit, $pair->logistics, $market->logistics, $mp->logistics_per_unit),
            other: $perUnit($rule?->other_per_unit, $pair->other, $market->other, 0),
            unitCost: $unitCost,
            batches: $batches,
            currentPrice: $listing->price ?? $lastSalePrice,
            currentPriceSource: $listing->price !== null ? 'установлена' : ($lastSalePrice ? 'цена последней продажи' : 'нет'),
        );
    }
}
