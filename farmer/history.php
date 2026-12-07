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
     LEFT JOIN farmer_portal_deliveries d ON d.request_item_id = i.id
     LEFT JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     WHERE i.farmer_id = ? AND r.request_date BETWEEN ? AND ?
     ORDER BY r.request_date DESC, i.id DESC"
);
$stmt->execute([(int) $_SESSION['farmer_id'], $fromDate, $toDate]);
$rows = $stmt->fetchAll();
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'ऑर्डर आणि पेमेंट इतिहास' : 'Orders and payment history');
?>
<section class="farmer-panel">
    <form method="get" class="farmer-actions">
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
            <article class="farmer-card">
                <h2><?= h(farmer_product_name($row)) ?> · <?= h(date('d M Y', strtotime($row['request_date']))) ?></h2>
                <p><?= $language === 'mr' ? 'मागणी' : 'Requested' ?>: <?= h($row['requested_qty']) ?> <?= h($row['unit']) ?></p>
                <p><?= $language === 'mr' ? 'पुष्टी' : 'Confirmed' ?>: <?= h($row['confirmed_qty'] ?? '—') ?> <?= h($row['unit']) ?></p>
                <p><?= $language === 'mr' ? 'मिळाले' : 'Received' ?>: <?= h($row['received_qty'] ?? '—') ?> <?= h($row['unit']) ?></p>
                <?php if ($row['quality']): ?><p><?= $language === 'mr' ? 'गुणवत्ता' : 'Quality' ?>: <?= h($row['quality']) ?></p><?php endif; ?>
                <?php if ($row['payment_status']): ?>
                    <p><?= $row['payment_status'] === 'paid' ? ($language === 'mr' ? 'भरले' : 'Paid') : ($language === 'mr' ? 'प्रलंबित' : 'Pending') ?>: ₹<?= h(number_format((float) $row['amount'], 2)) ?></p>
                    <?php if ($row['paid_at']): ?><p><?= h(date('d M Y', strtotime($row['paid_at']))) ?> · <?= h($row['reference'] ?? '') ?></p><?php endif; ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php farmer_page_end(); ?>
