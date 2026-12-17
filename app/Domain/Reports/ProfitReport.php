<?php

namespace App\Domain\Reports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Финансовый результат в разрезе товар x площадка за период.
 *
 * Продажи и расходы собираются через UNION ALL, а не JOIN: у одной продажи несколько
 * расходов и несколько списаний FIFO, и JOIN размножил бы выручку.
 * Выручка и себестоимость попадают в период по дате продажи, расходы - по дате начисления.
 * Возврат - по своей дате: уменьшает выручку, а себестоимость - только если товар вернулся на склад;
 * себестоимость списанного (брак, утерян) остаётся в расходах периода продажи.
 * Граница периода - полуинтервал [from, to + 1 день): так фильтр не зависит от того, хранит ли драйвер БД время в поле date.
 */
class ProfitReport
{
    public const SQL = <<<'SQL'
        SELECT
            p.id                  AS product_id,
            p.name                AS product_name,
            m.id                  AS marketplace_id,
            m.name                AS marketplace_name,
            SUM(t.units)          AS units,
            SUM(t.returned_units) AS returned_units,
            SUM(t.revenue)        AS revenue,
            SUM(t.returns_amount) AS returns_amount,
            SUM(t.cogs)           AS cogs,
            SUM(t.commission)     AS commission,
            SUM(t.logistics)      AS logistics,
            SUM(t.advertising)    AS advertising,
            SUM(t.other)          AS other,
            SUM(t.shortage_units) AS shortage_units
        FROM (
            SELECT
                s.product_id,
                s.marketplace_id,
                s.quantity                    AS units,
                0                             AS returned_units,
                s.quantity * s.unit_price     AS revenue,
                0                             AS returns_amount,
                COALESCE(fa.cost, 0)          AS cogs,
                0 AS commission, 0 AS logistics, 0 AS advertising, 0 AS other,
                COALESCE(fa.shortage, 0)      AS shortage_units
            FROM sales s
            LEFT JOIN (
                SELECT
                    sale_id,
                    SUM(total_cost) AS cost,
                    SUM(CASE WHEN purchase_id IS NULL THEN quantity ELSE 0 END) AS shortage
                FROM fifo_allocations
                WHERE return_id IS NULL
                GROUP BY sale_id
            ) fa ON fa.sale_id = s.id
            WHERE s.sold_at >= ? AND s.sold_at < ?

            UNION ALL

            SELECT
                r.product_id,
                r.marketplace_id,
                0,
                r.quantity,
                -(r.quantity * s.unit_price),
                r.quantity * s.unit_price,
                -COALESCE(ra.cost, 0),
                0, 0, 0, 0,
                0
            FROM returns r
            JOIN sales s ON s.id = r.sale_id
            LEFT JOIN (
                SELECT return_id, SUM(total_cost) AS cost
                FROM fifo_allocations
                WHERE return_id IS NOT NULL
                GROUP BY return_id
            ) ra ON ra.return_id = r.id
            WHERE r.returned_at >= ? AND r.returned_at < ?

            UNION ALL

            SELECT
                e.product_id,
                e.marketplace_id,
                0, 0, 0, 0, 0,
                CASE WHEN e.type = 'commission'  THEN e.amount ELSE 0 END,
                CASE WHEN e.type = 'logistics'   THEN e.amount ELSE 0 END,
                CASE WHEN e.type = 'advertising' THEN e.amount ELSE 0 END,
                CASE WHEN e.type = 'other'       THEN e.amount ELSE 0 END,
                0
            FROM expenses e
            WHERE e.incurred_at >= ? AND e.incurred_at < ?
        ) t
        JOIN products p     ON p.id = t.product_id
        JOIN marketplaces m ON m.id = t.marketplace_id
        GROUP BY p.id, p.name, m.id, m.name
        ORDER BY p.name, m.name
        SQL;

    /**
     * @return Collection<int, ProfitRow>
     */
    public function rows(Period $period): Collection
    {
        $bindings = array_merge(...array_fill(0, 3, [$period->fromDate(), $period->untilDate()]));

        return collect(DB::select(self::SQL, $bindings))
            ->map(fn (object $row) => ProfitRow::fromDb($row));
    }

    /**
     * @param  Collection<int, ProfitRow>  $rows
     * @return Collection<int|string, ProfitRow>
     */
    public function groupBy(Collection $rows, string $key, string $label): Collection
    {
        return $rows
            ->groupBy($key)
            ->map(fn (Collection $group) => ProfitRow::sum($group, [
                $key => $group->first()->{$key},
                $label => $group->first()->{$label},
            ]))
            ->sortByDesc(fn (ProfitRow $row) => $row->profit())
            ->values();
    }

    /**
     * @param  Collection<int, ProfitRow>  $rows
     */
    public function total(Collection $rows): ProfitRow
    {
        return ProfitRow::sum($rows);
    }
}
