<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$language = $_SESSION['farmer_language'] ?? 'mr';
$itemId = filter_var($_GET['item_id'] ?? null, FILTER_VALIDATE_INT);
if (!$itemId) {
    http_response_code(404);
    exit('Bill not found.');
}
$stmt = $pdo->prepare(
    "SELECT i.id, i.confirmed_qty, i.rate, r.request_date, r.pickup_at,
            p.name_mr, p.name_en, p.unit, f.name AS farmer_name, f.village,
            pay.amount, pay.status AS payment_status, pay.paid_at, pay.reference
     FROM farmer_portal_request_items i
     JOIN farmer_portal_offers o ON o.request_item_id = i.id AND o.status = 'approved'
     JOIN farmer_portal_requests r ON r.id = i.request_id
     JOIN farmer_portal_products p ON p.id = i.product_id
     JOIN farmers f ON f.id = i.farmer_id
     JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     WHERE i.id = ? AND i.farmer_id = ?
     LIMIT 1"
);
$stmt->execute([(int) $itemId, (int) $_SESSION['farmer_id']]);
$bill = $stmt->fetch();
if (!$bill) {
    http_response_code(404);
    exit('Bill not found.');
}
$billNumber = 'FP-' . date('Ymd', strtotime($bill['request_date'])) . '-' . str_pad((string) $bill['id'], 6, '0', STR_PAD_LEFT);
$billTotal = round((float) $bill['confirmed_qty'] * (float) $bill['rate'], 2);
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'खरेदी बिल' : 'Purchase bill');
?>
<style>
.farmer-bill{max-width:760px;margin:0 auto;padding:clamp(22px,5vw,44px);border:1px solid #dfe8da;border-radius:20px;background:#fff;box-shadow:0 12px 32px rgba(29,66,42,.07)}
.farmer-bill-head,.farmer-bill-total{display:flex;justify-content:space-between;gap:18px;flex-wrap:wrap}
.farmer-bill table{width:100%;margin:24px 0;border-collapse:collapse}
.farmer-bill th,.farmer-bill td{padding:13px 10px;border-bottom:1px solid #e8eee5;text-align:left}
.farmer-bill-total{padding-top:16px;border-top:2px solid #dfe8da;font-size:1.15rem;font-weight:800}
.farmer-bill-actions{display:flex;justify-content:center;gap:12px;margin:20px auto}
@media print{.farmer-bar,.farmer-app>h1,.farmer-bill-actions{display:none!important}.farmer-app{max-width:none;padding:0}.farmer-bill{max-width:none;border:0;box-shadow:none}}
</style>
<article class="farmer-bill">
    <div class="farmer-bill-head">
        <div>
            <p class="farmer-eyebrow">MYVEGBASKET FARMER PORTAL</p>
            <h2><?= $language === 'mr' ? 'शेतकरी खरेदी बिल' : 'Farmer purchase bill' ?></h2>
        </div>
        <div>
            <strong><?= $language === 'mr' ? 'बिल क्रमांक' : 'Bill no.' ?>:</strong> <?= h($billNumber) ?><br>
            <strong><?= $language === 'mr' ? 'तारीख' : 'Date' ?>:</strong> <?= h(date('d M Y', strtotime($bill['request_date']))) ?>
        </div>
    </div>
    <p><strong><?= $language === 'mr' ? 'शेतकरी' : 'Farmer' ?>:</strong> <?= h($bill['farmer_name']) ?><?= $bill['village'] ? ' · ' . h($bill['village']) : '' ?></p>
    <p><strong><?= $language === 'mr' ? 'पिकअप' : 'Pickup' ?>:</strong> <?= h(date('d M Y, g:i a', strtotime($bill['pickup_at']))) ?></p>
    <table>
        <thead>
            <tr>
                <th><?= $language === 'mr' ? 'उत्पादन' : 'Product' ?></th>
                <th><?= $language === 'mr' ? 'मंजूर प्रमाण' : 'Confirmed quantity' ?></th>
                <th><?= $language === 'mr' ? 'मान्य दर' : 'Agreed rate' ?></th>
                <th><?= $language === 'mr' ? 'रक्कम' : 'Amount' ?></th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><?= h(farmer_product_name($bill)) ?></td>
                <td><?= h($bill['confirmed_qty']) ?> <?= h($bill['unit']) ?></td>
                <td>₹<?= h(number_format((float) $bill['rate'], 2)) ?>/<?= h($bill['unit']) ?></td>
                <td>₹<?= h(number_format($billTotal, 2)) ?></td>
            </tr>
        </tbody>
    </table>
    <div class="farmer-bill-total">
        <span><?= $language === 'mr' ? 'एकूण बिल' : 'Bill total' ?></span>
        <span>₹<?= h(number_format($billTotal, 2)) ?></span>
    </div>
    <?php if (abs($billTotal - (float) $bill['amount']) >= 0.01): ?>
        <p><strong><?= $language === 'mr' ? 'डिलिव्हरीनंतर देय रक्कम' : 'Amount payable after delivery' ?>:</strong> ₹<?= h(number_format((float) $bill['amount'], 2)) ?></p>
    <?php endif; ?>
    <p class="farmer-status<?= $bill['payment_status'] === 'pending' ? ' status-pending' : '' ?>">
        <?= $bill['payment_status'] === 'paid' ? ($language === 'mr' ? 'पेमेंट भरले' : 'Paid') : ($language === 'mr' ? 'पेमेंट प्रलंबित' : 'Payment pending') ?>
    </p>
    <?php if ($bill['paid_at']): ?><p><?= h(date('d M Y', strtotime($bill['paid_at']))) ?> · <?= h($bill['reference'] ?? '') ?></p><?php endif; ?>
</article>
<div class="farmer-bill-actions">
    <button class="btn btn-primary" type="button" onclick="window.print()"><?= $language === 'mr' ? 'बिल प्रिंट / PDF जतन करा' : 'Print / save as PDF' ?></button>
    <a class="btn btn-secondary" href="<?= h(farmer_url('dashboard.php')) ?>"><?= $language === 'mr' ? 'ऑर्डरकडे परत' : 'Back to orders' ?></a>
</div>
<?php farmer_page_end(); ?>
