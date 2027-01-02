<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
if (is_tenant_request()) {
    http_response_code(404);
    exit('Farmer marketplace is unavailable.');
}

$page_title = 'Farmer Marketplace Requirements';
$errors = [];
$flash = $_SESSION['farmer_app_requirement_flash'] ?? '';
unset($_SESSION['farmer_app_requirement_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf($_POST['csrf_token'] ?? null);
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'publish_requirement') {
            $title = trim((string) ($_POST['title'] ?? ''));
            $crop = trim((string) ($_POST['crop_name'] ?? ''));
            $quantity = filter_var($_POST['required_quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            $unit = trim((string) ($_POST['quantity_unit'] ?? ''));
            $rateInput = trim((string) ($_POST['rate'] ?? ''));
            $rate = $rateInput === '' ? null : filter_var($rateInput, FILTER_VALIDATE_FLOAT);
            $deliveryBy = trim((string) ($_POST['delivery_by'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            if ($title === '' || strlen($title) > 180 || $crop === '' || strlen($crop) > 120
                || $quantity === false || $quantity <= 0 || $unit === '' || strlen($unit) > 30
                || ($rateInput !== '' && ($rate === false || $rate < 0))
                || ($deliveryBy !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $deliveryBy))
                || strlen($description) > 3000) {
                throw new InvalidArgumentException('Enter valid requirement details.');
            }
            $pdo->beginTransaction();
            $pdo->prepare(
                "INSERT INTO farmer_app_listings
                    (farmer_id, owner_type, admin_id, listing_type, title, description, status)
                 VALUES (NULL, 'admin', ?, 'admin_requirement', ?, NULLIF(?, ''), 'published')"
            )->execute([(int) ($_SESSION['admin_id'] ?? 0), $title, $description]);
            $listingId = (int) $pdo->lastInsertId();
            $deliveryAt = $deliveryBy === '' ? null : str_replace('T', ' ', $deliveryBy) . ':00';
            $pdo->prepare(
                'INSERT INTO farmer_app_listing_requirements
                    (listing_id, crop_name, required_quantity, quantity_unit, offered_rate_per_unit, delivery_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$listingId, $crop, $quantity, $unit, $rate, $deliveryAt]);
            $pdo->commit();
            $_SESSION['farmer_app_requirement_flash'] = 'Marketplace requirement published to farmers.';
            header('Location: farmer_app_requirements.php', true, 303);
            exit;
        }
        if ($action === 'update_booking') {
            $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string) ($_POST['status'] ?? '');
            if (!$bookingId || !in_array($status, ['accepted', 'rejected', 'completed'], true)) {
                throw new InvalidArgumentException('Select a valid booking status.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT b.id, b.listing_id, b.quantity, l.status AS listing_status, r.required_quantity
                 FROM farmer_app_listing_bookings b
                 JOIN farmer_app_listings l ON l.id = b.listing_id
                 JOIN farmer_app_listing_requirements r ON r.listing_id = l.id
                 WHERE b.id = ? AND l.owner_type = 'admin' AND l.listing_type = 'admin_requirement'
                   AND b.status = 'pending'
                 FOR UPDATE"
            );
            $stmt->execute([(int) $bookingId]);
            $booking = $stmt->fetch();
            if (!$booking || $booking['listing_status'] !== 'published') {
                throw new RuntimeException('This booking is no longer available.');
            }
            if ($status === 'accepted') {
                $pdo->prepare('SELECT id FROM farmer_app_listings WHERE id = ? FOR UPDATE')
                    ->execute([(int) $booking['listing_id']]);
                if ($booking['quantity'] === null) {
                    throw new InvalidArgumentException('The farmer needs to confirm a supply quantity first.');
                }
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(quantity), 0)
                     FROM farmer_app_listing_bookings
                     WHERE listing_id = ? AND status = 'accepted' AND id <> ?"
                );
                $stmt->execute([(int) $booking['listing_id'], (int) $bookingId]);
                $alreadyAccepted = (float) $stmt->fetchColumn();
                if ($alreadyAccepted + (float) $booking['quantity'] > (float) $booking['required_quantity'] + 0.0005) {
                    throw new InvalidArgumentException('Accepting this quantity would exceed remaining demand.');
                }
            }
            $stmt = $pdo->prepare(
                "UPDATE farmer_app_listing_bookings b
                 JOIN farmer_app_listings l ON l.id = b.listing_id
                 SET b.status = ?
                 WHERE b.id = ? AND l.owner_type = 'admin' AND l.listing_type = 'admin_requirement'
                   AND b.status = 'pending'"
            );
            $stmt->execute([$status, (int) $bookingId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('This booking is no longer pending.');
            }
            if ($status === 'accepted') {
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(quantity), 0) FROM farmer_app_listing_bookings
                     WHERE listing_id = ? AND status = 'accepted'"
                );
                $stmt->execute([(int) $booking['listing_id']]);
                if ((float) $stmt->fetchColumn() >= (float) $booking['required_quantity'] - 0.0005) {
                    $pdo->prepare("UPDATE farmer_app_listings SET status = 'fulfilled' WHERE id = ? AND owner_type = 'admin'")
                        ->execute([(int) $booking['listing_id']]);
                    $pdo->prepare(
                        "UPDATE farmer_app_listing_bookings SET status = 'cancelled'
                         WHERE listing_id = ? AND status = 'pending'"
                    )->execute([(int) $booking['listing_id']]);
                }
            }
            $pdo->commit();
            $_SESSION['farmer_app_requirement_flash'] = 'Farmer response updated.';
            header('Location: farmer_app_requirements.php', true, 303);
            exit;
        }
        throw new InvalidArgumentException('Invalid action.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException) {
            error_log('Farmer marketplace admin action failed: ' . $exception->getMessage());
            $errors[] = 'Could not save requirement. Check the database migration and retry.';
        } else {
            $errors[] = $exception->getMessage();
        }
    }
}

$requirements = $pdo->query(
    "SELECT l.id, l.title, l.description, l.status, l.created_at,
            r.crop_name, r.required_quantity, r.quantity_unit, r.offered_rate_per_unit, r.delivery_by,
            COUNT(b.id) AS response_count
     FROM farmer_app_listings l
     JOIN farmer_app_listing_requirements r ON r.listing_id = l.id
     LEFT JOIN farmer_app_listing_bookings b ON b.listing_id = l.id
     WHERE l.owner_type = 'admin' AND l.listing_type = 'admin_requirement'
     GROUP BY l.id, l.title, l.description, l.status, l.created_at,
              r.crop_name, r.required_quantity, r.quantity_unit, r.offered_rate_per_unit, r.delivery_by
     ORDER BY l.created_at DESC LIMIT 100"
)->fetchAll();
$bookings = $pdo->query(
    "SELECT b.id, b.quantity, b.message, b.status, b.created_at,
            f.name AS farmer_name, f.village, l.title, r.crop_name, r.quantity_unit
     FROM farmer_app_listing_bookings b
     JOIN farmer_app_listings l ON l.id = b.listing_id
     JOIN farmer_app_listing_requirements r ON r.listing_id = l.id
     JOIN farmers f ON f.id = b.farmer_id
     WHERE l.owner_type = 'admin' AND l.listing_type = 'admin_requirement'
     ORDER BY b.created_at DESC LIMIT 200"
)->fetchAll();
include __DIR__ . '/includes/admin_header.php';
?>
<style>
.fa-req-panel{max-width:900px;margin:18px auto;padding:20px;border:1px solid #e1e8e2;border-radius:12px;background:#fff}
.fa-req-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
.fa-req-form label{display:grid;gap:5px;font-weight:600}
.fa-req-form input,.fa-req-form textarea{min-height:42px;width:100%;padding:8px 10px}
.fa-req-note{padding:10px 12px;border-radius:8px;background:#edf7ea;margin:10px 0}
.fa-req-note.error{background:#fff0ed;color:#8f2f25}
</style>
<div class="page-header"><div><h1>Farmer Marketplace Requirements</h1><p>Publish bulk demand and review farmer supply responses.</p></div></div>
<?php foreach ($errors as $error): ?><div class="fa-req-note error"><?= h($error) ?></div><?php endforeach; ?>
<?php if ($flash): ?><div class="fa-req-note"><?= h($flash) ?></div><?php endif; ?>
<section class="fa-req-panel">
    <h2>Publish buyer requirement</h2>
    <form method="post" class="fa-req-form">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="publish_requirement">
        <label>Post title<input name="title" maxlength="180" required></label>
        <label>Crop / produce<input name="crop_name" maxlength="120" required></label>
        <label>Required quantity<input name="required_quantity" type="number" min="0.001" step="0.001" required></label>
        <label>Unit<input name="quantity_unit" maxlength="30" value="quintal" required></label>
        <label>Offered rate per unit (optional)<input name="rate" type="number" min="0" step="0.01"></label>
        <label>Deliver by<input name="delivery_by" type="datetime-local"></label>
        <label style="grid-column:1/-1">Details<textarea name="description" rows="3" maxlength="3000"></textarea></label>
        <button type="submit" class="btn btn-primary">Publish requirement</button>
    </form>
</section>
<section class="fa-req-panel">
    <h2>Published requirements</h2>
    <div class="proc-table-wrap"><table class="proc-table"><thead><tr><th>Requirement</th><th>Quantity</th><th>Rate</th><th>Responses</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($requirements as $requirement): ?><tr><td><?= h($requirement['title']) ?><br><?= h($requirement['crop_name']) ?></td><td><?= h($requirement['required_quantity']) ?> <?= h($requirement['quantity_unit']) ?></td><td><?= $requirement['offered_rate_per_unit'] === null ? 'Negotiable' : '₹' . h(number_format((float) $requirement['offered_rate_per_unit'], 2)) ?></td><td><?= (int) $requirement['response_count'] ?></td><td><?= h(ucfirst($requirement['status'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$requirements): ?><tr><td colspan="5">No admin requirements published.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<section class="fa-req-panel">
    <h2>Farmer responses</h2>
    <div class="proc-table-wrap"><table class="proc-table"><thead><tr><th>Farmer</th><th>Requirement</th><th>Quantity offered</th><th>Message / status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($bookings as $booking): ?><tr>
        <td><?= h($booking['farmer_name']) ?><br><?= h($booking['village'] ?: '—') ?></td>
        <td><?= h($booking['title']) ?><br><?= h($booking['crop_name']) ?></td>
        <td><?= $booking['quantity'] === null ? '—' : h($booking['quantity']) . ' ' . h($booking['quantity_unit']) ?></td>
        <td><?= h($booking['message'] ?: '—') ?><br><?= h(ucfirst($booking['status'])) ?></td>
        <td><?php if ($booking['status'] === 'pending'): ?><form method="post" class="fa-req-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="update_booking"><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
            <button class="btn btn-primary" name="status" value="accepted" type="submit">Accept</button><button class="btn" name="status" value="rejected" type="submit">Decline</button>
        </form><?php else: ?>—<?php endif; ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$bookings): ?><tr><td colspan="5">No farmer responses yet.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php include __DIR__ . '/includes/admin_footer.php'; ?>
