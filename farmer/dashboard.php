<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        farmer_post_csrf();
        $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
        $action = (string) ($_POST['response'] ?? '');
        if (!$itemId || !in_array($action, ['confirmed', 'reduced', 'declined'], true)) {
            throw new InvalidArgumentException('अवैध विनंती.');
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT i.id, i.requested_qty, i.rate, r.cutoff_at
             FROM farmer_portal_request_items i
             JOIN farmer_portal_requests r ON r.id = i.request_id
             WHERE i.id = ? AND i.farmer_id = ? FOR UPDATE"
        );
        $stmt->execute([(int) $itemId, $farmerId]);
        $item = $stmt->fetch();
        if (!$item || strtotime($item['cutoff_at']) <= time()) {
            throw new RuntimeException('उत्तर देण्याची वेळ संपली आहे.');
        }

        $quantity = (float) $item['requested_qty'];
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($action === 'reduced') {
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($quantity === false || $quantity <= 0 || $quantity >= (float) $item['requested_qty'] || abs(round($quantity, 3) - $quantity) > 0.0000001) {
                throw new InvalidArgumentException('कमी प्रमाण मूळ मागणीपेक्षा जास्त शून्य आणि कमी असावे.');
            }
        } elseif ($action === 'declined') {
            $quantity = 0;
            $reason = substr($reason, 0, 500);
        } else {
            $reason = '';
        }
        $stmt = $pdo->prepare(
            'UPDATE farmer_portal_request_items
             SET response_status = ?, confirmed_qty = ?, decline_reason = ?, responded_at = NOW()
             WHERE id = ? AND farmer_id = ?'
        );
        $stmt->execute([$action, $quantity, $reason !== '' ? $reason : null, (int) $itemId, $farmerId]);
        $payment = $pdo->prepare(
            "INSERT INTO farmer_portal_payments (request_item_id, amount)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE amount = IF(status = 'pending', VALUES(amount), amount)"
        );
        $payment->execute([(int) $itemId, round($quantity * (float) $item['rate'], 2)]);
        $pdo->commit();
        $_SESSION['farmer_notice'] = $language === 'mr' ? 'तुमचे उत्तर नोंदवले आहे.' : 'Your response has been saved.';
        header('Location: ' . farmer_url('dashboard.php'), true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception instanceof PDOException
            ? ($language === 'mr' ? 'उत्तर जतन करता आले नाही. पुन्हा प्रयत्न करा.' : 'Could not save your response. Try again.')
            : $exception->getMessage();
        http_response_code($exception instanceof InvalidArgumentException ? 400 : 409);
    }
}

$stmt = $pdo->prepare(
    "SELECT i.id AS item_id, i.requested_qty, i.rate, i.response_status, i.confirmed_qty,
            i.decline_reason, r.request_date, r.cutoff_at, r.pickup_at, r.pickup_location,
            p.name_mr, p.name_en, p.unit, d.received_qty, d.quality, d.reason AS delivery_reason,
            pay.status AS payment_status, pay.amount AS payment_amount, pay.paid_at, pay.reference
     FROM farmer_portal_request_items i
     JOIN farmer_portal_requests r ON r.id = i.request_id
     JOIN farmer_portal_products p ON p.id = i.product_id
     LEFT JOIN farmer_portal_deliveries d ON d.request_item_id = i.id
     LEFT JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     WHERE i.farmer_id = ? AND r.request_date >= CURDATE()
     ORDER BY r.request_date, i.id"
);
$stmt->execute([$farmerId]);
$requests = $stmt->fetchAll();
$flash = $_SESSION['farmer_notice'] ?? '';
unset($_SESSION['farmer_notice']);
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'उद्याची मागणी' : "Tomorrow's requirement");
?>
<?php if ($flash): ?><div class="farmer-notice" role="status"><?= h($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="farmer-notice farmer-error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if (!$requests): ?>
    <section class="farmer-panel">
        <p><?= $language === 'mr' ? 'सध्या तुमच्यासाठी नवीन मागणी नाही.' : 'There are no new requests for you right now.' ?></p>
    </section>
<?php else: ?>
    <div class="farmer-grid">
    <?php foreach ($requests as $request):
        $editable = strtotime($request['cutoff_at']) > time();
        $statusLabels = [
            'pending' => $language === 'mr' ? 'उत्तर द्यायचे आहे' : 'Waiting for your response',
            'confirmed' => $language === 'mr' ? 'पुष्टी केली' : 'Confirmed',
            'reduced' => $language === 'mr' ? 'कमी प्रमाण पुष्टी केले' : 'Reduced quantity confirmed',
            'declined' => $language === 'mr' ? 'पुरवठा शक्य नाही' : 'Cannot supply',
        ];
    ?>
        <article class="farmer-card">
            <h2><?= h(farmer_product_name($request)) ?></h2>
            <p><strong><?= $language === 'mr' ? 'मागणी' : 'Requested' ?>:</strong> <?= h($request['requested_qty']) ?> <?= h($request['unit']) ?></p>
            <p><strong><?= $language === 'mr' ? 'दर' : 'Rate' ?>:</strong> ₹<?= h(number_format((float) $request['rate'], 2)) ?>/<?= h($request['unit']) ?></p>
            <p><strong><?= $language === 'mr' ? 'पिकअप' : 'Pickup' ?>:</strong> <?= h(date('d M, g:i a', strtotime($request['pickup_at']))) ?></p>
            <p><strong><?= $language === 'mr' ? 'ठिकाण' : 'Location' ?>:</strong> <?= h($request['pickup_location']) ?></p>
            <p class="farmer-countdown" data-deadline="<?= h(date(DATE_ATOM, strtotime($request['cutoff_at']))) ?>">
                <?= $language === 'mr' ? 'उत्तराची अंतिम वेळ' : 'Response deadline' ?>:
                <?= h(date('d M, g:i a', strtotime($request['cutoff_at']))) ?>
            </p>
            <p class="farmer-status"><?= h($statusLabels[$request['response_status']]) ?></p>
            <?php if ($request['confirmed_qty'] !== null): ?>
                <p><strong><?= $language === 'mr' ? 'तुमची पुष्टी' : 'Your confirmed quantity' ?>:</strong> <?= h($request['confirmed_qty']) ?> <?= h($request['unit']) ?></p>
            <?php endif; ?>
            <?php if ($editable): ?>
                <div class="farmer-actions">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="item_id" value="<?= h($request['item_id']) ?>">
                        <input type="hidden" name="response" value="confirmed">
                        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'पुष्टी करा' : 'Confirm' ?></button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="item_id" value="<?= h($request['item_id']) ?>">
                        <label class="sr-only" for="qty<?= h($request['item_id']) ?>"><?= $language === 'mr' ? 'प्रमाण' : 'Quantity' ?></label>
                        <input id="qty<?= h($request['item_id']) ?>" name="quantity" type="number" min="0.001" max="<?= h($request['requested_qty']) ?>" step="0.001" placeholder="<?= $language === 'mr' ? 'कमी प्रमाण' : 'Reduced quantity' ?>" aria-label="<?= $language === 'mr' ? 'कमी प्रमाण' : 'Reduced quantity' ?>" required>
                        <input type="hidden" name="response" value="reduced">
                        <button class="btn btn-secondary" type="submit"><?= $language === 'mr' ? 'कमी प्रमाण' : 'Reduce' ?></button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="item_id" value="<?= h($request['item_id']) ?>">
                        <input type="hidden" name="response" value="declined">
                        <input name="reason" type="text" maxlength="500" placeholder="<?= $language === 'mr' ? 'कारण (ऐच्छिक)' : 'Reason (optional)' ?>" aria-label="<?= $language === 'mr' ? 'कारण (ऐच्छिक)' : 'Reason (optional)' ?>">
                        <button class="btn btn-secondary" type="submit"><?= $language === 'mr' ? 'पुरवठा शक्य नाही' : 'Cannot supply' ?></button>
                    </form>
                </div>
            <?php else: ?>
                <p><?= $language === 'mr' ? 'उत्तर देण्याची वेळ संपली आहे.' : 'The response deadline has passed.' ?></p>
            <?php endif; ?>
            <?php if ($request['received_qty'] !== null): ?>
                <hr>
                <p><strong><?= $language === 'mr' ? 'मिळालेले प्रमाण' : 'Received quantity' ?>:</strong> <?= h($request['received_qty']) ?> <?= h($request['unit']) ?></p>
                <p><strong><?= $language === 'mr' ? 'गुणवत्ता' : 'Quality' ?>:</strong> <?= h($request['quality']) ?></p>
                <?php if ($request['delivery_reason']): ?><p><?= h($request['delivery_reason']) ?></p><?php endif; ?>
            <?php endif; ?>
            <?php if ($request['payment_status']): ?>
                <p><strong><?= $language === 'mr' ? 'पेमेंट' : 'Payment' ?>:</strong>
                    <?= $request['payment_status'] === 'paid' ? ($language === 'mr' ? 'भरले' : 'Paid') : ($language === 'mr' ? 'प्रलंबित' : 'Pending') ?>
                    — ₹<?= h(number_format((float) $request['payment_amount'], 2)) ?>
                </p>
                <?php if ($request['paid_at']): ?><p><?= h(date('d M Y', strtotime($request['paid_at']))) ?> · <?= h($request['reference'] ?? '') ?></p><?php endif; ?>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
<script>
document.querySelectorAll('.farmer-countdown').forEach(function (element) {
    const deadline = new Date(element.dataset.deadline).getTime();
    const prefix = element.textContent.split(':')[0] + ': ';
    const updateCountdown = function () {
        const remaining = deadline - Date.now();
        if (remaining <= 0) {
            element.textContent = prefix + <?= json_encode($language === 'mr' ? 'वेळ संपली' : 'Time expired') ?>;
            return;
        }
        const hours = Math.floor(remaining / 3600000);
        const minutes = Math.floor((remaining % 3600000) / 60000);
        element.textContent = prefix + hours + 'h ' + minutes + 'm';
    };
    updateCountdown();
    setInterval(updateCountdown, 60000);
});
</script>
<?php farmer_page_end(); ?>
