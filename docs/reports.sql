-- Финансовый результат товар x площадка за период: продажи, возвраты и расходы.
-- Параметры: :from, :until (дата конца периода + 1 день) - по три раза: для продаж, возвратов и расходов.
-- Используется в App\Domain\Reports\ProfitReport.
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
ORDER BY p.name, m.name;

-- Остатки по партиям на дату: поступившее до даты минус списанное FIFO продажами плюс вернувшееся на склад возвратами до даты.
-- Параметр: :until (дата + 1 день), трижды. Используется в App\Domain\Reports\StockReport.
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
ORDER BY p.name, pu.received_at, pu.id;
