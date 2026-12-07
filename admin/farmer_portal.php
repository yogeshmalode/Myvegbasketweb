<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/procurement_suggestions.php';
require_role('admin');
date_default_timezone_set('Asia/Kolkata');
$pdo->exec("SET time_zone = '+05:30'");
if (is_tenant_request()) {
    http_response_code(404);
    exit('Farmer portal is available on the main website only.');
}

$page_title = 'Farmer Portal';
$flash = $_SESSION['farmer_portal_admin_flash'] ?? null;
unset($_SESSION['farmer_portal_admin_flash']);
$errors = [];
$uploadPath = null;
$defaultCutoffTimestamp = strtotime('today 20:00');
if ($defaultCutoffTimestamp <= time()) {
    $defaultCutoffTimestamp = strtotime('tomorrow 04:00');
}
$procurementSuggestions = get_daily_procurement_suggestions($pdo);
$suggestionByVegetable = [];
foreach ($procurementSuggestions as $suggestion) {
    $suggestionByVegetable[(int) $suggestion['id']] = $suggestion;
}

function farmer_portal_parse_datetime(string $value, string $format)
{
    $date = DateTime::createFromFormat($format, $value);
    $errors = DateTime::getLastErrors();
    if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        return false;
    }
    return $date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save_product') {
            $vegetableId = filter_var($_POST['vegetable_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$vegetableId) {
                throw new InvalidArgumentException('Select an active website product.');
            }
            $stmt = $pdo->prepare('SELECT id, name, name_mr, unit FROM vegetables WHERE id = ? AND is_active = 1');
            $stmt->execute([(int) $vegetableId]);
            $vegetable = $stmt->fetch();
            if (!$vegetable) {
                throw new InvalidArgumentException('Select an active website product.');
            }
            $nameMr = trim((string) ($vegetable['name_mr'] ?? '')) ?: $vegetable['name'];
            $pdo->prepare(
                'INSERT INTO farmer_portal_products (vegetable_id, name_mr, name_en, unit) VALUES (?, ?, ?, ?)'
            )->execute([(int) $vegetableId, $nameMr, $vegetable['name'], $vegetable['unit']]);
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Linked website product added to the farmer portal.'];
        } elseif ($action === 'map_product') {
            $portalProductId = filter_var($_POST['portal_product_id'] ?? null, FILTER_VALIDATE_INT);
            $vegetableId = filter_var($_POST['vegetable_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$portalProductId || !$vegetableId) {
                throw new InvalidArgumentException('Select a portal product and an active website product.');
            }
            $stmt = $pdo->prepare('SELECT id FROM farmer_portal_products WHERE id = ? AND active = 1');
            $stmt->execute([(int) $portalProductId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('Select an active portal product.');
            }
            $stmt = $pdo->prepare('SELECT id, name, name_mr, unit FROM vegetables WHERE id = ? AND is_active = 1');
            $stmt->execute([(int) $vegetableId]);
            $vegetable = $stmt->fetch();
            if (!$vegetable) {
                throw new InvalidArgumentException('Select an active website product.');
            }
            $nameMr = trim((string) ($vegetable['name_mr'] ?? '')) ?: $vegetable['name'];
            $pdo->prepare(
                'UPDATE farmer_portal_products SET vegetable_id = ?, name_mr = ?, name_en = ?, unit = ? WHERE id = ?'
            )->execute([(int) $vegetableId, $nameMr, $vegetable['name'], $vegetable['unit'], (int) $portalProductId]);
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Portal product linked to the website catalog.'];
        } elseif ($action === 'save_account') {
            $farmerId = filter_var($_POST['farmer_id'] ?? null, FILTER_VALIDATE_INT);
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $productIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['products'] ?? [])))));
            if (!$farmerId || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                throw new InvalidArgumentException('Select a farmer and enter a valid email address.');
            }
            if (strlen($password) < 8 || strlen($password) > 72) {
                throw new InvalidArgumentException('Set an initial password between 8 and 72 characters.');
            }
            $stmt = $pdo->prepare("SELECT id FROM farmers WHERE id = ? AND status = 'active'");
            $stmt->execute([(int) $farmerId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('Select an active farmer.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO farmer_portal_accounts (farmer_id, email, password_hash, active)
                 VALUES (?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE email = VALUES(email), password_hash = VALUES(password_hash), active = 1'
            );
            $stmt->execute([(int) $farmerId, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $pdo->prepare('DELETE FROM farmer_portal_farmer_products WHERE farmer_id = ?')->execute([(int) $farmerId]);
            $assign = $pdo->prepare(
                'INSERT INTO farmer_portal_farmer_products (farmer_id, product_id)
                 SELECT ?, p.id
                 FROM farmer_portal_products p
                 JOIN vegetables v ON v.id = p.vegetable_id AND v.is_active = 1
                 WHERE p.id = ? AND p.active = 1'
            );
            foreach ($productIds as $productId) {
                $assign->execute([(int) $farmerId, $productId]);
            }
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Farmer portal access saved.'];
        } elseif ($action === 'toggle_account') {
            $farmerId = filter_var($_POST['farmer_id'] ?? null, FILTER_VALIDATE_INT);
            $active = (int) ($_POST['active'] ?? 0) === 1 ? 1 : 0;
            if (!$farmerId) {
                throw new InvalidArgumentException('Invalid farmer account.');
            }
            $pdo->prepare('UPDATE farmer_portal_accounts SET active = ? WHERE farmer_id = ?')->execute([$active, (int) $farmerId]);
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Farmer portal access updated.'];
        } elseif ($action === 'publish_requirement') {
            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            $requestDate = trim((string) ($_POST['request_date'] ?? ''));
            $cutoffInput = trim((string) ($_POST['cutoff_at'] ?? ''));
            $pickupInput = trim((string) ($_POST['pickup_at'] ?? ''));
            $location = trim((string) ($_POST['pickup_location'] ?? ''));
            $requestDateValue = farmer_portal_parse_datetime($requestDate, '!Y-m-d');
            $cutoff = farmer_portal_parse_datetime($cutoffInput, 'Y-m-d\TH:i');
            $pickup = farmer_portal_parse_datetime($pickupInput, 'Y-m-d\TH:i');
            if (!$productId || $quantity === false || $quantity <= 0 || $quantity > 9999999.999 || abs(round($quantity, 3) - $quantity) > 0.0000001 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestDate) || !$cutoff || !$pickup || $location === '' || strlen($location) > 190) {
                throw new InvalidArgumentException('Complete the requirement form with a valid quantity, date, and pickup location.');
            }
            if (!$requestDateValue || $requestDateValue->format('Y-m-d') !== $requestDate || $requestDate < date('Y-m-d') || $pickup->format('Y-m-d') !== $requestDate || $cutoff->getTimestamp() <= time() || $pickup->getTimestamp() <= $cutoff->getTimestamp()) {
                throw new InvalidArgumentException('Requirement date must match pickup date; cutoff must be in the future and before pickup.');
            }
            $stmt = $pdo->prepare(
                "SELECT p.vegetable_id
                 FROM farmer_portal_products p
                 JOIN vegetables v ON v.id = p.vegetable_id AND v.is_active = 1
                 WHERE p.id = ? AND p.active = 1"
            );
            $stmt->execute([(int) $productId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('Link this portal product to an active website product before publishing a requirement.');
            }
            $stmt = $pdo->prepare(
                "SELECT COUNT(DISTINCT a.farmer_id)
                 FROM farmer_portal_accounts a
                 JOIN farmers f ON f.id = a.farmer_id
                 JOIN farmer_portal_farmer_products fp ON fp.farmer_id = a.farmer_id
                 WHERE a.active = 1 AND a.email IS NOT NULL AND f.status = 'active' AND fp.product_id = ?"
            );
            $stmt->execute([(int) $productId]);
            if ((int) $stmt->fetchColumn() === 0) {
                throw new InvalidArgumentException('Assign this product to at least one active farmer with portal access.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id FROM farmer_portal_products WHERE id = ? AND active = 1 FOR UPDATE');
            $stmt->execute([(int) $productId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('This portal product is no longer active.');
            }
            $stmt = $pdo->prepare(
                'SELECT id FROM farmer_portal_requirements WHERE product_id = ? AND request_date = ?'
            );
            $stmt->execute([(int) $productId, $requestDate]);
            if ($stmt->fetchColumn()) {
                throw new InvalidArgumentException('A requirement has already been published for this product and date.');
            }
            $pdo->prepare(
                'INSERT INTO farmer_portal_requirements (product_id, request_date, required_qty, cutoff_at, pickup_at, pickup_location, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                (int) $productId,
                $requestDate,
                $quantity,
                $cutoff->format('Y-m-d H:i:s'),
                $pickup->format('Y-m-d H:i:s'),
                $location,
                (int) ($_SESSION['admin_id'] ?? 0),
            ]);
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Requirement published to active farmers assigned to this product.'];
        } elseif ($action === 'close_requirement') {
            $requirementId = filter_var($_POST['requirement_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$requirementId) {
                throw new InvalidArgumentException('Select a valid requirement.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT id, status FROM farmer_portal_requirements WHERE id = ? FOR UPDATE");
            $stmt->execute([(int) $requirementId]);
            $requirement = $stmt->fetch();
            if (!$requirement || $requirement['status'] !== 'open') {
                throw new InvalidArgumentException('This requirement is no longer open.');
            }
            $pdo->prepare("UPDATE farmer_portal_requirements SET status = 'closed' WHERE id = ?")->execute([(int) $requirementId]);
            $pdo->prepare(
                "UPDATE farmer_portal_offers
                 SET status = 'rejected', admin_note = 'Requirement closed by admin.', decided_at = NOW(), decided_by = ?
                 WHERE requirement_id = ? AND status = 'pending'"
            )->execute([(int) ($_SESSION['admin_id'] ?? 0), (int) $requirementId]);
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Requirement closed; pending offers were declined.'];
        } elseif ($action === 'reject_offer') {
            $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT);
            $adminNote = trim((string) ($_POST['admin_note'] ?? ''));
            if (!$offerId || strlen($adminNote) > 500) {
                throw new InvalidArgumentException('Enter a valid offer and note.');
            }
            $stmt = $pdo->prepare(
                "UPDATE farmer_portal_offers
                 SET status = 'rejected', admin_note = ?, decided_at = NOW(), decided_by = ?
                 WHERE id = ? AND status = 'pending'"
            );
            $stmt->execute([$adminNote !== '' ? $adminNote : null, (int) ($_SESSION['admin_id'] ?? 0), (int) $offerId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('This offer has already been decided. Refresh and retry.');
            }
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Farmer offer declined.'];
        } elseif ($action === 'admin_counter_price') {
            $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT);
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            if (!$offerId || $price === false || $price <= 0 || $price > 99999999.99 || abs(round($price, 2) - $price) > 0.0000001) {
                throw new InvalidArgumentException('Enter a valid counter-price.');
            }
            $stmt = $pdo->prepare('SELECT requirement_id FROM farmer_portal_offers WHERE id = ?');
            $stmt->execute([(int) $offerId]);
            $requirementId = $stmt->fetchColumn();
            if (!$requirementId) {
                throw new InvalidArgumentException('Offer not found.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT r.id, r.status, r.cutoff_at, r.pickup_at, r.product_id,
                        p.active AS product_active, v.is_active AS vegetable_active
                 FROM farmer_portal_requirements r
                 JOIN farmer_portal_products p ON p.id = r.product_id
                 JOIN vegetables v ON v.id = p.vegetable_id
                 WHERE r.id = ? FOR UPDATE"
            );
            $stmt->execute([(int) $requirementId]);
            $requirement = $stmt->fetch();
            $stmt = $pdo->prepare(
                'SELECT o.id, o.status, o.price_status
                 FROM farmer_portal_offers o
                 WHERE o.id = ? AND o.requirement_id = ?
                 FOR UPDATE'
            );
            $stmt->execute([(int) $offerId, (int) $requirementId]);
            $offer = $stmt->fetch();
            if (!$requirement || !$offer || $offer['status'] !== 'pending' || $offer['price_status'] !== 'awaiting_admin') {
                throw new RuntimeException('This offer is not waiting for an admin price. Refresh and retry.');
            }
            if ($requirement['status'] !== 'open' || strtotime($requirement['cutoff_at']) <= time() || strtotime($requirement['pickup_at']) <= time() || (int) $requirement['product_active'] !== 1 || (int) $requirement['vegetable_active'] !== 1) {
                throw new InvalidArgumentException('The price negotiation deadline has passed or the requirement is no longer available.');
            }
            $stmt = $pdo->prepare(
                "SELECT sender_role
                 FROM farmer_portal_price_messages
                 WHERE offer_id = ? AND message_type = 'proposal'
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([(int) $offerId]);
            if ($stmt->fetchColumn() !== 'farmer') {
                throw new InvalidArgumentException('The farmer must send a price before you can counter.');
            }
            $pdo->prepare(
                "INSERT INTO farmer_portal_price_messages (offer_id, sender_role, sender_id, message_type, price)
                 VALUES (?, 'admin', ?, 'proposal', ?)"
            )->execute([(int) $offerId, (int) ($_SESSION['admin_id'] ?? 0), $price]);
            $pdo->prepare("UPDATE farmer_portal_offers SET price_status = 'awaiting_farmer' WHERE id = ?")->execute([(int) $offerId]);
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Counter-price sent to the farmer.'];
        } elseif ($action === 'accept_farmer_price') {
            $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$offerId) {
                throw new InvalidArgumentException('Select a valid farmer offer.');
            }
            $stmt = $pdo->prepare('SELECT requirement_id FROM farmer_portal_offers WHERE id = ?');
            $stmt->execute([(int) $offerId]);
            $requirementId = $stmt->fetchColumn();
            if (!$requirementId) {
                throw new InvalidArgumentException('Offer not found.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT r.id, r.status, r.pickup_at, r.product_id,
                        p.active AS product_active, v.is_active AS vegetable_active
                 FROM farmer_portal_requirements r
                 JOIN farmer_portal_products p ON p.id = r.product_id
                 JOIN vegetables v ON v.id = p.vegetable_id
                 WHERE r.id = ? FOR UPDATE"
            );
            $stmt->execute([(int) $requirementId]);
            $requirement = $stmt->fetch();
            $stmt = $pdo->prepare(
                'SELECT o.id, o.status, o.price_status
                 FROM farmer_portal_offers o
                 WHERE o.id = ? AND o.requirement_id = ?
                 FOR UPDATE'
            );
            $stmt->execute([(int) $offerId, (int) $requirementId]);
            $offer = $stmt->fetch();
            if (!$requirement || !$offer || $offer['status'] !== 'pending' || $offer['price_status'] !== 'awaiting_admin') {
                throw new RuntimeException('This offer is not waiting for an admin price decision.');
            }
            if ($requirement['status'] !== 'open' || strtotime($requirement['pickup_at']) <= time() || (int) $requirement['product_active'] !== 1 || (int) $requirement['vegetable_active'] !== 1) {
                throw new InvalidArgumentException('The requirement is no longer available for price approval.');
            }
            $stmt = $pdo->prepare(
                "SELECT sender_role, price
                 FROM farmer_portal_price_messages
                 WHERE offer_id = ? AND message_type = 'proposal'
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([(int) $offerId]);
            $lastProposal = $stmt->fetch();
            if (!$lastProposal || $lastProposal['sender_role'] !== 'farmer') {
                throw new InvalidArgumentException('The latest price proposal must come from the farmer.');
            }
            $finalRate = (float) $lastProposal['price'];
            $pdo->prepare(
                "INSERT INTO farmer_portal_price_messages (offer_id, sender_role, sender_id, message_type, price)
                 VALUES (?, 'admin', ?, 'accepted', ?)"
            )->execute([(int) $offerId, (int) ($_SESSION['admin_id'] ?? 0), $finalRate]);
            $pdo->prepare("UPDATE farmer_portal_offers SET price_status = 'agreed', final_rate = ? WHERE id = ?")
                ->execute([$finalRate, (int) $offerId]);
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Farmer price accepted. Confirm the final quantity to create the order and bill.'];
        } elseif ($action === 'confirm_offer_order') {
            $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT);
            $confirmedQty = filter_var($_POST['confirmed_qty'] ?? null, FILTER_VALIDATE_FLOAT);
            if (!$offerId || $confirmedQty === false || $confirmedQty <= 0 || $confirmedQty > 9999999.999 || abs(round($confirmedQty, 3) - $confirmedQty) > 0.0000001) {
                throw new InvalidArgumentException('Enter a valid final quantity.');
            }
            $stmt = $pdo->prepare('SELECT requirement_id FROM farmer_portal_offers WHERE id = ?');
            $stmt->execute([(int) $offerId]);
            $requirementId = $stmt->fetchColumn();
            if (!$requirementId) {
                throw new InvalidArgumentException('Offer not found.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT r.*, p.id AS product_id, p.active AS product_active, v.is_active AS vegetable_active
                 FROM farmer_portal_requirements r
                 JOIN farmer_portal_products p ON p.id = r.product_id
                 JOIN vegetables v ON v.id = p.vegetable_id
                 WHERE r.id = ? FOR UPDATE"
            );
            $stmt->execute([(int) $requirementId]);
            $requirement = $stmt->fetch();
            $stmt = $pdo->prepare(
                "SELECT o.id, o.farmer_id, o.offered_qty, o.status, o.price_status, o.final_rate,
                        f.status AS farmer_status, a.active AS account_active
                 FROM farmer_portal_offers o
                 JOIN farmers f ON f.id = o.farmer_id
                 LEFT JOIN farmer_portal_accounts a ON a.farmer_id = o.farmer_id
                 WHERE o.id = ? AND o.requirement_id = ? FOR UPDATE"
            );
            $stmt->execute([(int) $offerId, (int) $requirementId]);
            $offer = $stmt->fetch();
            if (!$requirement || !$offer || $offer['status'] !== 'pending' || $offer['price_status'] !== 'agreed' || $offer['final_rate'] === null) {
                throw new RuntimeException('Price must be agreed before confirming the final quantity.');
            }
            if ($requirement['status'] !== 'open' || strtotime($requirement['pickup_at']) <= time() || (int) $requirement['product_active'] !== 1 || (int) $requirement['vegetable_active'] !== 1) {
                throw new InvalidArgumentException('The requirement is no longer available for final confirmation.');
            }
            if ($offer['farmer_status'] !== 'active' || (int) $offer['account_active'] !== 1) {
                throw new InvalidArgumentException('The farmer portal account is not active.');
            }
            if ($confirmedQty > (float) $offer['offered_qty']) {
                throw new InvalidArgumentException('Final quantity cannot exceed the farmer offer.');
            }
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(approved_qty), 0)
                 FROM farmer_portal_offers
                 WHERE requirement_id = ? AND status = 'approved'"
            );
            $stmt->execute([(int) $requirementId]);
            $alreadyApproved = (float) $stmt->fetchColumn();
            $remaining = (float) $requirement['required_qty'] - $alreadyApproved;
            if ($confirmedQty > $remaining + 0.0005) {
                throw new InvalidArgumentException('Final quantity exceeds the remaining requirement (' . number_format(max($remaining, 0), 3) . ').');
            }
            $pdo->prepare(
                'INSERT INTO farmer_portal_requests (request_date, cutoff_at, pickup_at, pickup_location, created_by)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $requirement['request_date'],
                $requirement['cutoff_at'],
                $requirement['pickup_at'],
                $requirement['pickup_location'],
                (int) ($_SESSION['admin_id'] ?? 0),
            ]);
            $requestId = (int) $pdo->lastInsertId();
            $pdo->prepare(
                "INSERT INTO farmer_portal_request_items
                    (request_id, farmer_id, product_id, requested_qty, rate, response_status, confirmed_qty, responded_at)
                 VALUES (?, ?, ?, ?, ?, 'confirmed', ?, NOW())"
            )->execute([
                $requestId,
                (int) $offer['farmer_id'],
                (int) $requirement['product_id'],
                $confirmedQty,
                $offer['final_rate'],
                $confirmedQty,
            ]);
            $requestItemId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO farmer_portal_payments (request_item_id, amount) VALUES (?, ?)')->execute([
                $requestItemId,
                round($confirmedQty * (float) $offer['final_rate'], 2),
            ]);
            $pdo->prepare(
                "UPDATE farmer_portal_offers
                 SET status = 'approved', approved_qty = ?, request_item_id = ?, decided_at = NOW(), decided_by = ?
                 WHERE id = ?"
            )->execute([$confirmedQty, $requestItemId, (int) ($_SESSION['admin_id'] ?? 0), (int) $offerId]);
            if ($alreadyApproved + $confirmedQty >= (float) $requirement['required_qty'] - 0.0005) {
                $pdo->prepare("UPDATE farmer_portal_requirements SET status = 'fulfilled' WHERE id = ?")->execute([(int) $requirementId]);
                $pdo->prepare(
                    "UPDATE farmer_portal_offers
                     SET status = 'rejected', admin_note = 'Requirement filled before this offer was approved.', decided_at = NOW(), decided_by = ?
                     WHERE requirement_id = ? AND status = 'pending'"
                )->execute([(int) ($_SESSION['admin_id'] ?? 0), (int) $requirementId]);
            }
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Final quantity confirmed. The farmer order and bill were created.'];
        } elseif ($action === 'record_delivery') {
            $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
            $receivedQty = filter_var($_POST['received_qty'] ?? null, FILTER_VALIDATE_FLOAT);
            $quality = (string) ($_POST['quality'] ?? '');
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if (!$itemId || $receivedQty === false || $receivedQty < 0 || $receivedQty > 9999999.999 || abs(round($receivedQty, 3) - $receivedQty) > 0.0000001 || !in_array($quality, ['accepted', 'partially_rejected', 'rejected'], true) || strlen($reason) > 500) {
                throw new InvalidArgumentException('Enter a valid delivery quantity and quality.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT i.confirmed_qty, i.rate, pay.status AS payment_status
                 FROM farmer_portal_request_items i
                 JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
                 WHERE i.id = ? AND i.response_status IN ('confirmed', 'reduced')
                 FOR UPDATE"
            );
            $stmt->execute([(int) $itemId]);
            $item = $stmt->fetch();
            if (!$item || $item['confirmed_qty'] === null) {
                throw new InvalidArgumentException('Only a confirmed request can have a delivery record.');
            }
            $confirmedQty = (float) $item['confirmed_qty'];
            $validQuality = ($quality === 'accepted' && abs($receivedQty - $confirmedQty) < 0.0005)
                || ($quality === 'partially_rejected' && $receivedQty > 0 && $receivedQty < $confirmedQty)
                || ($quality === 'rejected' && abs($receivedQty) < 0.0005);
            if (!$validQuality || $receivedQty > $confirmedQty) {
                throw new InvalidArgumentException('Received quantity must match the selected quality and cannot exceed the confirmed quantity.');
            }
            if ($item['payment_status'] === 'paid') {
                throw new InvalidArgumentException('Delivery cannot be edited after the payment is marked paid.');
            }
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['photo'];
                if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
                    throw new InvalidArgumentException('Photo upload failed or exceeds the 5 MB limit.');
                }
                $imageInfo = getimagesize($file['tmp_name']);
                $mime = $imageInfo['mime'] ?? '';
                $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!$imageInfo || !isset($extensions[$mime])) {
                    throw new InvalidArgumentException('Upload a JPG, PNG, or WebP photo.');
                }
                $directory = dirname(__DIR__, 2) . '/farmer_portal_private_uploads';
                if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
                    throw new RuntimeException('Photo storage could not be created.');
                }
                if (!chmod($directory, 0700)) {
                    throw new RuntimeException('Photo storage permissions could not be restricted.');
                }
                $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
                    throw new RuntimeException('Photo could not be saved.');
                }
                if (!chmod($directory . '/' . $filename, 0600)) {
                    unlink($directory . '/' . $filename);
                    throw new RuntimeException('Photo permissions could not be restricted.');
                }
                $uploadPath = $filename;
            }
            $pdo->prepare(
                'INSERT INTO farmer_portal_deliveries (request_item_id, received_qty, quality, reason, photo_path, recorded_by)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE received_qty = VALUES(received_qty), quality = VALUES(quality),
                    reason = VALUES(reason), photo_path = COALESCE(VALUES(photo_path), photo_path), recorded_by = VALUES(recorded_by), recorded_at = NOW()'
            )->execute([
                (int) $itemId,
                $receivedQty,
                $quality,
                $reason !== '' ? $reason : null,
                $uploadPath,
                (int) ($_SESSION['admin_id'] ?? 0),
            ]);
            $pdo->prepare(
                "UPDATE farmer_portal_payments SET amount = ? WHERE request_item_id = ? AND status = 'pending'"
            )->execute([round($receivedQty * (float) $item['rate'], 2), (int) $itemId]);
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Delivery record saved.'];
        } elseif ($action === 'mark_paid') {
            $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
            $reference = trim((string) ($_POST['reference'] ?? ''));
            if (!$itemId || strlen($reference) > 120 || $reference === '') {
                throw new InvalidArgumentException('Enter a valid request and UPI/UTR reference.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT pay.status, pay.amount, d.id AS delivery_id
                 FROM farmer_portal_payments pay
                 JOIN farmer_portal_deliveries d ON d.request_item_id = pay.request_item_id
                 WHERE pay.request_item_id = ? FOR UPDATE"
            );
            $stmt->execute([(int) $itemId]);
            $payment = $stmt->fetch();
            if (!$payment || $payment['status'] === 'paid' || (float) $payment['amount'] <= 0) {
                throw new InvalidArgumentException('Only an unpaid, received delivery with an amount greater than zero can be marked paid.');
            }
            $stmt = $pdo->prepare("UPDATE farmer_portal_payments SET status = 'paid', paid_at = NOW(), reference = ?, updated_by = ? WHERE request_item_id = ? AND status = 'pending'");
            $stmt->execute([$reference, (int) ($_SESSION['admin_id'] ?? 0), (int) $itemId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Payment was updated by another administrator. Refresh and retry.');
            }
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Payment marked as paid.'];
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
        header('Location: farmer_portal.php', true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($uploadPath !== null && is_file(dirname(__DIR__, 2) . '/farmer_portal_private_uploads/' . $uploadPath)) {
            unlink(dirname(__DIR__, 2) . '/farmer_portal_private_uploads/' . $uploadPath);
        }
        error_log('Farmer portal admin action failed: ' . $exception->getMessage());
        $errors[] = $exception instanceof PDOException
            ? 'The action could not be saved. Check for duplicate data and try again.'
            : $exception->getMessage();
    }
}

$farmers = $pdo->query(
    "SELECT f.id, f.name, f.village, f.phone, a.id AS portal_account_id, a.email, a.active AS portal_active
     FROM farmers f
     LEFT JOIN farmer_portal_accounts a ON a.farmer_id = f.id
     WHERE f.status = 'active'
     ORDER BY f.name"
)->fetchAll();
$products = $pdo->query(
    'SELECT p.id, p.vegetable_id, p.name_mr, p.name_en, p.unit
     FROM farmer_portal_products p
     JOIN vegetables v ON v.id = p.vegetable_id
     WHERE p.active = 1 AND v.is_active = 1
     ORDER BY p.name_en'
)->fetchAll();
$availableVegetables = $pdo->query(
    'SELECT v.id, v.name, v.name_mr, v.unit
     FROM vegetables v
     LEFT JOIN farmer_portal_products p ON p.vegetable_id = v.id
     WHERE v.is_active = 1 AND p.id IS NULL
     ORDER BY v.name'
)->fetchAll();
$unmappedProducts = $pdo->query(
    'SELECT id, name_mr, name_en FROM farmer_portal_products WHERE active = 1 AND vegetable_id IS NULL ORDER BY name_en'
)->fetchAll();
$assignedProducts = $pdo->query(
    'SELECT fp.farmer_id, p.id, p.name_mr, p.name_en, p.unit, p.vegetable_id
     FROM farmer_portal_farmer_products fp
     JOIN farmer_portal_products p ON p.id = fp.product_id
     WHERE p.active = 1 ORDER BY p.name_en'
)->fetchAll();
$assignmentsByFarmer = [];
foreach ($assignedProducts as $product) {
    $assignmentsByFarmer[(int) $product['farmer_id']][] = $product;
}
$stmt = $pdo->query(
    "SELECT i.id AS item_id, i.requested_qty, i.rate, i.confirmed_qty, i.response_status, fo.id AS offer_id,
            f.name AS farmer_name, p.name_en, p.name_mr, p.unit, r.request_date, r.pickup_at,
            d.received_qty, d.quality, d.reason AS delivery_reason, d.photo_path,
            pay.status AS payment_status, pay.amount, pay.reference, pay.paid_at
     FROM farmer_portal_request_items i
     JOIN farmers f ON f.id = i.farmer_id
     JOIN farmer_portal_products p ON p.id = i.product_id
     JOIN farmer_portal_requests r ON r.id = i.request_id
     LEFT JOIN farmer_portal_offers fo ON fo.request_item_id = i.id AND fo.status = 'approved'
     LEFT JOIN farmer_portal_deliveries d ON d.request_item_id = i.id
     LEFT JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     ORDER BY r.request_date DESC, i.id DESC LIMIT 100"
);
$items = $stmt->fetchAll();
$requirements = $pdo->query(
    "SELECT r.id, r.request_date, r.required_qty, r.cutoff_at, r.pickup_at,
            r.pickup_location, r.status, p.name_en, p.unit,
            COALESCE(SUM(CASE WHEN o.status = 'approved' THEN o.approved_qty ELSE 0 END), 0) AS approved_qty,
            COUNT(o.id) AS offer_count
     FROM farmer_portal_requirements r
     JOIN farmer_portal_products p ON p.id = r.product_id
     LEFT JOIN farmer_portal_offers o ON o.requirement_id = r.id
     GROUP BY r.id, r.request_date, r.required_qty, r.cutoff_at, r.pickup_at,
              r.pickup_location, r.status, p.name_en, p.unit
     ORDER BY r.request_date DESC, r.id DESC
     LIMIT 100"
)->fetchAll();
$offers = $pdo->query(
    "SELECT o.id, o.offered_qty, o.approved_qty, o.photo_path, o.status, o.price_status,
            o.final_rate, o.admin_note, o.submitted_at,
            r.id AS requirement_id, r.request_date, r.required_qty, r.status AS requirement_status,
            p.name_en, p.unit, f.name AS farmer_name, f.village,
            COALESCE((
                SELECT SUM(approved.approved_qty)
                FROM farmer_portal_offers approved
                WHERE approved.requirement_id = r.id AND approved.status = 'approved'
            ), 0) AS requirement_approved_qty
     FROM farmer_portal_offers o
     JOIN farmer_portal_requirements r ON r.id = o.requirement_id
     JOIN farmer_portal_products p ON p.id = r.product_id
     JOIN farmers f ON f.id = o.farmer_id
     ORDER BY CASE WHEN o.status = 'pending' THEN 0 ELSE 1 END, o.submitted_at DESC
     LIMIT 200"
)->fetchAll();
$offerIds = array_map(function ($offer) { return (int) $offer['id']; }, $offers);
$priceMessagesByOffer = [];
if ($offerIds) {
    $placeholders = implode(',', array_fill(0, count($offerIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT offer_id, sender_role, message_type, price, created_at
         FROM farmer_portal_price_messages
         WHERE offer_id IN ({$placeholders})
         ORDER BY id"
    );
    $stmt->execute($offerIds);
    foreach ($stmt->fetchAll() as $message) {
        $priceMessagesByOffer[(int) $message['offer_id']][] = $message;
    }
}

include __DIR__ . '/includes/admin_header.php';
?>
<style>
.fp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px;margin:18px 0}
.fp-panel{background:#fff;border:1px solid #e3e9e4;border-radius:12px;padding:18px;margin-bottom:18px}
.fp-panel h2{font-size:1.15rem;margin:0 0 14px}
.fp-form{display:grid;gap:12px}
.fp-form label{display:grid;gap:5px;font-weight:600}
.fp-form input,.fp-form select,.fp-form textarea{min-height:42px;padding:8px 10px;width:100%}
.fp-products{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:7px}
.fp-products label{display:flex;align-items:center;gap:7px;font-weight:400}
.fp-products input{width:auto;min-height:auto}
.fp-note{color:#5d6c61;font-size:.9rem}
.fp-inline{display:flex;gap:7px;align-items:center;flex-wrap:wrap}
.fp-inline input,.fp-inline select{max-width:180px}
.fp-alert{padding:11px 14px;border-radius:8px;margin:12px 0;background:#eef7eb}
.fp-alert.error{background:#fff0ed;color:#8f2f25}
@media(max-width:600px){.fp-inline input,.fp-inline select{max-width:none;width:100%}}
</style>
<div class="page-header">
    <div><h1>Farmer Portal</h1><p>Manage farmer access, product requirements, deliveries, and payments.</p></div>
</div>
<?php if ($flash): ?><div class="fp-alert"><?= h($flash['message']) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="fp-alert error"><?= h($error) ?></div><?php endforeach; ?>

<div class="fp-grid">
    <section class="fp-panel">
        <h2>Add a linked website product</h2>
        <form method="post" class="fp-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_product">
            <label>Website product
                <select name="vegetable_id" required>
                    <option value="">Select active catalog product</option>
                    <?php foreach ($availableVegetables as $vegetable): ?>
                        <option value="<?= (int) $vegetable['id'] ?>"><?= h($vegetable['name']) ?><?= $vegetable['name_mr'] ? ' / ' . h($vegetable['name_mr']) : '' ?> (<?= h($vegetable['unit']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="btn btn-primary">Add linked product</button>
        </form>
        <?php if ($unmappedProducts): ?>
            <hr>
            <h3>Link older portal products</h3>
            <form method="post" class="fp-form">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="map_product">
                <label>Existing portal product
                    <select name="portal_product_id" required>
                        <option value="">Select portal product</option>
                        <?php foreach ($unmappedProducts as $product): ?>
                            <option value="<?= (int) $product['id'] ?>"><?= h($product['name_en']) ?> / <?= h($product['name_mr']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Website product
                    <select name="vegetable_id" required>
                        <option value="">Select active catalog product</option>
                        <?php foreach ($availableVegetables as $vegetable): ?>
                            <option value="<?= (int) $vegetable['id'] ?>"><?= h($vegetable['name']) ?> (<?= h($vegetable['unit']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn">Link existing product</button>
            </form>
        <?php endif; ?>
    </section>
    <section class="fp-panel">
        <h2>Enable farmer login / update products</h2>
        <form method="post" class="fp-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_account">
            <label>Farmer
                <select name="farmer_id" required>
                    <option value="">Select farmer</option>
                    <?php foreach ($farmers as $farmer): ?>
                        <option value="<?= (int) $farmer['id'] ?>"><?= h($farmer['name']) ?><?= $farmer['village'] ? ' · ' . h($farmer['village']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Farmer login email
                <input name="email" type="email" maxlength="190" autocomplete="email" placeholder="farmer@example.com" required>
            </label>
            <label>Initial password / reset password
                <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            </label>
            <p class="fp-note">Password login works without an email service. Email OTP needs working site mail/SMTP.</p>
            <fieldset class="fp-products"><legend>Products this farmer can supply</legend>
                <?php foreach ($products as $product): ?>
                    <label><input type="checkbox" name="products[]" value="<?= (int) $product['id'] ?>"> <?= h($product['name_en']) ?> / <?= h($product['name_mr']) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <button type="submit" class="btn btn-primary">Save portal access</button>
        </form>
    </section>
    <section class="fp-panel">
        <h2>Publish tomorrow's requirement</h2>
        <form method="post" class="fp-form" id="fpRequirementForm">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="publish_requirement">
            <label>Product
                <select name="product_id" id="fpRequirementProduct" required>
                    <option value="">Select linked product</option>
                    <?php foreach ($products as $product):
                        $vegetableId = (int) $product['vegetable_id'];
                        $suggestedQty = (float) ($suggestionByVegetable[$vegetableId]['suggested_purchase_qty'] ?? 0);
                    ?>
                        <option value="<?= (int) $product['id'] ?>" data-suggestion="<?= h(number_format($suggestedQty, 3, '.', '')) ?>"><?= h($product['name_en']) ?> (<?= h($product['unit']) ?>) — suggested <?= h(number_format($suggestedQty, 3)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Required quantity (suggested from live demand; editable)<input name="quantity" id="fpRequirementQuantity" type="number" min="0.001" step="0.001" required></label>
            <label>Requirement / pickup date<input name="request_date" id="fpRequirementDate" type="date" min="<?= h(date('Y-m-d')) ?>" value="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" required></label>
            <label>Offer deadline<input name="cutoff_at" id="fpRequirementCutoff" type="datetime-local" value="<?= h(date('Y-m-d\TH:i', $defaultCutoffTimestamp)) ?>" required></label>
            <label>Pickup time<input name="pickup_at" id="fpRequirementPickup" type="datetime-local" value="<?= h(date('Y-m-d\TH:i', strtotime('tomorrow 06:00'))) ?>" required></label>
            <label>Pickup location<input name="pickup_location" maxlength="190" required></label>
            <button type="submit" class="btn btn-primary">Publish to eligible farmers</button>
        </form>
        <p class="fp-note">Farmers see required quantity and pickup details, but no catalog/live price or stock. They propose a price; you can counter or accept it. Only assigned farmers with active portal access can offer.</p>
    </section>
</div>

<section class="fp-panel">
    <h2>Farmer offers for review</h2>
    <div class="proc-table-wrap">
        <table class="proc-table">
            <thead><tr><th>Farmer</th><th>Product / Date</th><th>Quantity offer</th><th>Produce photo</th><th>Price proposals / Action</th></tr></thead>
            <tbody>
            <?php foreach ($offers as $offer):
                $offerMessages = $priceMessagesByOffer[(int) $offer['id']] ?? [];
                $latestProposal = null;
                foreach ($offerMessages as $priceMessage) {
                    if ($priceMessage['message_type'] === 'proposal') {
                        $latestProposal = $priceMessage;
                    }
                }
                $remainingRequirement = max(
                    (float) $offer['required_qty'] - (float) $offer['requirement_approved_qty'],
                    0
                );
                $confirmableQty = min((float) $offer['offered_qty'], $remainingRequirement);
            ?>
                <tr>
                    <td><?= h($offer['farmer_name']) ?><br><?= h($offer['village'] ?: '—') ?></td>
                    <td><?= h($offer['name_en']) ?> · <?= h(date('d M Y', strtotime($offer['request_date']))) ?></td>
                    <td><?= h($offer['offered_qty']) ?> / <?= h($offer['required_qty']) ?> <?= h($offer['unit']) ?>
                        <?php if ($offer['approved_qty'] !== null): ?><br>Confirmed: <?= h($offer['approved_qty']) ?> <?= h($offer['unit']) ?><?php endif; ?>
                    </td>
                    <td><a href="farmer_portal_photo.php?offer_id=<?= (int) $offer['id'] ?>" target="_blank" rel="noopener">View offer photo</a></td>
                    <td>
                        <strong><?= h(ucfirst($offer['status'])) ?> · <?= h(str_replace('_', ' ', $offer['price_status'])) ?></strong>
                        <?php if ($offer['final_rate'] !== null): ?><br>Agreed rate: ₹<?= h(number_format((float) $offer['final_rate'], 2)) ?>/<?= h($offer['unit']) ?><?php endif; ?>
                        <?php if ($offer['admin_note']): ?><br><?= h($offer['admin_note']) ?><?php endif; ?>
                        <?php if ($offerMessages): ?>
                            <div class="fp-price-history">
                                <?php foreach ($offerMessages as $priceMessage): ?>
                                    <div><?= h($priceMessage['sender_role'] === 'farmer' ? 'Farmer' : 'Admin') ?>
                                        <?= $priceMessage['message_type'] === 'accepted' ? 'accepted' : 'proposed' ?>
                                        ₹<?= h(number_format((float) $priceMessage['price'], 2)) ?>/<?= h($offer['unit']) ?>
                                        <small><?= h(date('d M, g:i a', strtotime($priceMessage['created_at']))) ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($offer['status'] === 'pending'): ?>
                            <?php if ($offer['price_status'] === 'awaiting_admin' && $latestProposal && $latestProposal['sender_role'] === 'farmer'): ?>
                                <form method="post" class="fp-form" style="margin-top:8px">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="admin_counter_price">
                                    <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                    <label>Your counter-price / unit (₹)<input name="price" type="number" min="0.01" step="0.01" required></label>
                                    <button class="btn" type="submit">Send counter-price</button>
                                </form>
                                <form method="post" style="margin-top:8px">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="accept_farmer_price">
                                    <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                    <button class="btn btn-primary" type="submit">Accept farmer's price</button>
                                </form>
                            <?php elseif ($offer['price_status'] === 'awaiting_farmer'): ?>
                                <p>Waiting for the farmer to accept or counter.</p>
                            <?php elseif ($offer['price_status'] === 'agreed'): ?>
                                <?php if ($confirmableQty > 0): ?>
                                    <form method="post" class="fp-form" style="margin-top:8px">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="confirm_offer_order">
                                        <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                        <label>Final confirmed quantity<input name="confirmed_qty" type="number" min="0.001" max="<?= h(number_format($confirmableQty, 3, '.', '')) ?>" step="0.001" value="<?= h(number_format($confirmableQty, 3, '.', '')) ?>" required></label>
                                        <button class="btn btn-primary" type="submit">Confirm quantity and generate bill</button>
                                    </form>
                                <?php else: ?>
                                    <p>The requirement has no remaining quantity to confirm.</p>
                                <?php endif; ?>
                            <?php else: ?>
                                <p>Waiting for the farmer to submit their price.</p>
                            <?php endif; ?>
                            <form method="post" class="fp-inline" style="margin-top:8px">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="reject_offer">
                                <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                <input name="admin_note" maxlength="500" placeholder="Reason (optional)">
                                <button class="btn" type="submit">Decline</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; if (!$offers): ?><tr><td colspan="5">No farmer offers yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="fp-panel">
    <h2>Published requirements</h2>
    <div class="proc-table-wrap">
        <table class="proc-table">
            <thead><tr><th>Date / Product</th><th>Required</th><th>Approved</th><th>Offers</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($requirements as $requirement): ?>
                <tr>
                    <td><?= h(date('d M Y', strtotime($requirement['request_date']))) ?><br><?= h($requirement['name_en']) ?></td>
                            <td><?= h($requirement['required_qty']) ?> <?= h($requirement['unit']) ?></td>
                    <td><?= h(number_format((float) $requirement['approved_qty'], 3)) ?> <?= h($requirement['unit']) ?></td>
                    <td><?= (int) $requirement['offer_count'] ?></td>
                    <td><?= h(ucfirst($requirement['status'])) ?></td>
                    <td>
                        <?php if ($requirement['status'] === 'open'): ?>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="close_requirement">
                                <input type="hidden" name="requirement_id" value="<?= (int) $requirement['id'] ?>">
                                <button class="btn" type="submit">Close requirement</button>
                            </form>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; if (!$requirements): ?><tr><td colspan="6">No requirements published yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="fp-panel">
    <h2>Farmer portal access</h2>
    <div class="proc-table-wrap">
        <table class="proc-table">
            <thead><tr><th>Farmer</th><th>Village</th><th>Portal email</th><th>Products</th><th>Access</th></tr></thead>
            <tbody>
            <?php foreach ($farmers as $farmer): if (empty($farmer['portal_account_id'])) continue; ?>
                <tr>
                    <td><?= h($farmer['name']) ?></td>
                    <td><?= h($farmer['village'] ?: '—') ?></td>
                    <td><?= h($farmer['email'] ?: 'Email not set') ?></td>
                    <td><?= h(implode(', ', array_map(function ($product) { return $product['name_en']; }, $assignmentsByFarmer[(int) $farmer['id']] ?? []))) ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="toggle_account">
                            <input type="hidden" name="farmer_id" value="<?= (int) $farmer['id'] ?>">
                            <input type="hidden" name="active" value="<?= (int) $farmer['portal_active'] === 1 ? '0' : '1' ?>">
                            <button class="btn" type="submit"><?= (int) $farmer['portal_active'] === 1 ? 'Disable login' : 'Enable login' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="fp-panel">
    <h2>Recent requests, deliveries, and payments</h2>
    <div class="proc-table-wrap">
        <table class="proc-table">
            <thead><tr><th>Date / Farmer</th><th>Product / Requirement</th><th>Response / Delivery</th><th>Payment</th><th>Record delivery / payment</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= h(date('d M Y', strtotime($item['request_date']))) ?><br><?= h($item['farmer_name']) ?></td>
                    <td><?= h($item['name_en']) ?><br><?= h($item['requested_qty']) ?> <?= h($item['unit']) ?> @ ₹<?= h($item['rate']) ?>
                        <?php if ($item['offer_id']): ?><br><a href="farmer_portal_bill.php?item_id=<?= (int) $item['item_id'] ?>" target="_blank" rel="noopener">View / print bill</a><?php endif; ?>
                    </td>
                    <td><?= h(ucfirst($item['response_status'])) ?><?= $item['confirmed_qty'] !== null ? '<br>Confirmed: ' . h($item['confirmed_qty']) : '' ?>
                        <?php if ($item['received_qty'] !== null): ?><br>Received: <?= h($item['received_qty']) ?> · <?= h($item['quality']) ?><?php endif; ?>
                        <?php if ($item['photo_path']): ?><br><a href="farmer_portal_photo.php?item_id=<?= (int) $item['item_id'] ?>" target="_blank" rel="noopener">View delivery photo</a><?php endif; ?>
                    </td>
                    <td><?= h(ucfirst($item['payment_status'] ?? 'pending')) ?> · ₹<?= h(number_format((float) ($item['amount'] ?? 0), 2)) ?>
                        <?php if ($item['reference']): ?><br><?= h($item['reference']) ?><?php endif; ?>
                    </td>
                    <td>
                        <?php if (in_array($item['response_status'], ['confirmed', 'reduced'], true) && $item['payment_status'] !== 'paid'): ?>
                            <form method="post" enctype="multipart/form-data" class="fp-form">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="record_delivery">
                                <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">
                                <label>Received quantity<input name="received_qty" type="number" min="0" max="<?= h($item['confirmed_qty']) ?>" step="0.001" value="<?= h($item['received_qty'] ?? $item['confirmed_qty']) ?>" required></label>
                                <label>Quality<select name="quality" required>
                                    <option value="accepted" <?= ($item['quality'] ?? '') === 'accepted' ? 'selected' : '' ?>>Accepted (full quantity)</option>
                                    <option value="partially_rejected" <?= ($item['quality'] ?? '') === 'partially_rejected' ? 'selected' : '' ?>>Partially rejected</option>
                                    <option value="rejected" <?= ($item['quality'] ?? '') === 'rejected' ? 'selected' : '' ?>>Rejected (0 received)</option>
                                </select></label>
                                <label>Reason (optional)<input name="reason" maxlength="500" value="<?= h($item['delivery_reason'] ?? '') ?>"></label>
                                <label>Photo (JPG / PNG / WebP, max 5 MB)<input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label>
                                <button class="btn btn-primary" type="submit">Save delivery</button>
                            </form>
                            <?php if ($item['received_qty'] !== null && (float) $item['amount'] > 0): ?>
                                <form method="post" class="fp-form" style="margin-top:12px">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="mark_paid">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">
                                    <label>UPI / UTR reference<input name="reference" maxlength="120" required></label>
                                    <button class="btn" type="submit">Mark paid</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; if (!$items): ?><tr><td colspan="5">No portal requests have been created yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<script>
const requirementProduct = document.getElementById('fpRequirementProduct');
const requirementQuantity = document.getElementById('fpRequirementQuantity');
if (requirementProduct && requirementQuantity) {
    requirementProduct.addEventListener('change', function () {
        const selected = this.options[this.selectedIndex];
        requirementQuantity.value = selected && selected.dataset.suggestion !== '0.000' ? selected.dataset.suggestion : '';
    });
}
const requirementDate = document.getElementById('fpRequirementDate');
const requirementCutoff = document.getElementById('fpRequirementCutoff');
const requirementPickup = document.getElementById('fpRequirementPickup');
if (requirementDate && requirementCutoff && requirementPickup) {
    requirementDate.addEventListener('change', function () {
        const selectedDate = this.value;
        if (!selectedDate) return;
        const today = new Date();
        const isTomorrow = new Date(selectedDate + 'T00:00:00').toDateString() === new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1).toDateString();
        if (isTomorrow) {
            const cutoffDate = new Date(today.getFullYear(), today.getMonth(), today.getDate());
            const cutoffLocal = new Date(cutoffDate.getTime() - cutoffDate.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
            requirementCutoff.value = cutoffLocal + 'T20:00';
        } else {
            requirementCutoff.value = selectedDate + 'T05:00';
        }
        requirementPickup.value = selectedDate + 'T06:00';
    });
}
</script>
<?php include __DIR__ . '/includes/admin_footer.php'; ?>
