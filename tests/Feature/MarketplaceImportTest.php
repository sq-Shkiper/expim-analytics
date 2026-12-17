<?php

namespace Tests\Feature;

use App\Integrations\Marketplaces\MarketplaceImporter;
use App\Integrations\Marketplaces\Wildberries\WildberriesFixtureClient;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\SaleReturn;
use Carbon\CarbonImmutable;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplaceImportTest extends TestCase
{
    use RefreshDatabase;

    private string $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestDataSeeder::class);

        $this->fixture = tempnam(sys_get_temp_dir(), 'wb');
        copy(database_path('fixtures/marketplaces/wb_report_detail.json'), $this->fixture);
    }

    protected function tearDown(): void
    {
        @unlink($this->fixture);
        parent::tearDown();
    }

    public function test_repeated_import_does_not_duplicate_and_applies_backdated_changes(): void
    {
        $this->import();
        $run = $this->import();

        $this->assertSame([5, 0, 0], [$run->received, $run->created, $run->updated]);
        $this->assertSame(1, Sale::where('source', 'api')->count());
        $this->assertSame(4, Expense::where('source', 'api')->count());
        $this->assertSame(1, SaleReturn::where('source', 'api')->count());

        $sale = Sale::where('source', 'api')->first();
        $this->assertSame(1000_00, (int) $sale->allocations()->sum('total_cost'));
        $this->assertSame(176_00 + 55_00 + 55_00, (int) $sale->expenses()->sum('amount'));

        // Покупатель вернул товар: единица снова на складе, по своей партии.
        $this->assertSame(1000_00, (int) $sale->returns()->first()->allocations()->sum('total_cost'));

        // Площадка пересчитала комиссию по уже загруженной продаже.
        $rows = json_decode(file_get_contents($this->fixture), true);
        $rows[0]['ppvz_for_pay'] = 1400;
        file_put_contents($this->fixture, json_encode($rows));

        $run = $this->import();

        $this->assertSame([0, 1], [$run->created, $run->updated]);
        $this->assertSame(200_00, Expense::where('external_id', '9100001:commission')->value('amount'));
        $this->assertSame(4, Expense::where('source', 'api')->count());
    }

    private function import()
    {
        return app(MarketplaceImporter::class)->import(
            new WildberriesFixtureClient($this->fixture),
            CarbonImmutable::parse('2026-12-01'),
            CarbonImmutable::parse('2026-12-31'),
        );
    }
}
