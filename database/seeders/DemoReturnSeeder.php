<?php

namespace Database\Seeders;

use App\Domain\Operations\OperationService;
use App\Models\Marketplace;
use App\Models\Sale;
use Illuminate\Database\Seeder;

/**
 * Пример возврата поверх данных задания, чтобы возвраты были видны в интерфейсе сразу.
 * Тесты сидят только TestDataSeeder, поэтому эталонные цифры задания не меняются.
 */
class DemoReturnSeeder extends Seeder
{
    public function run(OperationService $operations): void
    {
        $sale = Sale::where('marketplace_id', Marketplace::where('code', 'wb')->value('id'))
            ->whereDate('sold_at', '2026-12-06')
            ->firstOrFail();

        $operations->recordReturn($sale, '2026-12-08', 1, restocked: true, reason: 'Не подошёл', logistics: 50_00);
    }
}
