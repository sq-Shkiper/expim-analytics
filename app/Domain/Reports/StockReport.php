<?php

namespace App\Domain\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Остатки по партиям на дату: поступившее до даты минус списанное FIFO продажами до даты
 * плюс вернувшееся на склад по возвратам до даты.
 */
class StockReport
{
    public const SQL = <<<'SQL'
        SELECT
            pu.id           AS purchase_id,
            pu.product_id,
            p.name          AS product_name,
            pu.received_at,
            pu.quantity     AS received,
            pu.unit_cost,
            pu.quantity - COALESCE(used.quantity, 0) AS remaining
        FROM purchases pu
        JOIN products p ON p.id = pu.product_id
        LEFT JOIN (
            SELECT
                fa.purchase_id,
                SUM(CASE WHEN fa.return_id IS NULL THEN fa.quantity ELSE -fa.quantity END) AS quantity
            FROM fifo_allocations fa
            JOIN sales s ON s.id = fa.sale_id
            LEFT JOIN returns r ON r.id = fa.return_id
            WHERE (fa.return_id IS NULL AND s.sold_at < ?)
               OR (fa.return_id IS NOT NULL AND r.returned_at < ?)
            GROUP BY fa.purchase_id
        ) used ON used.purchase_id = pu.id
        WHERE pu.received_at < ?
          AND pu.quantity - COALESCE(used.quantity, 0) > 0
        ORDER BY p.name, pu.received_at, pu.id
        SQL;

    /**
     * @return Collection<int, object>
     */
    public function batches(string $date): Collection
    {
        $until = CarbonImmutable::parse($date)->addDay()->toDateString();

        return collect(DB::select(self::SQL, [$until, $until, $until]))->map(function (object $row) {
            $row->remaining = (int) $row->remaining;
            $row->unit_cost = (int) $row->unit_cost;
            $row->value = $row->remaining * $row->unit_cost;

            return $row;
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function byProduct(string $date): Collection
    {
        return $this->batches($date)
            ->groupBy('product_id')
            ->map(fn (Collection $batches) => (object) [
                'product_id' => $batches->first()->product_id,
                'product_name' => $batches->first()->product_name,
                'quantity' => $batches->sum('remaining'),
                'value' => $batches->sum('value'),
                'batches' => $batches,
            ])
            ->sortByDesc('value')
            ->values();
    }
}
