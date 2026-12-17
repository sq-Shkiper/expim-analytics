<?php

namespace Tests\Feature;

use App\Domain\Operations\InsufficientStock;
use App\Domain\Operations\InvalidOperation;
use App\Domain\Operations\OperationService;
use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitReport;
use App\Domain\Reports\ProfitRow;
use App\Domain\Reports\StockReport;
use App\Models\Marketplace;
use App\Models\OperationChange;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnsAndCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private OperationService $ops;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestDataSeeder::class);
        $this->ops = app(OperationService::class);
    }

    public function test_restocked_return_reduces_revenue_and_cost_and_goes_back_to_its_batch(): void
    {
        // Продажа WB 06.12: 1 шт. Товара А из партии 03.12 по 1 000.
        $this->ops->recordReturn($this->sale('2026-12-06'), '2026-12-08', 1, restocked: true, logistics: 50_00);

        $total = $this->december();
        $this->assertSame(5400_00, $total->revenue);
        $this->assertSame(1500_00, $total->returns_amount);
        $this->assertSame(3000_00, $total->cogs);
        $this->assertSame(1340_00, $total->expenses());
        $this->assertSame(1060_00, $total->profit());

        $this->assertSame(3800_00, app(StockReport::class)->byProduct('2026-12-31')->sum('value'));
        $this->assertSame(2800_00, app(StockReport::class)->byProduct('2026-12-07')->sum('value'), 'До даты возврата товар ещё не на складе');

        // Обе оставшиеся единицы - из партии 03.12 по 1 000, нехватки нет.
        $sale = $this->ops->recordSale($this->product('A-001'), $this->marketplace('ozon'), '2026-12-09', 2, 1500_00);
        $this->assertSame(2000_00, (int) $sale->allocations()->sum('total_cost'));
    }

    public function test_written_off_return_keeps_cost_as_loss(): void
    {
        $this->ops->recordReturn($this->sale('2026-12-05'), '2026-12-08', 1, restocked: false, reason: 'Брак, списание');

        $total = $this->december();
        $this->assertSame(5400_00, $total->revenue);
        $this->assertSame(4000_00, $total->cogs);
        $this->assertSame(110_00, $total->profit());
        $this->assertSame(2800_00, app(StockReport::class)->byProduct('2026-12-31')->sum('value'));
    }

    public function test_return_is_validated_against_sale(): void
    {
        $sale = $this->sale('2026-12-05');

        $this->assertThrows(fn () => $this->ops->recordReturn($sale, '2026-12-08', 3, true), InvalidOperation::class);
        $this->assertThrows(fn () => $this->ops->recordReturn($sale, '2026-12-04', 1, true), InvalidOperation::class);
    }

    public function test_backdated_purchase_correction_recalculates_and_is_logged(): void
    {
        $purchase = Purchase::whereDate('received_at', '2026-12-03')->first();

        $this->ops->updatePurchase($purchase, '2026-12-03', 3, 900_00, null, 'Ошибка в накладной');

        $this->assertSame(800_00 + 900_00 + 900_00 + 1200_00, $this->december()->cogs);

        $change = OperationChange::sole();
        $this->assertSame('Ошибка в накладной', $change->reason);
        $this->assertSame(['Цена закупки' => [1000_00, 900_00]], $change->diff());
    }

    public function test_corrections_that_leave_sales_without_stock_are_rejected(): void
    {
        $purchase = Purchase::whereDate('received_at', '2026-12-03')->first();

        // Продажа 05.12 уже списала единицу из этой партии.
        $this->assertThrows(fn () => $this->ops->updatePurchase($purchase, '2026-12-06', 3, 1000_00, null, 'дата'), InsufficientStock::class);
        $this->assertThrows(fn () => $this->ops->deletePurchase($purchase, 'дубль'), InsufficientStock::class);

        // Вернувшаяся единица уже снова продана - возврат удалить нельзя.
        $return = $this->ops->recordReturn($this->sale('2026-12-06'), '2026-12-08', 1, true);
        $this->ops->recordSale($this->product('A-001'), $this->marketplace('ozon'), '2026-12-09', 2, 1500_00);
        $this->assertThrows(fn () => $this->ops->deleteReturn($return->fresh(), 'ошибка'), InsufficientStock::class);

        $this->assertSame(0, OperationChange::count());
    }

    public function test_deleted_sale_frees_stock_and_stays_in_log(): void
    {
        $this->ops->deleteSale($this->sale('2026-12-06'), 'Заказ отменён до отгрузки');

        $this->assertSame(3800_00, app(StockReport::class)->byProduct('2026-12-31')->sum('value'));
        $this->assertSame(5400_00, $this->december()->revenue);
        $this->assertSame('deleted', OperationChange::sole()->action);
    }

    public function test_forms_require_reason_for_corrections(): void
    {
        $sale = $this->sale('2026-12-06');

        $this->post(route('returns.store'), ['sale_id' => $sale->id, 'date' => '2026-12-08', 'quantity' => 1, 'condition' => 'lost', 'reason' => 'не дошёл до покупателя'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Утерян: не дошёл до покупателя', $sale->returns()->value('reason'));

        $edit = ['marketplace_id' => $sale->marketplace_id, 'date' => '2026-12-06', 'quantity' => 1, 'unit_price' => '1450', 'expenses' => ['commission' => '145']];

        $this->put(route('operations.update', ['sale', $sale->id]), $edit)->assertSessionHasErrors('change_reason');
        $this->assertSame(1500_00, $sale->fresh()->unit_price);

        $this->put(route('operations.update', ['sale', $sale->id]), $edit + ['change_reason' => 'Площадка изменила цену продажи'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1450_00, $sale->fresh()->unit_price);
        $this->assertSame(['Цена' => [1500_00, 1450_00], 'Комиссия' => [150_00, 145_00], 'Логистика' => [50_00, null], 'Реклама' => [100_00, null]], OperationChange::sole()->diff());
    }

    private function december(): ProfitRow
    {
        $report = app(ProfitReport::class);

        return $report->total($report->rows(new Period(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'))));
    }

    private function sale(string $date): Sale
    {
        return Sale::whereDate('sold_at', $date)->sole();
    }

    private function product(string $sku): int
    {
        return Product::where('sku', $sku)->value('id');
    }

    private function marketplace(string $code): int
    {
        return Marketplace::where('code', $code)->value('id');
    }
}
