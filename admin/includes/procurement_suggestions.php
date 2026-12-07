<?php
function get_daily_procurement_suggestions(PDO $pdo): array
{
    $vegetables = $pdo->query(
        "SELECT v.*,
                COALESCE(od.active_order_qty, 0) AS active_order_qty,
                GREATEST(
                    COALESCE(od.active_order_qty, 0) + COALESCE(v.min_buffer_stock, 0) - v.stock,
                    0
                ) AS suggested_purchase_qty
         FROM vegetables v
         LEFT JOIN (
             SELECT oi.vegetable_id, SUM(oi.quantity) AS active_order_qty
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             WHERE o.order_status NOT IN ('cancelled', 'delivered')
             GROUP BY oi.vegetable_id
         ) od ON od.vegetable_id = v.id
         WHERE v.is_active = 1
         ORDER BY v.category, v.name"
    )->fetchAll();

    $distributedStock = $pdo->prepare(
        "SELECT COALESCE(SUM(si.stock), 0)
         FROM store_inventory si
         JOIN dark_stores ds ON ds.id = si.dark_store_id
         WHERE si.vegetable_id = ? AND ds.procurement_mode = 'centralized'"
    );
    foreach ($vegetables as &$vegetable) {
        if (($vegetable['stock_mode'] ?? 'shared') !== 'per_store') {
            continue;
        }
        $distributedStock->execute([(int) $vegetable['id']]);
        $totalAvailable = (float) $vegetable['stock'] + (float) $distributedStock->fetchColumn();
        $vegetable['stock'] = $totalAvailable;
        $vegetable['suggested_purchase_qty'] = max(
            (float) $vegetable['active_order_qty']
                + (float) ($vegetable['min_buffer_stock'] ?? 0)
                - $totalAvailable,
            0
        );
    }
    unset($vegetable);

    return $vegetables;
}
