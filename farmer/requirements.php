<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$error = '';
$flash = $_SESSION['farmer_notice'] ?? '';
unset($_SESSION['farmer_notice']);
$newPhotoPath = null;
$oldPhotoPath = null;
$uploadDirectory = dirname(__DIR__, 2) . '/farmer_portal_private_uploads';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        farmer_post_csrf();
        $requirementId = filter_var($_POST['requirement_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
        if (!$requirementId || $quantity === false || $quantity <= 0 || $quantity > 9999999.999 || abs(round($quantity, 3) - $quantity) > 0.0000001) {
            throw new InvalidArgumentException($language === 'mr' ? 'योग्य प्रमाण भरा.' : 'Enter a valid quantity.');
        }

        $file = $_FILES['photo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException($language === 'mr' ? 'कृपया ५ MB पेक्षा कमी आकाराचा फोटो जोडा.' : 'Choose a photo smaller than 5 MB.');
        }
        $imageInfo = getimagesize($file['tmp_name']);
        $mime = $imageInfo['mime'] ?? '';
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$imageInfo || !isset($extensions[$mime])) {
            throw new InvalidArgumentException($language === 'mr' ? 'फक्त JPG, PNG किंवा WebP फोटो वापरा.' : 'Upload a JPG, PNG, or WebP photo.');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT r.id, r.required_qty
             FROM farmer_portal_requirements r
             JOIN farmer_portal_products p ON p.id = r.product_id AND p.active = 1
            JOIN vegetables v ON v.id = p.vegetable_id AND v.is_active = 1
             JOIN farmer_portal_farmer_products fp ON fp.product_id = p.id AND fp.farmer_id = ?
             WHERE r.id = ? AND r.status = 'open' AND r.request_date >= CURDATE() AND r.cutoff_at > NOW()
             FOR UPDATE"
        );
        $stmt->execute([$farmerId, (int) $requirementId]);
        $requirement = $stmt->fetch();
        if (!$requirement) {
            throw new RuntimeException($language === 'mr' ? 'ही गरज आता उपलब्ध नाही.' : 'This requirement is no longer available.');
        }
        if ($quantity > (float) $requirement['required_qty']) {
            throw new InvalidArgumentException($language === 'mr' ? 'ऑफरचे प्रमाण आवश्यक प्रमाणापेक्षा जास्त असू शकत नाही.' : 'Your offer cannot exceed the required quantity.');
        }

        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(approved_qty), 0)
             FROM farmer_portal_offers
             WHERE requirement_id = ? AND status = 'approved'"
        );
        $stmt->execute([(int) $requirementId]);
        $remaining = (float) $requirement['required_qty'] - (float) $stmt->fetchColumn();
        if ($remaining <= 0) {
            throw new RuntimeException($language === 'mr' ? 'या उत्पादनाची गरज पूर्ण झाली आहे.' : 'This product requirement has been filled.');
        }

        $stmt = $pdo->prepare(
            'SELECT id, status, photo_path
             FROM farmer_portal_offers
             WHERE requirement_id = ? AND farmer_id = ?
             FOR UPDATE'
        );
        $stmt->execute([(int) $requirementId, $farmerId]);
        $existingOffer = $stmt->fetch();
        if ($existingOffer && $existingOffer['status'] !== 'pending') {
            throw new RuntimeException($language === 'mr' ? 'या गरजेसाठी तुमचे उत्तर आधीच निश्चित झाले आहे.' : 'Your offer for this requirement has already been decided.');
        }

        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
            throw new RuntimeException('Photo storage could not be created.');
        }
        if (!chmod($uploadDirectory, 0700)) {
            throw new RuntimeException('Photo storage permissions could not be restricted.');
        }
        $newPhotoPath = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $destination = $uploadDirectory . '/' . $newPhotoPath;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            $newPhotoPath = null;
            throw new RuntimeException('Photo could not be saved.');
        }
        if (!chmod($destination, 0600)) {
            unlink($destination);
            $newPhotoPath = null;
            throw new RuntimeException('Photo permissions could not be restricted.');
        }

        if ($existingOffer) {
            $oldPhotoPath = (string) $existingOffer['photo_path'];
            $stmt = $pdo->prepare(
                'UPDATE farmer_portal_offers
                 SET offered_qty = ?, photo_path = ?, submitted_at = NOW()
                 WHERE id = ? AND status = \'pending\''
            );
            $stmt->execute([$quantity, $newPhotoPath, (int) $existingOffer['id']]);
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO farmer_portal_offers (requirement_id, farmer_id, offered_qty, photo_path)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([(int) $requirementId, $farmerId, $quantity, $newPhotoPath]);
        }
        $pdo->commit();
        if ($oldPhotoPath !== null && basename($oldPhotoPath) === $oldPhotoPath) {
            $oldPhotoFile = $uploadDirectory . '/' . $oldPhotoPath;
            if (is_file($oldPhotoFile) && !unlink($oldPhotoFile)) {
                error_log('Could not remove replaced farmer offer photo: ' . $oldPhotoFile);
            }
        }
        $_SESSION['farmer_notice'] = $language === 'mr' ? 'तुमची ऑफर आणि फोटो पाठवला आहे. प्रशासनाच्या मंजुरीनंतरच ऑर्डर दिसेल.' : 'Your offer and photo were sent. The order appears only after admin approval.';
        header('Location: ' . farmer_url('requirements.php'), true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($newPhotoPath !== null && is_file($uploadDirectory . '/' . $newPhotoPath)) {
            unlink($uploadDirectory . '/' . $newPhotoPath);
        }
        error_log('Farmer portal offer failed: ' . $exception->getMessage());
        $error = $exception instanceof PDOException
            ? ($language === 'mr' ? 'ऑफर पाठवता आली नाही. पुन्हा प्रयत्न करा.' : 'Could not submit the offer. Please try again.')
            : $exception->getMessage();
        http_response_code($exception instanceof InvalidArgumentException ? 400 : 409);
    }
}

$stmt = $pdo->prepare(
    "SELECT r.id AS requirement_id, r.request_date, r.required_qty, r.rate, r.cutoff_at, r.pickup_at,
            r.pickup_location, r.status AS requirement_status, p.name_mr, p.name_en, p.unit,
            o.id AS offer_id, o.offered_qty, o.status AS offer_status, o.approved_qty, o.admin_note
     FROM farmer_portal_requirements r
     JOIN farmer_portal_products p ON p.id = r.product_id
    LEFT JOIN vegetables v ON v.id = p.vegetable_id
     JOIN farmer_portal_farmer_products fp ON fp.product_id = p.id AND fp.farmer_id = ?
     LEFT JOIN farmer_portal_offers o ON o.requirement_id = r.id AND o.farmer_id = ?
     WHERE r.request_date >= CURDATE()
      AND ((r.status = 'open' AND p.active = 1 AND v.is_active = 1) OR o.id IS NOT NULL)
     ORDER BY r.request_date, p.name_en"
);
$stmt->execute([$farmerId, $farmerId]);
$requirements = $stmt->fetchAll();

require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'उद्याची गरज' : 'Product requirements');
?>
<section class="farmer-hero">
    <div class="farmer-hero-copy">
        <p class="farmer-eyebrow"><?= $language === 'mr' ? 'मायव्हेजबास्केट शेतकरी पोर्टल' : 'MYVEGBASKET FARMER PORTAL' ?></p>
        <h2><?= $language === 'mr' ? 'तुम्ही देऊ शकणारा माल निवडा' : 'Offer what you can supply' ?></h2>
        <p><?= $language === 'mr' ? 'प्रमाण आणि मालाचा फोटो पाठवा. प्रशासनाने मंजूर केल्यावरच ऑर्डर निश्चित होईल.' : 'Send your available quantity and a photo. An order is created only after admin approval.' ?></p>
        <span class="farmer-request-count"><?= $language === 'mr' ? 'तुमच्यासाठी उपलब्ध' : 'Available to you' ?> · <?= count(array_filter($requirements, function ($row) { return $row['requirement_status'] === 'open' && empty($row['offer_id']) && strtotime($row['cutoff_at']) > time(); })) ?></span>
    </div>
    <div class="farmer-hero-art">
        <img src="<?= h(rtrim(BASE_URL, '/') . '/img/spinach.webp') ?>" alt="" width="360" height="288" fetchpriority="high">
    </div>
</section>
<?php if ($flash): ?><div class="farmer-notice" role="status"><?= h($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="farmer-notice farmer-error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if (!$requirements): ?>
    <section class="farmer-panel farmer-empty-state">
        <h2><?= $language === 'mr' ? 'सध्या तुमच्यासाठी नवीन गरज नाही' : 'No new requirements for you right now' ?></h2>
        <p><?= $language === 'mr' ? 'तुम्ही निवडलेल्या उत्पादनांची गरज तयार झाली की ती इथे दिसेल.' : 'Requirements for products you selected will appear here.' ?></p>
    </section>
<?php else: ?>
    <div class="farmer-grid">
    <?php foreach ($requirements as $requirement):
        $isOpen = $requirement['requirement_status'] === 'open';
        $canOffer = $isOpen && empty($requirement['offer_id']) && strtotime($requirement['cutoff_at']) > time();
        $canUpdate = $isOpen && $requirement['offer_status'] === 'pending' && strtotime($requirement['cutoff_at']) > time();
        $productImage = farmer_product_image_url($requirement);
        $offerStatus = $requirement['offer_status'] ?? '';
        $statusLabels = [
            'pending' => $language === 'mr' ? 'तपासणी सुरू आहे' : 'Waiting for admin review',
            'approved' => $language === 'mr' ? 'ऑर्डर मंजूर' : 'Order approved',
            'rejected' => $language === 'mr' ? 'ऑफर निवडली नाही' : 'Offer not selected',
        ];
    ?>
        <article class="farmer-card">
            <div class="farmer-card-heading">
                <?php if ($productImage): ?>
                    <img class="farmer-product-image" src="<?= h($productImage) ?>" alt="" width="72" height="72" loading="lazy" decoding="async">
                <?php else: ?>
                    <span class="farmer-product-image-fallback" aria-hidden="true"></span>
                <?php endif; ?>
                <div>
                    <p class="farmer-eyebrow"><?= $language === 'mr' ? 'उत्पादन' : 'PRODUCT' ?></p>
                    <h2><?= h(farmer_product_name($requirement)) ?></h2>
                </div>
            </div>
            <?php if ($offerStatus !== ''): ?>
                <p class="farmer-status status-<?= h($offerStatus) ?>"><?= h($statusLabels[$offerStatus] ?? $offerStatus) ?></p>
            <?php elseif (!$isOpen): ?>
                <p class="farmer-status"><?= $language === 'mr' ? 'गरज बंद झाली आहे' : 'Requirement closed' ?></p>
            <?php endif; ?>
            <div class="farmer-facts">
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'एकूण आवश्यक प्रमाण' : 'Required quantity' ?></span>
                    <span class="farmer-fact-value"><?= h($requirement['required_qty']) ?> <?= h($requirement['unit']) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'दर' : 'Rate' ?></span>
                    <span class="farmer-fact-value">₹<?= h(number_format((float) $requirement['rate'], 2)) ?>/<?= h($requirement['unit']) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'पिकअप वेळ' : 'Pickup time' ?></span>
                    <span class="farmer-fact-value"><?= h(date('d M, g:i a', strtotime($requirement['pickup_at']))) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'पिकअप ठिकाण' : 'Pickup location' ?></span>
                    <span class="farmer-fact-value"><?= h($requirement['pickup_location']) ?></span>
                </div>
            </div>
            <?php if ($offerStatus === 'approved'): ?>
                <p><strong><?= $language === 'mr' ? 'मंजूर प्रमाण' : 'Approved quantity' ?>:</strong> <?= h($requirement['approved_qty']) ?> <?= h($requirement['unit']) ?>. <?= $language === 'mr' ? 'तुमचा निश्चित ऑर्डर "मंजूर ऑर्डर" मध्ये दिसेल.' : 'Your final order is in My orders.' ?></p>
            <?php elseif ($offerStatus === 'rejected' && $requirement['admin_note']): ?>
                <p><?= h($requirement['admin_note']) ?></p>
            <?php endif; ?>
            <?php if ($canOffer || $canUpdate): ?>
                <form method="post" enctype="multipart/form-data" class="farmer-actions farmer-offer-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="requirement_id" value="<?= (int) $requirement['requirement_id'] ?>">
                    <label class="sr-only" for="offerQty<?= (int) $requirement['requirement_id'] ?>"><?= $language === 'mr' ? 'तुम्ही देऊ शकणारे प्रमाण' : 'Quantity you can supply' ?></label>
                    <input id="offerQty<?= (int) $requirement['requirement_id'] ?>" name="quantity" type="number" min="0.001" max="<?= h($requirement['required_qty']) ?>" step="0.001" value="<?= $canUpdate ? h($requirement['offered_qty']) : '' ?>" placeholder="<?= $language === 'mr' ? 'प्रमाण' : 'Your quantity' ?>" required>
                    <label><?= $language === 'mr' ? 'मालाचा फोटो (कमाल ५ MB)' : 'Photo of your produce (max 5 MB)' ?><input name="photo" type="file" accept="image/jpeg,image/png,image/webp" required></label>
                    <button class="btn btn-primary farmer-action-confirm" type="submit"><?= $canUpdate ? ($language === 'mr' ? 'ऑफर अद्ययावत करा' : 'Update offer') : ($language === 'mr' ? 'फोटोसह ऑफर पाठवा' : 'Send offer with photo') ?></button>
                </form>
                <p class="farmer-countdown"
                   data-deadline="<?= h(date(DATE_ATOM, strtotime($requirement['cutoff_at']))) ?>"
                   data-label="<?= h($language === 'mr' ? 'ऑफरची अंतिम वेळ' : 'Offer deadline') ?>"
                   data-expired="<?= h($language === 'mr' ? 'वेळ संपली' : 'Time expired') ?>">
                    <?= $language === 'mr' ? 'ऑफरची अंतिम वेळ' : 'Offer deadline' ?>: <?= h(date('d M, g:i a', strtotime($requirement['cutoff_at']))) ?>
                </p>
            <?php elseif ($offerStatus === 'pending'): ?>
                <p><?= $language === 'mr' ? 'तुमची ऑफर पाठवली आहे. प्रशासनाच्या निर्णयाची प्रतीक्षा करा.' : 'Your offer was sent. Please wait for the admin decision.' ?></p>
            <?php elseif ($offerStatus === '' && $isOpen): ?>
                <p><?= $language === 'mr' ? 'ऑफर देण्याची वेळ संपली आहे.' : 'The offer deadline has passed.' ?></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
<script>
document.querySelectorAll('.farmer-countdown[data-deadline]').forEach(function (element) {
    const deadline = new Date(element.dataset.deadline).getTime();
    const updateCountdown = function () {
        const remaining = deadline - Date.now();
        if (remaining <= 0) {
            element.textContent = element.dataset.label + ': ' + element.dataset.expired;
            return;
        }
        const hours = Math.floor(remaining / 3600000);
        const minutes = Math.floor((remaining % 3600000) / 60000);
        element.textContent = element.dataset.label + ': ' + hours + 'h ' + minutes + 'm';
    };
    updateCountdown();
    setInterval(updateCountdown, 60000);
});
</script>
<?php farmer_page_end(); ?>
