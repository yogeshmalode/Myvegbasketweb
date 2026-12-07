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
        $action = (string) ($_POST['action'] ?? '');
        $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT);
        $price = null;
        if (in_array($action, ['submit_offer', 'farmer_initial_price', 'farmer_counter_price'], true)) {
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($price === false || $price <= 0 || $price > 99999999.99 || abs(round($price, 2) - $price) > 0.0000001) {
                throw new InvalidArgumentException($language === 'mr' ? 'योग्य प्रति-युनिट दर भरा.' : 'Enter a valid price per unit.');
            }
        }

        if ($action === 'submit_offer') {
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
            $stmt = $pdo->prepare('SELECT id FROM farmer_portal_offers WHERE requirement_id = ? AND farmer_id = ? FOR UPDATE');
            $stmt->execute([(int) $requirementId, $farmerId]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException($language === 'mr' ? 'या गरजेसाठी तुमची ऑफर आधीच पाठवली आहे.' : 'You have already submitted an offer for this requirement.');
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

            $pdo->prepare(
                "INSERT INTO farmer_portal_offers (requirement_id, farmer_id, offered_qty, photo_path, status, price_status)
                 VALUES (?, ?, ?, ?, 'pending', 'awaiting_admin')"
            )->execute([(int) $requirementId, $farmerId, $quantity, $newPhotoPath]);
            $offerId = (int) $pdo->lastInsertId();
            $pdo->prepare(
                "INSERT INTO farmer_portal_price_messages (offer_id, sender_role, sender_id, message_type, price)
                 VALUES (?, 'farmer', ?, 'proposal', ?)"
            )->execute([$offerId, $farmerId, $price]);
            $pdo->commit();
            $_SESSION['farmer_notice'] = $language === 'mr' ? 'तुमची ऑफर आणि दर पाठवला आहे. Admin च्या उत्तराची प्रतीक्षा करा.' : 'Your offer and price were sent. Please wait for the admin response.';
            header('Location: ' . farmer_url('requirements.php'), true, 303);
            exit;
        }

        if (!$offerId || !in_array($action, ['farmer_initial_price', 'farmer_counter_price', 'farmer_accept_price'], true)) {
            throw new InvalidArgumentException($language === 'mr' ? 'अवैध विनंती.' : 'Invalid request.');
        }
        $stmt = $pdo->prepare('SELECT requirement_id FROM farmer_portal_offers WHERE id = ? AND farmer_id = ?');
        $stmt->execute([(int) $offerId, $farmerId]);
        $requirementId = $stmt->fetchColumn();
        if (!$requirementId) {
            throw new RuntimeException($language === 'mr' ? 'ऑफर सापडली नाही.' : 'Offer not found.');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT r.id, r.cutoff_at
             FROM farmer_portal_requirements r
             JOIN farmer_portal_products p ON p.id = r.product_id AND p.active = 1
             JOIN vegetables v ON v.id = p.vegetable_id AND v.is_active = 1
             JOIN farmer_portal_farmer_products fp ON fp.product_id = p.id AND fp.farmer_id = ?
             WHERE r.id = ? AND r.status = 'open' AND r.request_date >= CURDATE() AND r.cutoff_at > NOW()
             FOR UPDATE"
        );
        $stmt->execute([$farmerId, (int) $requirementId]);
        $requirement = $stmt->fetch();
        $stmt = $pdo->prepare(
            "SELECT id, status, price_status
             FROM farmer_portal_offers
             WHERE id = ? AND requirement_id = ? AND farmer_id = ?
             FOR UPDATE"
        );
        $stmt->execute([(int) $offerId, (int) $requirementId, $farmerId]);
        $offer = $stmt->fetch();
        if (!$requirement || !$offer || $offer['status'] !== 'pending') {
            throw new RuntimeException($language === 'mr' ? 'ही ऑफर आता बदलता येत नाही.' : 'This offer can no longer be changed.');
        }

        $stmt = $pdo->prepare(
            "SELECT sender_role, price
             FROM farmer_portal_price_messages
             WHERE offer_id = ? AND message_type = 'proposal'
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([(int) $offerId]);
        $lastProposal = $stmt->fetch();

        if ($action === 'farmer_initial_price') {
            if ($offer['price_status'] !== 'awaiting_admin' || $lastProposal) {
                throw new RuntimeException($language === 'mr' ? 'या ऑफरसाठी दर आधीच पाठवला आहे.' : 'A price has already been submitted for this offer.');
            }
            $pdo->prepare(
                "INSERT INTO farmer_portal_price_messages (offer_id, sender_role, sender_id, message_type, price)
                 VALUES (?, 'farmer', ?, 'proposal', ?)"
            )->execute([(int) $offerId, $farmerId, $price]);
        } elseif ($action === 'farmer_counter_price') {
            if ($offer['price_status'] !== 'awaiting_farmer' || !$lastProposal || $lastProposal['sender_role'] !== 'admin') {
                throw new RuntimeException($language === 'mr' ? 'Admin चा नवीन दर उपलब्ध नाही.' : 'There is no new admin price to respond to.');
            }
            $pdo->prepare(
                "INSERT INTO farmer_portal_price_messages (offer_id, sender_role, sender_id, message_type, price)
                 VALUES (?, 'farmer', ?, 'proposal', ?)"
            )->execute([(int) $offerId, $farmerId, $price]);
            $pdo->prepare("UPDATE farmer_portal_offers SET price_status = 'awaiting_admin' WHERE id = ?")->execute([(int) $offerId]);
        } else {
            if ($offer['price_status'] !== 'awaiting_farmer' || !$lastProposal || $lastProposal['sender_role'] !== 'admin') {
                throw new RuntimeException($language === 'mr' ? 'Admin चा नवीन दर उपलब्ध नाही.' : 'There is no new admin price to accept.');
            }
            $agreedPrice = (float) $lastProposal['price'];
            $pdo->prepare(
                "INSERT INTO farmer_portal_price_messages (offer_id, sender_role, sender_id, message_type, price)
                 VALUES (?, 'farmer', ?, 'accepted', ?)"
            )->execute([(int) $offerId, $farmerId, $agreedPrice]);
            $pdo->prepare("UPDATE farmer_portal_offers SET price_status = 'agreed', final_rate = ? WHERE id = ?")->execute([$agreedPrice, (int) $offerId]);
        }

        $pdo->commit();
        $_SESSION['farmer_notice'] = $action === 'farmer_accept_price'
            ? ($language === 'mr' ? 'दर मान्य केला. आता Admin अंतिम प्रमाण निश्चित करेल.' : 'Price accepted. The admin will now confirm the final quantity.')
            : ($language === 'mr' ? 'तुमचा दर पाठवला आहे.' : 'Your price was sent.');
        header('Location: ' . farmer_url('requirements.php'), true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($newPhotoPath !== null && is_file($uploadDirectory . '/' . $newPhotoPath)) {
            unlink($uploadDirectory . '/' . $newPhotoPath);
        }
        error_log('Farmer portal price negotiation failed: ' . $exception->getMessage());
        $error = $exception instanceof PDOException
            ? ($language === 'mr' ? 'ऑफर पाठवता आली नाही. पुन्हा प्रयत्न करा.' : 'Could not submit the offer. Please try again.')
            : $exception->getMessage();
        http_response_code($exception instanceof InvalidArgumentException ? 400 : 409);
    }
}

$stmt = $pdo->prepare(
    "SELECT r.id AS requirement_id, r.request_date, r.required_qty, r.cutoff_at, r.pickup_at,
            r.pickup_location, r.status AS requirement_status, p.name_mr, p.name_en, p.unit,
            o.id AS offer_id, o.offered_qty, o.status AS offer_status, o.price_status, o.final_rate,
            o.approved_qty, o.admin_note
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

$stmt = $pdo->prepare(
    "SELECT m.offer_id, m.sender_role, m.message_type, m.price, m.created_at
     FROM farmer_portal_price_messages m
     JOIN farmer_portal_offers o ON o.id = m.offer_id
     JOIN farmer_portal_requirements r ON r.id = o.requirement_id
     WHERE o.farmer_id = ? AND r.request_date >= CURDATE()
     ORDER BY m.id"
);
$stmt->execute([$farmerId]);
$priceMessagesByOffer = [];
foreach ($stmt->fetchAll() as $message) {
    $priceMessagesByOffer[(int) $message['offer_id']][] = $message;
}

require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'उद्याची गरज' : 'Product requirements');
?>
<section class="farmer-hero">
    <div class="farmer-hero-copy">
        <p class="farmer-eyebrow"><?= $language === 'mr' ? 'मायव्हेजबास्केट शेतकरी पोर्टल' : 'MYVEGBASKET FARMER PORTAL' ?></p>
        <h2><?= $language === 'mr' ? 'तुम्ही देऊ शकणारा माल निवडा' : 'Offer what you can supply' ?></h2>
        <p><?= $language === 'mr' ? 'तुमचा दर सांगा. Admin सोबत दर ठरल्यानंतरच अंतिम प्रमाण आणि bill निश्चित होईल.' : 'Tell us your price. Final quantity and bill are confirmed only after agreeing with the admin.' ?></p>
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
        $hasOffer = !empty($requirement['offer_id']);
        $canOffer = $isOpen && !$hasOffer && strtotime($requirement['cutoff_at']) > time();
        $offerPending = $hasOffer && $requirement['offer_status'] === 'pending';
        $canRespond = $offerPending && strtotime($requirement['cutoff_at']) > time();
        $offerIdForMessages = (int) ($requirement['offer_id'] ?? 0);
        $priceMessages = $priceMessagesByOffer[$offerIdForMessages] ?? [];
        $hasPriceProposal = count(array_filter($priceMessages, function ($message) { return $message['message_type'] === 'proposal'; })) > 0;
        $productImage = farmer_product_image_url($requirement);
        $priceStatusLabels = [
            'awaiting_admin' => $language === 'mr' ? 'तुमचा दर Admin कडे पाठवला आहे' : 'Price sent; waiting for admin',
            'awaiting_farmer' => $language === 'mr' ? 'Admin ने counter-price दिला आहे' : 'Admin sent a counter-price',
            'agreed' => $language === 'mr' ? 'दर मान्य; अंतिम प्रमाण Admin ठरवेल' : 'Price agreed; admin to confirm quantity',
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
            <?php if ($offerPending): ?>
                <p class="farmer-status status-<?= h($requirement['price_status']) ?>"><?= h($priceStatusLabels[$requirement['price_status']] ?? $requirement['price_status']) ?></p>
            <?php elseif ($requirement['offer_status'] === 'approved'): ?>
                <p class="farmer-status"><?= $language === 'mr' ? 'ऑर्डर मंजूर' : 'Order approved' ?></p>
            <?php elseif ($requirement['offer_status'] === 'rejected'): ?>
                <p class="farmer-status status-rejected"><?= $language === 'mr' ? 'ऑफर नाकारली' : 'Offer declined' ?></p>
            <?php elseif (!$isOpen): ?>
                <p class="farmer-status"><?= $language === 'mr' ? 'गरज बंद झाली आहे' : 'Requirement closed' ?></p>
            <?php endif; ?>
            <div class="farmer-facts">
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'एकूण आवश्यक प्रमाण' : 'Required quantity' ?></span>
                    <span class="farmer-fact-value"><?= h($requirement['required_qty']) ?> <?= h($requirement['unit']) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'पिकअप वेळ' : 'Pickup time' ?></span>
                    <span class="farmer-fact-value"><?= h(date('d M, g:i a', strtotime($requirement['pickup_at']))) ?></span>
                </div>
                <div class="farmer-fact">
                    <span class="farmer-fact-label"><?= $language === 'mr' ? 'पिकअप ठिकाण' : 'Pickup location' ?></span>
                    <span class="farmer-fact-value"><?= h($requirement['pickup_location']) ?></span>
                </div>
                <?php if ($hasOffer): ?>
                    <div class="farmer-fact">
                        <span class="farmer-fact-label"><?= $language === 'mr' ? 'तुमची ऑफर' : 'Your quantity offer' ?></span>
                        <span class="farmer-fact-value"><?= h($requirement['offered_qty']) ?> <?= h($requirement['unit']) ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($priceMessages): ?>
                <div class="farmer-price-thread" aria-label="<?= $language === 'mr' ? 'दराची चर्चा' : 'Price negotiation' ?>">
                    <h3><?= $language === 'mr' ? 'दराची चर्चा' : 'Price negotiation' ?></h3>
                    <?php foreach ($priceMessages as $message): ?>
                        <p>
                            <strong><?= $message['message_type'] === 'accepted'
                                ? ($language === 'mr' ? (($message['sender_role'] === 'farmer' ? 'तुम्ही दर मान्य केला' : 'Admin ने दर मान्य केला')) : (($message['sender_role'] === 'farmer' ? 'You accepted' : 'Admin accepted')))
                                : ($message['sender_role'] === 'farmer' ? ($language === 'mr' ? 'तुमचा दर' : 'Your price') : ($language === 'mr' ? 'Admin चा counter-price' : 'Admin counter-price')) ?>:</strong>
                            ₹<?= h(number_format((float) $message['price'], 2)) ?>/<?= h($requirement['unit']) ?>
                            <small><?= h(date('d M, g:i a', strtotime($message['created_at']))) ?></small>
                        </p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($canOffer): ?>
                <form method="post" enctype="multipart/form-data" class="farmer-actions farmer-offer-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="submit_offer">
                    <input type="hidden" name="requirement_id" value="<?= (int) $requirement['requirement_id'] ?>">
                    <label><?= $language === 'mr' ? 'तुम्ही देऊ शकणारे प्रमाण' : 'Quantity you can supply' ?>
                        <input name="quantity" type="number" min="0.001" max="<?= h($requirement['required_qty']) ?>" step="0.001" required>
                    </label>
                    <label><?= $language === 'mr' ? 'तुमचा प्रति-युनिट दर (₹)' : 'Your price per unit (₹)' ?>
                        <input name="price" type="number" min="0.01" step="0.01" inputmode="decimal" required>
                    </label>
                    <label><?= $language === 'mr' ? 'मालाचा फोटो (कमाल ५ MB)' : 'Photo of your produce (max 5 MB)' ?>
                        <input name="photo" type="file" accept="image/jpeg,image/png,image/webp" required>
                    </label>
                    <button class="btn btn-primary farmer-action-confirm" type="submit"><?= $language === 'mr' ? 'ऑफर आणि दर पाठवा' : 'Send quantity, photo and price' ?></button>
                </form>
                <p class="farmer-countdown"><?= $language === 'mr' ? 'ऑफरची अंतिम वेळ' : 'Offer deadline' ?>: <?= h(date('d M, g:i a', strtotime($requirement['cutoff_at']))) ?></p>
            <?php elseif ($canRespond && $requirement['price_status'] === 'awaiting_farmer'): ?>
                <div class="farmer-actions farmer-offer-form">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="farmer_counter_price">
                        <input type="hidden" name="offer_id" value="<?= $offerIdForMessages ?>">
                        <label><?= $language === 'mr' ? 'तुमचा नवीन प्रति-युनिट दर (₹)' : 'Your counter-price per unit (₹)' ?>
                            <input name="price" type="number" min="0.01" step="0.01" inputmode="decimal" required>
                        </label>
                        <button class="btn btn-secondary" type="submit"><?= $language === 'mr' ? 'नवीन दर सुचवा' : 'Counter with a new price' ?></button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="farmer_accept_price">
                        <input type="hidden" name="offer_id" value="<?= $offerIdForMessages ?>">
                        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'Admin चा दर मान्य करा' : 'Accept admin price' ?></button>
                    </form>
                </div>
            <?php elseif ($canRespond && $requirement['price_status'] === 'awaiting_admin' && !$hasPriceProposal): ?>
                <form method="post" class="farmer-actions farmer-offer-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="farmer_initial_price">
                    <input type="hidden" name="offer_id" value="<?= $offerIdForMessages ?>">
                    <label><?= $language === 'mr' ? 'तुमचा प्रति-युनिट दर (₹)' : 'Your price per unit (₹)' ?>
                        <input name="price" type="number" min="0.01" step="0.01" inputmode="decimal" required>
                    </label>
                    <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'दर पाठवा' : 'Send your price' ?></button>
                </form>
            <?php elseif ($offerPending): ?>
                <p><?= $language === 'mr' ? 'दराची चर्चा सुरू आहे. अंतिम प्रमाण Admin निश्चित करेल.' : 'Price negotiation is in progress. The admin will confirm the final quantity.' ?></p>
            <?php endif; ?>

            <?php if ($requirement['offer_status'] === 'approved'): ?>
                <p><?= $language === 'mr' ? 'तुमचा अंतिम ऑर्डर मंजूर ऑर्डर पेजवर आहे.' : 'Your final order is available on My orders.' ?></p>
            <?php elseif ($requirement['offer_status'] === 'rejected' && $requirement['admin_note']): ?>
                <p><?= h($requirement['admin_note']) ?></p>
            <?php elseif (!$hasOffer && $isOpen && !$canOffer): ?>
                <p><?= $language === 'mr' ? 'ऑफर देण्याची वेळ संपली आहे.' : 'The offer deadline has passed.' ?></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php farmer_page_end(); ?>
