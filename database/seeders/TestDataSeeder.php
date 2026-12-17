<?php

namespace Database\Seeders;

use App\Domain\Fifo\FifoRecalculator;
use App\Enums\ExpenseType;
use App\Models\Marketplace;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use Illuminate\Database\Seeder;

/**
 * Данные из тестового задания. Суммы в копейках.
 */
class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        $ozon = Marketplace::create(['code' => 'ozon', 'name' => 'Ozon']);
        $wb = Marketplace::create(['code' => 'wb', 'name' => 'Wildberries']);

        $a = Product::create(['sku' => 'A-001', 'name' => 'Товар А']);
        $b = Product::create(['sku' => 'B-001', 'name' => 'Товар Б']);

        $a->listings()->createMany([
            ['marketplace_id' => $ozon->id, 'external_id' => '1840001', 'external_article' => 'A-001'],
            ['marketplace_id' => $wb->id, 'external_id' => '254000101', 'external_article' => 'A-001'],
        ]);
        $b->listings()->createMany([
            ['marketplace_id' => $ozon->id, 'external_id' => '1840002', 'external_article' => 'B-001'],
            ['marketplace_id' => $wb->id, 'external_id' => '254000102', 'external_article' => 'B-001'],
        ]);

        foreach ([
            [$a, '2026-12-01', 1, 800_00],
            [$a, '2026-12-03', 3, 1000_00],
            [$b, '2026-12-04', 5, 600_00],
        ] as [$product, $date, $qty, $cost]) {
            Purchase::create(['product_id' => $product->id, 'received_at' => $date, 'quantity' => $qty, 'unit_cost' => $cost]);
        }

        foreach ([
            [$a, $ozon, '2026-12-05', 2, 1500_00, [300_00, 100_00, 150_00]],
            [$a, $wb, '2026-12-06', 1, 1500_00, [150_00, 50_00, 100_00]],
            [$b, $ozon, '2026-12-07', 2, 1200_00, [240_00, 120_00, 80_00]],
        ] as [$product, $marketplace, $date, $qty, $price, [$commission, $logistics, $ads]]) {
            $sale = Sale::create([
                'product_id' => $product->id,
                'marketplace_id' => $marketplace->id,
                'sold_at' => $date,
                'quantity' => $qty,
                'unit_price' => $price,
            ]);

            foreach ([
                ExpenseType::Commission->value => $commission,
                ExpenseType::Logistics->value => $logistics,
                ExpenseType::Advertising->value => $ads,
            ] as $type => $amount) {
                $sale->expenses()->create([
                    'product_id' => $product->id,
                    'marketplace_id' => $marketplace->id,
                    'incurred_at' => $date,
                    'type' => $type,
                    'amount' => $amount,
                ]);
            }
        }

        $recalculator = app(FifoRecalculator::class);
        Product::pluck('id')->each(fn (int $id) => $recalculator->recalculate($id));
    }
}
