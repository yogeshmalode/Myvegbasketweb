<?php
require_once __DIR__ . '/includes/auth.php';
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
            $nameMr = trim((string) ($_POST['name_mr'] ?? ''));
            $nameEn = trim((string) ($_POST['name_en'] ?? ''));
            $unit = trim((string) ($_POST['unit'] ?? ''));
            if ($nameMr === '' || $nameEn === '' || $unit === '' || strlen($nameMr) > 160 || strlen($nameEn) > 160 || strlen($unit) > 24) {
                throw new InvalidArgumentException('Enter Marathi and English product names and a valid unit.');
            }
            $pdo->prepare('INSERT INTO farmer_portal_products (name_mr, name_en, unit) VALUES (?, ?, ?)')->execute([$nameMr, $nameEn, $unit]);
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Product added.'];
        } elseif ($action === 'save_account') {
            $farmerId = filter_var($_POST['farmer_id'] ?? null, FILTER_VALIDATE_INT);
            $mobile = preg_replace('/\D/', '', (string) ($_POST['mobile'] ?? ''));
            $productIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['products'] ?? [])))));
            if (!$farmerId || !preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
                throw new InvalidArgumentException('Select a farmer and enter a valid 10-digit mobile number.');
            }
            $stmt = $pdo->prepare("SELECT id FROM farmers WHERE id = ? AND status = 'active'");
            $stmt->execute([(int) $farmerId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('Select an active farmer.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO farmer_portal_accounts (farmer_id, mobile, active)
                 VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE mobile = VALUES(mobile), active = 1'
            );
            $stmt->execute([(int) $farmerId, $mobile]);
            $pdo->prepare('DELETE FROM farmer_portal_farmer_products WHERE farmer_id = ?')->execute([(int) $farmerId]);
            $assign = $pdo->prepare(
                'INSERT INTO farmer_portal_farmer_products (farmer_id, product_id)
                 SELECT ?, id FROM farmer_portal_products WHERE id = ? AND active = 1'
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
        } elseif ($action === 'create_request') {
            $farmerId = filter_var($_POST['farmer_id'] ?? null, FILTER_VALIDATE_INT);
            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            $rate = filter_var($_POST['rate'] ?? null, FILTER_VALIDATE_FLOAT);
            $requestDate = trim((string) ($_POST['request_date'] ?? ''));
            $cutoffInput = trim((string) ($_POST['cutoff_at'] ?? ''));
            $pickupInput = trim((string) ($_POST['pickup_at'] ?? ''));
            $location = trim((string) ($_POST['pickup_location'] ?? ''));
            $requestDateValue = farmer_portal_parse_datetime($requestDate, '!Y-m-d');
            $cutoff = farmer_portal_parse_datetime($cutoffInput, 'Y-m-d\TH:i');
            $pickup = farmer_portal_parse_datetime($pickupInput, 'Y-m-d\TH:i');
            if (!$farmerId || !$productId || $quantity === false || $quantity <= 0 || $quantity > 9999999.999 || abs(round($quantity, 3) - $quantity) > 0.0000001 || $rate === false || $rate <= 0 || $rate > 99999999.99 || abs(round($rate, 2) - $rate) > 0.0000001 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestDate) || !$cutoff || !$pickup || $location === '' || strlen($location) > 190) {
                throw new InvalidArgumentException('Complete the request form with valid quantities, rates, dates, and pickup location.');
            }
            if (!$requestDateValue || $requestDateValue->format('Y-m-d') !== $requestDate || $requestDate < date('Y-m-d') || $pickup->format('Y-m-d') !== $requestDate || $cutoff->getTimestamp() <= time() || $pickup->getTimestamp() <= $cutoff->getTimestamp()) {
                throw new InvalidArgumentException('Request date must match pickup date; cutoff must be in the future and before pickup.');
            }
            $stmt = $pdo->prepare(
                "SELECT a.farmer_id
                 FROM farmer_portal_accounts a
                 JOIN farmers f ON f.id = a.farmer_id
                 JOIN farmer_portal_farmer_products fp ON fp.farmer_id = a.farmer_id
                 JOIN farmer_portal_products p ON p.id = fp.product_id
                 WHERE a.farmer_id = ? AND a.active = 1 AND f.status = 'active'
                   AND p.id = ? AND p.active = 1"
            );
            $stmt->execute([(int) $farmerId, (int) $productId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('This farmer does not have an active portal account or this product assigned.');
            }
            $pdo->beginTransaction();
            $pdo->prepare(
                'INSERT INTO farmer_portal_requests (request_date, cutoff_at, pickup_at, pickup_location, created_by)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $requestDate,
                $cutoff->format('Y-m-d H:i:s'),
                $pickup->format('Y-m-d H:i:s'),
                $location,
                (int) ($_SESSION['admin_id'] ?? 0),
            ]);
            $requestId = (int) $pdo->lastInsertId();
            $pdo->prepare(
                'INSERT INTO farmer_portal_request_items (request_id, farmer_id, product_id, requested_qty, rate)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$requestId, (int) $farmerId, (int) $productId, $quantity, $rate]);
            $itemId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO farmer_portal_payments (request_item_id, amount) VALUES (?, ?)')->execute([$itemId, round($quantity * $rate, 2)]);
            $pdo->commit();
            $_SESSION['farmer_portal_admin_flash'] = ['type' => 'success', 'message' => 'Purchase request created. The farmer can see it after signing in.'];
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
    "SELECT f.id, f.name, f.village, f.phone, a.mobile, a.active AS portal_active
     FROM farmers f
     LEFT JOIN farmer_portal_accounts a ON a.farmer_id = f.id
     WHERE f.status = 'active'
     ORDER BY f.name"
)->fetchAll();
$products = $pdo->query('SELECT id, name_mr, name_en, unit FROM farmer_portal_products WHERE active = 1 ORDER BY name_en')->fetchAll();
$assignedProducts = $pdo->query(
    'SELECT fp.farmer_id, p.id, p.name_mr, p.name_en, p.unit
     FROM farmer_portal_farmer_products fp
     JOIN farmer_portal_products p ON p.id = fp.product_id
     WHERE p.active = 1 ORDER BY p.name_en'
)->fetchAll();
$assignmentsByFarmer = [];
foreach ($assignedProducts as $product) {
    $assignmentsByFarmer[(int) $product['farmer_id']][] = $product;
}
$stmt = $pdo->query(
    "SELECT i.id AS item_id, i.requested_qty, i.rate, i.confirmed_qty, i.response_status,
            f.name AS farmer_name, p.name_en, p.name_mr, p.unit, r.request_date, r.pickup_at,
            d.received_qty, d.quality, d.reason AS delivery_reason, d.photo_path,
            pay.status AS payment_status, pay.amount, pay.reference, pay.paid_at
     FROM farmer_portal_request_items i
     JOIN farmers f ON f.id = i.farmer_id
     JOIN farmer_portal_products p ON p.id = i.product_id
     JOIN farmer_portal_requests r ON r.id = i.request_id
     LEFT JOIN farmer_portal_deliveries d ON d.request_item_id = i.id
     LEFT JOIN farmer_portal_payments pay ON pay.request_item_id = i.id
     ORDER BY r.request_date DESC, i.id DESC LIMIT 100"
);
$items = $stmt->fetchAll();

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
        <h2>Add portal product</h2>
        <form method="post" class="fp-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_product">
            <label>Marathi product name<input name="name_mr" maxlength="160" required></label>
            <label>English product name<input name="name_en" maxlength="160" required></label>
            <label>Unit (kg, bunch, crate)<input name="unit" maxlength="24" required></label>
            <button type="submit" class="btn btn-primary">Add product</button>
        </form>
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
            <label>Farmer login mobile number
                <input name="mobile" type="tel" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" placeholder="10-digit mobile" required>
            </label>
            <fieldset class="fp-products"><legend>Products this farmer can supply</legend>
                <?php foreach ($products as $product): ?>
                    <label><input type="checkbox" name="products[]" value="<?= (int) $product['id'] ?>"> <?= h($product['name_en']) ?> / <?= h($product['name_mr']) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <button type="submit" class="btn btn-primary">Save portal access</button>
        </form>
    </section>
    <section class="fp-panel">
        <h2>Create a purchase request</h2>
        <form method="post" class="fp-form" id="fpRequestForm">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_request">
            <label>Farmer
                <select name="farmer_id" id="fpFarmerSelect" required>
                    <option value="">Select farmer</option>
                    <?php foreach ($farmers as $farmer): if ((int) $farmer['portal_active'] !== 1) continue; ?>
                        <option value="<?= (int) $farmer['id'] ?>"><?= h($farmer['name']) ?><?= $farmer['village'] ? ' · ' . h($farmer['village']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Product
                <select name="product_id" id="fpProductSelect" required>
                    <option value="">Select assigned product</option>
                    <?php foreach ($assignedProducts as $product): ?>
                        <option value="<?= (int) $product['id'] ?>" data-farmer="<?= (int) $product['farmer_id'] ?>"><?= h($product['name_en']) ?> (<?= h($product['unit']) ?>) — farmer #<?= (int) $product['farmer_id'] ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Required quantity<input name="quantity" type="number" min="0.001" step="0.001" required></label>
            <label>Rate per unit (₹)<input name="rate" type="number" min="0.01" step="0.01" required></label>
            <label>Request date<input name="request_date" type="date" min="<?= h(date('Y-m-d')) ?>" value="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" required></label>
            <label>Confirmation deadline<input name="cutoff_at" type="datetime-local" value="<?= h(date('Y-m-d\TH:i', strtotime('today 20:00'))) ?>" required></label>
            <label>Pickup time<input name="pickup_at" type="datetime-local" value="<?= h(date('Y-m-d\TH:i', strtotime('tomorrow 06:00'))) ?>" required></label>
            <label>Pickup location<input name="pickup_location" maxlength="190" required></label>
            <button type="submit" class="btn btn-primary">Create request</button>
        </form>
        <p class="fp-note">Requests appear only in the selected farmer's portal.</p>
    </section>
</div>

<section class="fp-panel">
    <h2>Farmer portal access</h2>
    <div class="proc-table-wrap">
        <table class="proc-table">
            <thead><tr><th>Farmer</th><th>Village</th><th>Portal mobile</th><th>Products</th><th>Access</th></tr></thead>
            <tbody>
            <?php foreach ($farmers as $farmer): if ($farmer['mobile'] === null) continue; ?>
                <tr>
                    <td><?= h($farmer['name']) ?></td>
                    <td><?= h($farmer['village'] ?: '—') ?></td>
                    <td><?= h($farmer['mobile']) ?></td>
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
                    <td><?= h($item['name_en']) ?><br><?= h($item['requested_qty']) ?> <?= h($item['unit']) ?> @ ₹<?= h($item['rate']) ?></td>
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
const farmerSelect = document.getElementById('fpFarmerSelect');
const productSelect = document.getElementById('fpProductSelect');
if (farmerSelect && productSelect) {
    farmerSelect.addEventListener('change', function () {
        const selectedFarmer = this.value;
        Array.from(productSelect.options).forEach(function (option, index) {
            if (index === 0) return;
            option.hidden = option.dataset.farmer !== selectedFarmer;
            if (option.hidden && option.selected) productSelect.value = '';
        });
    });
    farmerSelect.dispatchEvent(new Event('change'));
}
</script>
<?php include __DIR__ . '/includes/admin_footer.php'; ?>
