<?php

namespace App\Domain\Operations;

use App\Domain\Fifo\FifoCalculator;
use App\Domain\Fifo\FifoRecalculator;
use App\Domain\Fifo\Outflow;
use App\Enums\ExpenseType;
use App\Events\InventoryChanged;
use App\Models\Purchase;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class OperationService
{
    public function __construct(
        private readonly FifoCalculator $calculator,
        private readonly FifoRecalculator $recalculator,
    ) {
    }

    public function recordPurchase(int $productId, string $date, int $quantity, int $unitCost, ?string $document = null): Purchase
    {
        $purchase = Purchase::create([
            'product_id' => $productId,
            'received_at' => $date,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'document' => $document,
        ]);

        InventoryChanged::dispatch($productId);

        return $purchase;
    }

    /**
     * @param  array<string, int>  $expenses  тип расхода => сумма в копейках
     */
    public function recordSale(
        int $productId,
        int $marketplaceId,
        string $date,
        int $quantity,
        int $unitPrice,
        array $expenses = [],
    ): Sale {
        $this->assertStockAvailable($productId, $date, $quantity);

        $sale = DB::transaction(function () use ($productId, $marketplaceId, $date, $quantity, $unitPrice, $expenses) {
            $sale = Sale::create([
                'product_id' => $productId,
                'marketplace_id' => $marketplaceId,
                'sold_at' => $date,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
            ]);

            foreach ($expenses as $type => $amount) {
                if ($amount > 0) {
                    $sale->expenses()->create([
                        'product_id' => $productId,
                        'marketplace_id' => $marketplaceId,
                        'incurred_at' => $date,
                        'type' => ExpenseType::from($type),
                        'amount' => $amount,
                    ]);
                }
            }

            return $sale;
        });

        InventoryChanged::dispatch($productId);

        return $sale;
    }

    /**
     * Ручной ввод не должен создавать продажи без себестоимости. Данные из API принимаются
     * всегда (продажа на площадке уже случилась), а нехватка показывается на дашборде.
     */
    private function assertStockAvailable(int $productId, string $date, int $quantity): void
    {
        $batches = $this->recalculator->batches($productId);
        $outflows = $this->recalculator->outflows($productId);

        $before = $this->calculator->shortage($this->calculator->allocate($batches, $outflows));

        // id = PHP_INT_MAX: среди продаж одного дня новая списывается последней.
        $outflows[] = new Outflow(PHP_INT_MAX, $date, $quantity);
        $after = $this->calculator->shortage($this->calculator->allocate($batches, $outflows));

        if ($after > $before) {
            throw new InsufficientStock($after - $before);
        }
    }
}
