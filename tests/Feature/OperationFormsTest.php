<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Models\Product;
use App\Support\Money;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestDataSeeder::class);
    }

    public function test_new_purchase_and_sale_update_dashboard(): void
    {
        $productB = Product::where('sku', 'B-001')->value('id');
        $wb = Marketplace::where('code', 'wb')->value('id');

        $this->post(route('purchases.store'), [
            'product_id' => $productB, 'date' => '2026-12-08', 'quantity' => 2, 'unit_cost' => '650',
        ])->assertSessionHasNoErrors();

        // 4 шт. Б: 3 из партии 04.12 по 600 и 1 из партии 08.12 по 650.
        $this->post(route('sales.store'), [
            'product_id' => $productB, 'marketplace_id' => $wb, 'date' => '2026-12-09', 'quantity' => 4,
            'unit_price' => '1300', 'expenses' => ['commission' => '520', 'logistics' => '200'],
        ])->assertSessionHasNoErrors();

        $this->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertSeeInOrder([
                'Выручка', Money::format(12100_00),
                'Себестоимость', Money::format(6450_00),
                'Расходы', Money::format(2010_00),
                'Прибыль', Money::format(3640_00),
            ]);
    }

    public function test_sale_without_stock_returns_validation_error(): void
    {
        $productB = Product::where('sku', 'B-001')->value('id');
        $ozon = Marketplace::where('code', 'ozon')->value('id');

        $this->from(route('operations'))
            ->post(route('sales.store'), [
                'product_id' => $productB, 'marketplace_id' => $ozon, 'date' => '2026-12-10', 'quantity' => 10, 'unit_price' => '1200',
            ])
            ->assertRedirect(route('operations'))
            ->assertSessionHasErrors('operation', null, 'sale');

        $this->assertDatabaseCount('sales', 3);
    }
}
