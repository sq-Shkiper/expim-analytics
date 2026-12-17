-- Финансовый результат товар x площадка за период.
-- Параметры: :from, :until (дата конца периода + 1 день) - по два раза, для продаж и для расходов.
-- Используется в App\Domain\Reports\ProfitReport.
SELECT
    p.id                  AS product_id,
    p.name                AS product_name,
    m.id                  AS marketplace_id,
    m.name                AS marketplace_name,
    SUM(t.units)          AS units,
    SUM(t.revenue)        AS revenue,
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
        s.quantity * s.unit_price     AS revenue,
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
        GROUP BY sale_id
    ) fa ON fa.sale_id = s.id
    WHERE s.sold_at >= :from AND s.sold_at < :until

    UNION ALL

    SELECT
        e.product_id,
        e.marketplace_id,
        0, 0, 0,
        CASE WHEN e.type = 'commission'  THEN e.amount ELSE 0 END,
        CASE WHEN e.type = 'logistics'   THEN e.amount ELSE 0 END,
        CASE WHEN e.type = 'advertising' THEN e.amount ELSE 0 END,
        CASE WHEN e.type = 'other'       THEN e.amount ELSE 0 END,
        0
    FROM expenses e
    WHERE e.incurred_at >= :from AND e.incurred_at < :until
) t
JOIN products p     ON p.id = t.product_id
JOIN marketplaces m ON m.id = t.marketplace_id
GROUP BY p.id, p.name, m.id, m.name
ORDER BY p.name, m.name;

-- Остатки по партиям на дату: поступившее до даты минус списанное FIFO продажами до даты.
-- Параметр: :until (дата + 1 день), дважды. Используется в App\Domain\Reports\StockReport.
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
    SELECT fa.purchase_id, SUM(fa.quantity) AS quantity
    FROM fifo_allocations fa
    JOIN sales s ON s.id = fa.sale_id
    WHERE s.sold_at < :until
    GROUP BY fa.purchase_id
) used ON used.purchase_id = pu.id
WHERE pu.received_at < :until
  AND pu.quantity - COALESCE(used.quantity, 0) > 0
ORDER BY p.name, pu.received_at, pu.id;
