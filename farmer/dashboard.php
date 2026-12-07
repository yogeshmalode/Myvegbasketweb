<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$stmt = $pdo->prepare(
    "SELECT i.id AS item_id, i.requested_qty, i.rate, i.confirmed_qty, i.response_status,
            r.request_date, r.pickup_at, r.pickup_location,
            p.name_mr, p.name_en, p.unit, d.received_qty, d.quality, d.reason AS delivery_reason,
            pay.status AS payment_status, pay.amount AS payment_amount, pay.paid_at, pay.reference
     FROM farmer_portal_request_items i
     JOIN farmer_portal_requests r ON r.id = i.request_id
     JOIN farmer_portal_products p ON p.id = i.product_id
     JOIN farmer_portal_offers approved_offer ON approved_offer.request_item_id = i.id AND approved_offer.status = 'approved'
     LEFT JOIN farmer_portal_deliveries d ON d.request_item_id = i.id
     LEFT JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     WHERE i.farmer_id = ? AND i.response_status IN ('confirmed', 'reduced')
     ORDER BY r.request_date DESC, i.id DESC"
);
$stmt->execute([$farmerId]);
$orders = $stmt->fetchAll();
$flash = $_SESSION['farmer_notice'] ?? '';
unset($_SESSION['farmer_notice']);
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'माझे मंजूर ऑर्डर' : 'My approved orders');
?>
<section class="farmer-hero">
    <div class="farmer-hero-copy">
        <p class="farmer-eyebrow"><?= $language === 'mr' ? 'मायव्हेजबास्केट शेतकरी पोर्टल' : 'MYVEGBASKET FARMER PORTAL' ?></p>
        <h2><?= $language === 'mr' ? 'तुमचे निश्चित ऑर्डर' : 'Your confirmed orders' ?></h2>
        <p><?= $language === 'mr' ? 'फक्त प्रशासनाने मंजूर केलेल्या ऑफरचे ऑर्डर इथे दिसतात.' : 'Only offers approved by the admin become orders here.' ?></p>
        <span class="farmer-request-count"><?= $language === 'mr' ? 'मंजूर ऑर्डर' : 'Approved orders' ?> · <?= count($orders) ?></span>
    </div>
    <div class="farmer-hero-art">
        <img src="<?= h(rtrim(BASE_URL, '/') . '/img/spinach.webp') ?>" alt="" width="360" height="288" fetchpriority="high">
    </div>
</section>
<?php if ($flash): ?><div class="farmer-notice" role="status"><?= h($flash) ?></div><?php endif; ?>
<?php if (!$orders): ?>
    <section class="farmer-panel farmer-empty-state">
        <h2><?= $language === 'mr' ? 'अजून मंजूर ऑर्डर नाही' : 'No approved orders yet' ?></h2>
        <p><?= $language === 'mr' ? 'उद्याची गरज पाहून तुमची ऑफर पाठवा. प्रशासनाने मंजूर केल्यावरच ती इथे दिसेल.' : 'View the requirements and send an offer. It appears here only after admin approval.' ?></p>
        <a class="btn btn-primary" href="<?= h(farmer_url('requirements.php')) ?>"><?= $language === 'mr' ? 'उद्याची गरज पहा' : 'View requirements' ?></a>
    </section>
<?php else: ?>
    <div class="farmer-grid">
    <?php foreach ($orders as $order):
        $productImage = farmer_product_image_url($order);
    ?>
        <article class="farmer-card">
            <div class="farmer-card-heading">
                <?php if ($productImage): ?>
                    <img class="farmer-product-image" src="<?= h($productImage) ?>" alt="" width="72" height="72" loading="lazy" decoding="async">
                <?php else: ?>
                    <span class="farmer-product-image-fallback" aria-hidden="true"></span>
                <?php endif; ?>
                <div>
                    <p class="farmer-eyebrow"><?= $language === 'mr' ? 'प्रशासनाने मंजूर केलेला ऑर्डर' : 'ADMIN-APPROVED ORDER' ?></p>
                    <h2><?= h(farmer_product_name($order)) ?></h2>
                </div>
            </div>
            <p class="farmer-status status-confirmed"><?= $language === 'mr' ? 'मंजूर' : 'Approved' ?></p>
            <div class="farmer-facts">
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'ऑर्डर प्रमाण' : 'Order quantity' ?></span>
                    <span class="farmer-fact-value"><?= h($order['confirmed_qty']) ?> <?= h($order['unit']) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'दर' : 'Rate' ?></span>
                    <span class="farmer-fact-value">₹<?= h(number_format((float) $order['rate'], 2)) ?>/<?= h($order['unit']) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'पिकअप वेळ' : 'Pickup time' ?></span>
                    <span class="farmer-fact-value"><?= h(date('d M, g:i a', strtotime($order['pickup_at']))) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'पिकअप ठिकाण' : 'Pickup location' ?></span>
                    <span class="farmer-fact-value"><?= h($order['pickup_location']) ?></span>
                </div>
            </div>
            <?php if ($order['received_qty'] !== null): ?>
                <hr>
                <p><strong><?= $language === 'mr' ? 'मिळालेले प्रमाण' : 'Received quantity' ?>:</strong> <?= h($order['received_qty']) ?> <?= h($order['unit']) ?></p>
                <p><strong><?= $language === 'mr' ? 'गुणवत्ता' : 'Quality' ?>:</strong> <?= h($order['quality']) ?></p>
                <?php if ($order['delivery_reason']): ?><p><?= h($order['delivery_reason']) ?></p><?php endif; ?>
            <?php endif; ?>
            <?php if ($order['payment_status']): ?>
                <p><strong><?= $language === 'mr' ? 'पेमेंट' : 'Payment' ?>:</strong>
                    <?= $order['payment_status'] === 'paid' ? ($language === 'mr' ? 'भरले' : 'Paid') : ($language === 'mr' ? 'प्रलंबित' : 'Pending') ?>
                    — ₹<?= h(number_format((float) $order['payment_amount'], 2)) ?>
                </p>
                <?php if ($order['paid_at']): ?><p><?= h(date('d M Y', strtotime($order['paid_at']))) ?> · <?= h($order['reference'] ?? '') ?></p><?php endif; ?>
                <a class="btn btn-secondary" href="<?= h(farmer_url('bill.php?item_id=' . (int) $order['item_id'])) ?>"><?= $language === 'mr' ? 'बिल पहा / प्रिंट करा' : 'View / print bill' ?></a>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php farmer_page_end(); ?>
