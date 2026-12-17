<?php

namespace Tests\Feature;

use App\Domain\Operations\InsufficientStock;
use App\Domain\Operations\OperationService;
use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitReport;
use App\Domain\Reports\StockReport;
use App\Models\Marketplace;
use App\Models\Product;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfitCalculationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestDataSeeder::class);
    }

    public function test_totals_match_assignment_data(): void
    {
        $report = app(ProfitReport::class);
        $total = $report->total($report->rows($this->december()));

        $this->assertSame(6900_00, $total->revenue);
        $this->assertSame(4000_00, $total->cogs);
        $this->assertSame(1290_00, $total->expenses());
        $this->assertSame(1610_00, $total->profit());
        $this->assertEqualsWithDelta(23.33, $total->margin(), 0.01);

        $stock = app(StockReport::class)->byProduct('2026-12-31');
        $this->assertSame(2800_00, $stock->sum('value'));
        $this->assertSame(4, $stock->sum('quantity'));
    }

    public function test_period_filter_excludes_operations_outside_range(): void
    {
        $report = app(ProfitReport::class);
        $total = $report->total($report->rows(new Period(
            CarbonImmutable::parse('2026-12-06'),
            CarbonImmutable::parse('2026-12-06'),
        )));

        $this->assertSame(1500_00, $total->revenue);
        $this->assertSame(1000_00, $total->cogs);
        $this->assertSame(200_00, $total->profit());

        $this->assertSame(6800_00, app(StockReport::class)->byProduct('2026-12-04')->sum('value'));
    }

    public function test_backdated_sale_reallocates_later_sales(): void
    {
        $productA = Product::where('sku', 'A-001')->value('id');
        $ozon = Marketplace::where('code', 'ozon')->value('id');

        app(OperationService::class)->recordSale($productA, $ozon, '2026-12-02', 1, 1500_00);

        $costs = Sale::where('product_id', $productA)->orderBy('sold_at')->get()
            ->mapWithKeys(fn (Sale $s) => [$s->sold_at->toDateString() => (int) $s->allocations()->sum('total_cost')]);

        $this->assertSame([
            '2026-12-02' => 800_00,
            '2026-12-05' => 2000_00,
            '2026-12-06' => 1000_00,
        ], $costs->all());

        $this->assertSame(1800_00, app(StockReport::class)->byProduct('2026-12-31')->sum('value'));
    }

    public function test_manual_sale_beyond_stock_is_rejected(): void
    {
        $productA = Product::where('sku', 'A-001')->value('id');
        $wb = Marketplace::where('code', 'wb')->value('id');

        $this->expectException(InsufficientStock::class);

        // К 02.12 поступила одна штука, а всего по товару куплено 4 и продано 3.
        app(OperationService::class)->recordSale($productA, $wb, '2026-12-02', 2, 1500_00);
    }

    private function december(): Period
    {
        return new Period(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
    }
}
