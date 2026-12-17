<?php

namespace App\Domain\Fifo;

use App\Models\FifoAllocation;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use Illuminate\Support\Facades\DB;

/**
 * Полностью пересобирает списания по товару. На объёмах одного селлера это миллисекунды,
 * а полный пересчёт гарантирует корректность при любых правках задним числом.
 */
class FifoRecalculator
{
    public function __construct(private readonly FifoCalculator $calculator)
    {
    }

    public function recalculate(int $productId): void
    {
        DB::transaction(function () use ($productId) {
            $saleIds = Sale::where('product_id', $productId)->pluck('id');

            FifoAllocation::whereIn('sale_id', $saleIds)->delete();

            $allocations = $this->calculator->allocate(
                $this->batches($productId),
                $this->outflows($productId),
                $this->restocks($productId),
            );

            $now = now();
            $rows = array_map(fn (Allocation $a) => [
                'sale_id' => $a->outflowId,
                'purchase_id' => $a->batchId,
                'return_id' => $a->restockId,
                'quantity' => $a->quantity,
                'unit_cost' => $a->unitCost,
                'total_cost' => $a->totalCost(),
                'created_at' => $now,
                'updated_at' => $now,
            ], $allocations);

            foreach (array_chunk($rows, 500) as $chunk) {
                FifoAllocation::insert($chunk);
            }
        });
    }

    /**
     * @return Batch[]
     */
    public function batches(int $productId): array
    {
        return Purchase::where('product_id', $productId)
            ->get(['id', 'received_at', 'quantity', 'unit_cost'])
            ->map(fn (Purchase $p) => new Batch($p->id, $p->received_at->toDateString(), $p->quantity, $p->unit_cost))
            ->all();
    }

    /**
     * @return Restock[]
     */
    public function restocks(int $productId): array
    {
        return SaleReturn::where('product_id', $productId)
            ->where('restocked', true)
            ->get(['id', 'returned_at', 'sale_id', 'quantity'])
            ->map(fn (SaleReturn $r) => new Restock($r->id, $r->returned_at->toDateString(), $r->sale_id, $r->quantity))
            ->all();
    }

    /**
     * @return Outflow[]
     */
    public function outflows(int $productId): array
    {
        return Sale::where('product_id', $productId)
            ->get(['id', 'sold_at', 'quantity'])
            ->map(fn (Sale $s) => new Outflow($s->id, $s->sold_at->toDateString(), $s->quantity))
            ->all();
    }
}
