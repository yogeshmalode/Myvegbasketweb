<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
$page_title = 'Delivery Riders';

// Handle new rider POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_rider'])) {
    require_csrf();
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $vehicle = trim($_POST['vehicle'] ?? '');
    $darkStoreId = (int)($_POST['dark_store_id'] ?? 0) ?: null;
    $employmentType = $_POST['employment_type'] ?? '';
    if (!in_array($employmentType, ['full_time', 'part_time', 'gig'], true)) {
        $_SESSION['flash'] = ['type'=>'error','message'=>'Choose permanent, part-time, or gig as the rider type before creating the account.'];
        redirect('riders.php');
    }
    if ($name === '') {
        $_SESSION['flash'] = ['type'=>'error','message'=>'Rider name is required.'];
        redirect('riders.php');
    }
    $phone = preg_replace('/\D+/', '', trim((string)($phone ?? '')));
    $pin = trim((string)($_POST['pin'] ?? ''));
    if ($phone === '') {
        $_SESSION['flash'] = ['type'=>'error','message'=>'Phone is required for rider login.'];
        redirect('riders.php');
    }
    $duplicatePhone = $pdo->prepare('SELECT id FROM riders WHERE phone = ? LIMIT 1');
    $duplicatePhone->execute([$phone]);
    if ($duplicatePhone->fetchColumn()) {
        $_SESSION['flash'] = ['type'=>'error','message'=>'A rider account already uses this phone number. Set/reset that rider’s PIN instead of creating a duplicate.'];
        redirect('riders.php');
    }
    if (!preg_match('/^\d{4,6}$/', $pin)) {
        $_SESSION['flash'] = ['type'=>'error','message'=>'Set a 4-6 digit PIN so the rider can sign in.'];
        redirect('riders.php');
    }
    $pinHash = password_hash($pin, PASSWORD_DEFAULT);
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('INSERT INTO riders (name, phone, vehicle, password_hash, pin_code, is_active, dark_store_id) VALUES (?, ?, ?, ?, ?, 1, ?)');
        $st->execute([$name, $phone, $vehicle ?: null, $pinHash, null, $darkStoreId]);
        $riderId = (int)$pdo->lastInsertId();
        $isGig = $employmentType === 'gig';
        $saveCompensation = $pdo->prepare("INSERT INTO worker_compensation
            (worker_type, worker_id, employment_type, pay_mode, shift_work_minutes, break_minutes, updated_by)
            VALUES ('rider', ?, ?, ?, ?, ?, ?)");
        $saveCompensation->execute([
            $riderId,
            $employmentType,
            $isGig ? 'per_km' : 'attendance_only',
            $employmentType === 'part_time' ? 240 : 480,
            $employmentType === 'part_time' ? 30 : ($isGig ? 0 : 60),
            (int)($_SESSION['admin_id'] ?? 0),
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Rider account creation failed: ' . $e->getMessage());
        $_SESSION['flash'] = ['type'=>'error','message'=>'Could not create rider account. No account was created; please try again.'];
        redirect('riders.php');
    }
    $_SESSION['flash'] = ['type'=>'success','message'=>'Rider added. Use phone + PIN to login.'];
    redirect('riders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_rider_pin'])) {
    require_csrf();
    $riderId = (int)($_POST['rider_id'] ?? 0);
    $pin = trim((string)($_POST['pin'] ?? ''));
    if ($riderId <= 0) {
        $_SESSION['flash'] = ['type'=>'error','message'=>'Choose a valid rider account.'];
    } elseif (!preg_match('/^\d{4,6}$/', $pin)) {
        $_SESSION['flash'] = ['type'=>'error','message'=>'PIN must contain 4 to 6 digits.'];
    } else {
        $riderExists = $pdo->prepare('SELECT id FROM riders WHERE id = ?');
        $riderExists->execute([$riderId]);
        if (!$riderExists->fetchColumn()) {
            $_SESSION['flash'] = ['type'=>'error','message'=>'Rider account not found.'];
        } else {
            $savePin = $pdo->prepare('UPDATE riders SET password_hash = ?, pin_code = NULL WHERE id = ?');
            $savePin->execute([password_hash($pin, PASSWORD_DEFAULT), $riderId]);
            $_SESSION['flash'] = ['type'=>'success','message'=>'Rider PIN saved. The rider can now sign in with their phone number and this PIN.'];
        }
    }
    redirect('riders.php');
}

// Handle availability/dark-store update for an existing rider
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_rider'])) {
    require_csrf();
    $riderId = (int)($_POST['rider_id'] ?? 0);
    $darkStoreId = (int)($_POST['dark_store_id'] ?? 0) ?: null;
    $availability = in_array($_POST['availability_status'] ?? '', ['available','busy','offline'], true) ? $_POST['availability_status'] : 'available';
    if ($riderId > 0) {
        $st = $pdo->prepare('UPDATE riders SET dark_store_id = ?, availability_status = ? WHERE id = ?');
        $st->execute([$darkStoreId, $availability, $riderId]);
        $queuedOrderId = $availability === 'available'
            ? auto_assign_next_order_to_rider($pdo, $riderId)
            : null;
        $_SESSION['flash'] = [
            'type' => 'success',
            'message' => $queuedOrderId
                ? 'Rider updated and order #' . (int)$queuedOrderId . ' automatically assigned.'
                : 'Rider updated.',
        ];
    }
    redirect('riders.php');
}

$riders = $pdo->query("SELECT r.*, ds.name AS dark_store_name, compensation.employment_type
    FROM riders r
    LEFT JOIN dark_stores ds ON ds.id = r.dark_store_id
    LEFT JOIN worker_compensation compensation
      ON compensation.worker_type = 'rider' AND compensation.worker_id = r.id
    ORDER BY r.name")->fetchAll();
$darkStores = $pdo->query('SELECT id, name FROM dark_stores WHERE is_active = 1 ORDER BY name')->fetchAll();
include __DIR__ . '/includes/admin_header.php';
?>
<div class="section-head"><h2>Delivery Riders</h2><p>Manage rider accounts, login access, availability, and delivery store. Riders sign in at <a href="../delivery/login.php" target="_blank" rel="noopener">Rider Login</a>.</p></div>
<?php if(!empty($_SESSION['flash'])){ echo '<div class="alert alert-'.h($_SESSION['flash']['type']).'">'.h($_SESSION['flash']['message']).'</div>'; unset($_SESSION['flash']); } ?>
<div class="riders-page">
  <details class="rider-add-panel">
    <summary>Add rider</summary>
    <div class="rider-add-body">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="add_rider" value="1">
        <div class="rider-add-fields">
          <div class="form-group"><label>Name</label><input name="name" required></div>
          <div class="form-group"><label>Phone</label><input name="phone" required></div>
          <div class="form-group"><label for="riderEmploymentType">Worker type <span aria-hidden="true">*</span></label>
            <select name="employment_type" id="riderEmploymentType" required>
              <option value="">Select permanent, part-time, or gig</option>
              <option value="full_time">Permanent / full-time</option>
              <option value="part_time">Part-time</option>
              <option value="gig">Gig rider</option>
            </select>
          </div>
          <div class="form-group"><label>Vehicle</label><input name="vehicle"></div>
          <div class="form-group"><label>Dark Store</label>
            <select name="dark_store_id">
              <option value="">— None —</option>
              <?php foreach($darkStores as $ds): ?><option value="<?= $ds['id'] ?>"><?= h($ds['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label>Login PIN</label><input name="pin" type="password" inputmode="numeric" pattern="[0-9]{4,6}" minlength="4" maxlength="6" required placeholder="4-6 digits"></div>
        </div>
        <div class="rider-add-submit"><button class="btn btn-primary">Create rider account</button></div>
      </form>
    </div>
  </details>
  <div class="riders-table-wrap">
    <div class="table-wrap"><table><thead><tr><th>#</th><th>Name</th><th>Phone</th><th>Worker type</th><th>Vehicle</th><th>Login PIN</th><th>Dark Store</th><th>Availability</th><th>Active</th></tr></thead><tbody>
      <?php foreach($riders as $r): ?>
        <?php $availability = $r['availability_status'] ?? 'available'; ?>
        <?php if (!in_array($availability, ['available', 'busy', 'offline'], true)) $availability = 'available'; ?>
        <tr>
          <td><?= $r['id'] ?></td>
          <td><?= h($r['name']) ?></td>
          <td><?= h($r['phone']) ?></td>
          <td><?= h([
            'full_time' => 'Permanent / full-time',
            'part_time' => 'Part-time',
            'gig' => 'Gig',
          ][$r['employment_type'] ?? ''] ?? 'Not set') ?></td>
          <td><?= h($r['vehicle']) ?></td>
          <td>
            <strong><?= !empty($r['password_hash']) || !empty($r['pin_code']) ? 'Set' : 'Not set' ?></strong>
            <form method="post" style="display:flex;gap:5px;align-items:center;margin-top:5px;">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="set_rider_pin" value="1">
              <input type="hidden" name="rider_id" value="<?= (int)$r['id'] ?>">
              <input name="pin" type="password" inputmode="numeric" pattern="[0-9]{4,6}" minlength="4" maxlength="6" autocomplete="new-password" required placeholder="New PIN" aria-label="Set or reset PIN for <?= h($r['name']) ?>" style="width:92px;min-height:30px;">
              <button type="submit" class="btn" style="padding:5px 7px;">Save</button>
            </form>
          </td>
          <td>
            <form method="post" style="display:flex; gap:6px; align-items:center;">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="update_rider" value="1">
              <input type="hidden" name="rider_id" value="<?= $r['id'] ?>">
              <select name="dark_store_id" onchange="this.form.submit()" style="min-height:30px;">
                <option value="">— None —</option>
                <?php foreach($darkStores as $ds): ?>
                  <option value="<?= $ds['id'] ?>" <?= (int)($r['dark_store_id'] ?? 0) === (int)$ds['id'] ? 'selected' : '' ?>><?= h($ds['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="hidden" name="availability_status" value="<?= h($availability) ?>">
            </form>
          </td>
          <td>
            <form method="post">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="update_rider" value="1">
              <input type="hidden" name="rider_id" value="<?= $r['id'] ?>">
              <input type="hidden" name="dark_store_id" value="<?= (int)($r['dark_store_id'] ?? 0) ?>">
              <select class="rider-availability-select availability-<?= h($availability) ?>" name="availability_status" onchange="this.form.submit()">
                <?php foreach(['available'=>'Available','busy'=>'Busy','offline'=>'Offline'] as $val=>$label): ?>
                  <option value="<?= $val ?>" <?= $availability === $val ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          </td>
          <td><?= $r['is_active'] ? 'Yes' : 'No' ?></td>
        </tr>
      <?php endforeach; if(empty($riders)) echo '<tr><td colspan="9" style="text-align:center;color:#5B6656;">No riders yet.</td></tr>'; ?>
    </tbody></table></div>
  </div>
</div>
<?php include __DIR__ . '/includes/admin_footer.php'; ?>