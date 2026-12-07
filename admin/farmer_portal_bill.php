<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
if (is_tenant_request()) {
    http_response_code(404);
    exit('Bill not found.');
}

$itemId = filter_var($_GET['item_id'] ?? null, FILTER_VALIDATE_INT);
if (!$itemId) {
    http_response_code(404);
    exit('Bill not found.');
}
$stmt = $pdo->prepare(
    "SELECT i.id, i.confirmed_qty, i.rate, r.request_date, r.pickup_at,
            p.name_en, p.unit, f.name AS farmer_name, f.village,
            pay.amount, pay.status AS payment_status, pay.paid_at, pay.reference
     FROM farmer_portal_request_items i
     JOIN farmer_portal_offers o ON o.request_item_id = i.id AND o.status = 'approved'
     JOIN farmer_portal_requests r ON r.id = i.request_id
     JOIN farmer_portal_products p ON p.id = i.product_id
     JOIN farmers f ON f.id = i.farmer_id
     JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     WHERE i.id = ?
     LIMIT 1"
);
$stmt->execute([(int) $itemId]);
$bill = $stmt->fetch();
if (!$bill) {
    http_response_code(404);
    exit('Bill not found.');
}
$billNumber = 'FP-' . date('Ymd', strtotime($bill['request_date'])) . '-' . str_pad((string) $bill['id'], 6, '0', STR_PAD_LEFT);
$billTotal = round((float) $bill['confirmed_qty'] * (float) $bill['rate'], 2);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Farmer purchase bill <?= h($billNumber) ?></title>
    <style>
        body{margin:0;padding:24px;background:#f4f7f2;color:#1b3427;font:16px/1.5 Arial,sans-serif}
        main{max-width:760px;margin:0 auto;padding:36px;border:1px solid #dfe8da;border-radius:16px;background:#fff}
        header,.total{display:flex;justify-content:space-between;gap:18px;flex-wrap:wrap}
        table{width:100%;margin:24px 0;border-collapse:collapse}
        th,td{padding:13px 10px;border-bottom:1px solid #e8eee5;text-align:left}
        .total{padding-top:16px;border-top:2px solid #dfe8da;font-size:1.15rem;font-weight:700}
        .actions{text-align:center;margin:20px}
        @media print{body{padding:0;background:#fff}main{max-width:none;border:0;border-radius:0}.actions{display:none}}
    </style>
</head>
<body>
<main>
    <header>
        <div><small>MYVEGBASKET FARMER PORTAL</small><h1>Farmer purchase bill</h1></div>
        <div><strong>Bill no.:</strong> <?= h($billNumber) ?><br><strong>Date:</strong> <?= h(date('d M Y', strtotime($bill['request_date']))) ?></div>
    </header>
    <p><strong>Farmer:</strong> <?= h($bill['farmer_name']) ?><?= $bill['village'] ? ' · ' . h($bill['village']) : '' ?></p>
    <p><strong>Pickup:</strong> <?= h(date('d M Y, g:i a', strtotime($bill['pickup_at']))) ?></p>
    <table>
        <thead><tr><th>Product</th><th>Confirmed quantity</th><th>Agreed rate</th><th>Amount</th></tr></thead>
        <tbody><tr>
            <td><?= h($bill['name_en']) ?></td>
            <td><?= h($bill['confirmed_qty']) ?> <?= h($bill['unit']) ?></td>
            <td>₹<?= h(number_format((float) $bill['rate'], 2)) ?>/<?= h($bill['unit']) ?></td>
            <td>₹<?= h(number_format($billTotal, 2)) ?></td>
        </tr></tbody>
    </table>
    <div class="total"><span>Bill total</span><span>₹<?= h(number_format($billTotal, 2)) ?></span></div>
    <?php if (abs($billTotal - (float) $bill['amount']) >= 0.01): ?>
        <p><strong>Amount payable after delivery:</strong> ₹<?= h(number_format((float) $bill['amount'], 2)) ?></p>
    <?php endif; ?>
    <p><strong>Payment:</strong> <?= h(ucfirst($bill['payment_status'])) ?>
        <?php if ($bill['paid_at']): ?> · <?= h(date('d M Y', strtotime($bill['paid_at']))) ?> · <?= h($bill['reference'] ?? '') ?><?php endif; ?>
    </p>
</main>
<div class="actions"><button type="button" onclick="window.print()">Print / save as PDF</button></div>
</body>
</html>
