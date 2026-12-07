<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$language = $_SESSION['farmer_language'] ?? 'mr';
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
$dateError = '';
$isValidDate = function ($value) use ($datePattern) {
    if (!preg_match($datePattern, $value)) {
        return false;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    $errors = DateTime::getLastErrors();
    return $date !== false
        && $date->format('Y-m-d') === $value
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
};
$isValidFrom = $from === '' || $isValidDate($from);
$isValidTo = $to === '' || $isValidDate($to);
if (!$isValidFrom || !$isValidTo || ($from !== '' && $to !== '' && $from > $to)) {
    $dateError = $language === 'mr' ? 'कृपया योग्य तारीख कालावधी निवडा.' : 'Choose a valid date range.';
}
$fromDate = $from !== '' && $isValidFrom && $dateError === '' ? $from : '2000-01-01';
$toDate = $to !== '' && $isValidTo && $dateError === '' ? $to : '2099-12-31';
$stmt = $pdo->prepare(
    "SELECT r.request_date, p.name_mr, p.name_en, p.unit, i.requested_qty, i.confirmed_qty,
            i.response_status, d.received_qty, d.quality,
            pay.status AS payment_status, pay.amount, pay.paid_at, pay.reference
     FROM farmer_portal_request_items i
     JOIN farmer_portal_requests r ON r.id = i.request_id
     JOIN farmer_portal_products p ON p.id = i.product_id
     JOIN farmer_portal_offers approved_offer ON approved_offer.request_item_id = i.id AND approved_offer.status = 'approved'
     LEFT JOIN farmer_portal_deliveries d ON d.request_item_id = i.id
     LEFT JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     WHERE i.farmer_id = ? AND i.response_status IN ('confirmed', 'reduced')
       AND r.request_date BETWEEN ? AND ?
     ORDER BY r.request_date DESC, i.id DESC"
);
$stmt->execute([(int) $_SESSION['farmer_id'], $fromDate, $toDate]);
$rows = $stmt->fetchAll();
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'ऑर्डर आणि पेमेंट इतिहास' : 'Orders and payment history');
?>
<section class="farmer-panel">
    <div class="farmer-section-heading">
        <span class="farmer-product-icon" aria-hidden="true">🗓️</span>
        <div>
            <p class="farmer-eyebrow"><?= $language === 'mr' ? 'नोंदी शोधा' : 'FIND A RECORD' ?></p>
            <h2><?= $language === 'mr' ? 'तारीख निवडा' : 'Choose dates' ?></h2>
        </div>
    </div>
    <form method="get" class="farmer-actions farmer-filter-form">
        <label><?= $language === 'mr' ? 'पासून' : 'From' ?> <input type="date" name="from" value="<?= h($from) ?>"></label>
        <label><?= $language === 'mr' ? 'पर्यंत' : 'To' ?> <input type="date" name="to" value="<?= h($to) ?>"></label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'शोधा' : 'Filter' ?></button>
    </form>
</section>
<?php if ($dateError): ?><div class="farmer-notice farmer-error" role="alert"><?= h($dateError) ?></div><?php endif; ?>
<?php if (!$rows): ?>
    <div class="farmer-panel"><p><?= $language === 'mr' ? 'या कालावधीसाठी नोंदी नाहीत.' : 'No records for this date range.' ?></p></div>
<?php else: ?>
    <div class="farmer-grid">
        <?php foreach ($rows as $row): ?>
            <?php $productImage = farmer_product_image_url($row); ?>
            <article class="farmer-card">
                <div class="farmer-card-heading">
                    <?php if ($productImage): ?>
                        <img class="farmer-product-image" src="<?= h($productImage) ?>" alt="" width="72" height="72" loading="lazy" decoding="async">
                    <?php else: ?>
                        <span class="farmer-product-image-fallback" aria-hidden="true"></span>
                    <?php endif; ?>
                    <div>
                        <p class="farmer-eyebrow"><?= h(date('d M Y', strtotime($row['request_date']))) ?></p>
                        <h2><?= h(farmer_product_name($row)) ?></h2>
                    </div>
                </div>
                <div class="farmer-facts">
                    <div class="farmer-fact">
                        <span class="farmer-fact-label"><?= $language === 'mr' ? 'मंजूर प्रमाण' : 'Approved quantity' ?></span>
                        <span class="farmer-fact-value"><?= h($row['confirmed_qty'] ?? '—') ?> <?= h($row['unit']) ?></span>
                    </div>
                    <div class="farmer-fact">
                        <span class="farmer-fact-label"><?= $language === 'mr' ? 'मिळाले' : 'Received' ?></span>
                        <span class="farmer-fact-value"><?= h($row['received_qty'] ?? '—') ?> <?= h($row['unit']) ?></span>
                    </div>
                </div>
                <?php if ($row['quality']): ?><p><?= $language === 'mr' ? 'गुणवत्ता' : 'Quality' ?>: <?= h($row['quality']) ?></p><?php endif; ?>
                <?php if ($row['payment_status']): ?>
                    <p class="farmer-status<?= $row['payment_status'] === 'pending' ? ' status-pending' : '' ?>"><?= $row['payment_status'] === 'paid' ? ($language === 'mr' ? 'भरले' : 'Paid') : ($language === 'mr' ? 'प्रलंबित' : 'Pending') ?> · ₹<?= h(number_format((float) $row['amount'], 2)) ?></p>
                    <?php if ($row['paid_at']): ?><p><?= h(date('d M Y', strtotime($row['paid_at']))) ?> · <?= h($row['reference'] ?? '') ?></p><?php endif; ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php farmer_page_end(); ?>
