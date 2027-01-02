<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$errors = [];
$flash = $_SESSION['farmer_notice'] ?? '';
unset($_SESSION['farmer_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        farmer_post_csrf();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'add_crop') {
            $cropName = trim((string) ($_POST['crop_name'] ?? ''));
            $plotName = trim((string) ($_POST['plot_name'] ?? ''));
            $area = filter_var($_POST['area'] ?? null, FILTER_VALIDATE_FLOAT);
            $areaUnit = (string) ($_POST['area_unit'] ?? 'acre');
            $sowingDate = trim((string) ($_POST['sowing_date'] ?? ''));
            $harvestDate = trim((string) ($_POST['expected_harvest_date'] ?? ''));
            if ($cropName === '' || strlen($cropName) > 120 || $plotName === '' || strlen($plotName) > 120
                || $area === false || $area <= 0 || !in_array($areaUnit, ['acre', 'hectare', 'guntha'], true)) {
                throw new InvalidArgumentException('पीक, प्लॉट आणि योग्य क्षेत्र भरा. / Enter crop, plot and valid area.');
            }
            foreach (['sowingDate' => $sowingDate, 'harvestDate' => $harvestDate] as $date) {
                if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    throw new InvalidArgumentException('तारीख योग्य भरा. / Enter valid dates.');
                }
            }
            $pdo->prepare(
                "INSERT INTO farmer_app_crop_batches
                    (farmer_id, crop_name, plot_name, area, area_unit, sowing_date, expected_harvest_date)
                 VALUES (?, ?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''))"
            )->execute([$farmerId, $cropName, $plotName, $area, $areaUnit, $sowingDate, $harvestDate]);
            $_SESSION['farmer_notice'] = 'पीक नोंदवले. / Crop saved.';
        } elseif ($action === 'add_activity') {
            $cropId = filter_var($_POST['crop_batch_id'] ?? null, FILTER_VALIDATE_INT);
            $type = (string) ($_POST['activity_type'] ?? '');
            $date = trim((string) ($_POST['activity_date'] ?? ''));
            $inputName = trim((string) ($_POST['input_name'] ?? ''));
            $quantityRaw = trim((string) ($_POST['quantity'] ?? ''));
            $quantity = $quantityRaw === '' ? null : filter_var($quantityRaw, FILTER_VALIDATE_FLOAT);
            $unit = trim((string) ($_POST['quantity_unit'] ?? ''));
            $cost = filter_var($_POST['cost'] ?? null, FILTER_VALIDATE_FLOAT);
            $reminder = trim((string) ($_POST['next_reminder_date'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $types = ['spray', 'fertilizer', 'seed', 'labor', 'machinery', 'irrigation', 'other'];
            if (!$cropId || !in_array($type, $types, true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                || $inputName === '' || strlen($inputName) > 160 || $cost === false || $cost < 0
                || ($quantityRaw !== '' && ($quantity === false || $quantity <= 0))
                || strlen($unit) > 30 || ($reminder !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $reminder))
                || strlen($notes) > 2000) {
                throw new InvalidArgumentException('नोंद तपासा आणि पुन्हा प्रयत्न करा. / Check the activity details and retry.');
            }
            $ownerCheck = $pdo->prepare('SELECT id FROM farmer_app_crop_batches WHERE id = ? AND farmer_id = ?');
            $ownerCheck->execute([$cropId, $farmerId]);
            if (!$ownerCheck->fetchColumn()) {
                throw new InvalidArgumentException('हे पीक सापडले नाही. / Crop not found.');
            }
            $pdo->prepare(
                "INSERT INTO farmer_app_activities
                    (farmer_id, crop_batch_id, activity_type, activity_date, input_name, quantity, quantity_unit, cost, next_reminder_date, notes)
                 VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, ''), ?, NULLIF(?, ''), NULLIF(?, ''))"
            )->execute([$farmerId, $cropId, $type, $date, $inputName, $quantity, $unit, $cost, $reminder, $notes]);
            $_SESSION['farmer_notice'] = 'खर्च / कामाची नोंद जतन झाली. / Farm activity saved.';
        } elseif ($action === 'add_sale') {
            $cropId = filter_var($_POST['crop_batch_id'] ?? null, FILTER_VALIDATE_INT);
            $date = trim((string) ($_POST['harvest_date'] ?? ''));
            $harvested = filter_var($_POST['quantity_harvested'] ?? null, FILTER_VALIDATE_FLOAT);
            $sold = filter_var($_POST['quantity_sold'] ?? null, FILTER_VALIDATE_FLOAT);
            $unit = trim((string) ($_POST['quantity_unit'] ?? 'kg'));
            $rate = filter_var($_POST['rate_per_unit'] ?? null, FILTER_VALIDATE_FLOAT);
            $received = filter_var($_POST['amount_received'] ?? null, FILTER_VALIDATE_FLOAT);
            $buyer = trim((string) ($_POST['buyer_name'] ?? ''));
            $market = trim((string) ($_POST['market_name'] ?? ''));
            if (!$cropId || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $harvested === false || $harvested < 0
                || $sold === false || $sold <= 0 || $sold > $harvested || $rate === false || $rate < 0
                || $received === false || $received < 0 || $received > ($sold * $rate) + 0.01
                || $unit === '' || strlen($unit) > 30 || strlen($buyer) > 160 || strlen($market) > 160) {
                throw new InvalidArgumentException('विक्रीची माहिती तपासा. / Check sale details.');
            }
            $ownerCheck = $pdo->prepare('SELECT id FROM farmer_app_crop_batches WHERE id = ? AND farmer_id = ?');
            $ownerCheck->execute([$cropId, $farmerId]);
            if (!$ownerCheck->fetchColumn()) {
                throw new InvalidArgumentException('हे पीक सापडले नाही. / Crop not found.');
            }
            $total = round($sold * $rate, 2);
            $pdo->prepare(
                "INSERT INTO farmer_app_crop_sales
                    (farmer_id, crop_batch_id, harvest_date, quantity_harvested, quantity_sold, quantity_unit,
                     buyer_name, market_name, rate_per_unit, total_amount, amount_received)
                 VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?, ?, ?)"
            )->execute([$farmerId, $cropId, $date, $harvested, $sold, $unit, $buyer, $market, $rate, $total, $received]);
            $_SESSION['farmer_notice'] = 'विक्रीची नोंद जतन झाली. / Sale saved.';
        } else {
            throw new InvalidArgumentException('अवैध विनंती. / Invalid action.');
        }
        header('Location: ' . farmer_url('farm_management.php'), true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($exception instanceof PDOException) {
            error_log('Farmer farm-management write failed: ' . $exception->getMessage());
            $errors[] = 'नोंद जतन झाली नाही. पुन्हा प्रयत्न करा. / Could not save the record; please retry.';
        } else {
            $errors[] = $exception->getMessage();
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT c.id, c.crop_name, c.plot_name, c.area, c.area_unit, c.sowing_date, c.expected_harvest_date, c.status,
            COALESCE(a.expenses, 0) AS expenses, COALESCE(s.revenue, 0) AS revenue,
            COALESCE(s.received, 0) AS received
     FROM farmer_app_crop_batches c
     LEFT JOIN (
         SELECT crop_batch_id, SUM(cost) AS expenses
         FROM farmer_app_activities WHERE farmer_id = ? GROUP BY crop_batch_id
     ) a ON a.crop_batch_id = c.id
     LEFT JOIN (
         SELECT crop_batch_id, SUM(total_amount) AS revenue, SUM(amount_received) AS received
         FROM farmer_app_crop_sales WHERE farmer_id = ? GROUP BY crop_batch_id
     ) s ON s.crop_batch_id = c.id
     WHERE c.farmer_id = ?
     ORDER BY c.created_at DESC"
);
$stmt->execute([$farmerId, $farmerId, $farmerId]);
$crops = $stmt->fetchAll();
$farmExpenses = array_sum(array_map(function ($crop) { return (float) $crop['expenses']; }, $crops));
$farmRevenue = array_sum(array_map(function ($crop) { return (float) $crop['revenue']; }, $crops));
$farmNet = $farmRevenue - $farmExpenses;
$shareLines = [$language === 'mr' ? 'माझा शेती हिशोब' : 'My farm summary'];
foreach ($crops as $crop) {
    $cropNet = (float) $crop['revenue'] - (float) $crop['expenses'];
    $shareLines[] = $crop['crop_name'] . ' (' . $crop['plot_name'] . '): खर्च ₹'
        . number_format((float) $crop['expenses'], 2) . ', उत्पन्न ₹'
        . number_format((float) $crop['revenue'], 2) . ', नफा/तोटा ₹' . number_format($cropNet, 2);
}
$shareLines[] = 'एकूण खर्च ₹' . number_format($farmExpenses, 2)
    . ' · एकूण उत्पन्न ₹' . number_format($farmRevenue, 2)
    . ' · निव्वळ ₹' . number_format($farmNet, 2);
$whatsAppUrl = 'https://wa.me/?text=' . rawurlencode(implode("\n", $shareLines));
$stmt = $pdo->prepare(
    "SELECT a.activity_type, a.activity_date, a.input_name, a.quantity, a.quantity_unit, a.cost, a.next_reminder_date, c.crop_name
     FROM farmer_app_activities a
     JOIN farmer_app_crop_batches c ON c.id = a.crop_batch_id AND c.farmer_id = a.farmer_id
     WHERE a.farmer_id = ?
     ORDER BY a.activity_date DESC, a.id DESC LIMIT 50"
);
$stmt->execute([$farmerId]);
$activities = $stmt->fetchAll();
$token = csrf_token();
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'शेतीचा हिशोब' : 'Farm Khata');
?>
<?php foreach ($errors as $error): ?><div class="farmer-notice farmer-error" role="alert"><?= h($error) ?></div><?php endforeach; ?>
<?php if ($flash): ?><div class="farmer-notice" role="status"><?= h($flash) ?></div><?php endif; ?>
<div class="farmer-grid">
    <section class="farmer-panel">
        <h2>🌱 <?= $language === 'mr' ? 'नवीन पीक / प्लॉट' : 'Add crop / plot' ?></h2>
        <form method="post" class="farmer-form">
            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
            <input type="hidden" name="action" value="add_crop">
            <label><?= $language === 'mr' ? 'पीक' : 'Crop' ?><input name="crop_name" maxlength="120" required></label>
            <label><?= $language === 'mr' ? 'प्लॉटचे नाव' : 'Plot name' ?><input name="plot_name" maxlength="120" placeholder="Plot 1" required></label>
            <label><?= $language === 'mr' ? 'क्षेत्र' : 'Area' ?><input name="area" type="number" min="0.001" step="0.001" required></label>
            <label><?= $language === 'mr' ? 'क्षेत्राचे एकक' : 'Area unit' ?>
                <select name="area_unit"><option value="acre">Acre / एकर</option><option value="guntha">Guntha / गुंठा</option><option value="hectare">Hectare / हेक्टर</option></select>
            </label>
            <label><?= $language === 'mr' ? 'पेरणी तारीख' : 'Sowing date' ?><input name="sowing_date" type="date"></label>
            <label><?= $language === 'mr' ? 'अपेक्षित काढणी' : 'Expected harvest' ?><input name="expected_harvest_date" type="date"></label>
            <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'पीक जतन करा' : 'Save crop' ?></button>
        </form>
    </section>
    <?php if ($crops): ?>
    <section class="farmer-panel">
        <h2>🧾 <?= $language === 'mr' ? 'खर्च / फवारणी / खत नोंद' : 'Log expense / spray / fertilizer' ?></h2>
        <form method="post" class="farmer-form">
            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
            <input type="hidden" name="action" value="add_activity">
            <label><?= $language === 'mr' ? 'पीक' : 'Crop' ?><select name="crop_batch_id" required><?php foreach ($crops as $crop): ?><option value="<?= (int) $crop['id'] ?>"><?= h($crop['crop_name'] . ' · ' . $crop['plot_name']) ?></option><?php endforeach; ?></select></label>
            <label><?= $language === 'mr' ? 'नोंदीचा प्रकार' : 'Activity type' ?><select name="activity_type" required>
                <option value="spray">फवारणी / Spray</option><option value="fertilizer">खत / Fertilizer</option><option value="seed">बियाणे / Seed</option><option value="labor">मजुरी / Labor</option><option value="machinery">यंत्र / Machinery</option><option value="irrigation">सिंचन / Irrigation</option><option value="other">इतर / Other</option>
            </select></label>
            <label><?= $language === 'mr' ? 'तारीख' : 'Date' ?><input name="activity_date" type="date" value="<?= h(date('Y-m-d')) ?>" required></label>
            <label><?= $language === 'mr' ? 'औषध / खर्चाचे नाव' : 'Input / expense name' ?><input name="input_name" maxlength="160" required></label>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'प्रमाण' : 'Quantity' ?><input name="quantity" type="number" min="0.001" step="0.001"></label><label><?= $language === 'mr' ? 'एकक' : 'Unit' ?><input name="quantity_unit" maxlength="30" placeholder="ml, kg, bag"></label></div>
            <label><?= $language === 'mr' ? 'खर्च (₹)' : 'Cost (₹)' ?><input name="cost" type="number" min="0" step="0.01" value="0" required></label>
            <label><?= $language === 'mr' ? 'पुढील आठवण' : 'Next reminder' ?><input name="next_reminder_date" type="date"></label>
            <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'नोंद जतन करा' : 'Save activity' ?></button>
        </form>
    </section>
    <section class="farmer-panel">
        <h2>🧺 <?= $language === 'mr' ? 'काढणी / विक्री नोंद' : 'Log harvest / sale' ?></h2>
        <form method="post" class="farmer-form">
            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
            <input type="hidden" name="action" value="add_sale">
            <label><?= $language === 'mr' ? 'पीक' : 'Crop' ?><select name="crop_batch_id" required><?php foreach ($crops as $crop): ?><option value="<?= (int) $crop['id'] ?>"><?= h($crop['crop_name'] . ' · ' . $crop['plot_name']) ?></option><?php endforeach; ?></select></label>
            <label><?= $language === 'mr' ? 'काढणी तारीख' : 'Harvest date' ?><input name="harvest_date" type="date" value="<?= h(date('Y-m-d')) ?>" required></label>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'काढलेले प्रमाण' : 'Harvested qty' ?><input name="quantity_harvested" type="number" min="0" step="0.001" required></label><label><?= $language === 'mr' ? 'विकलेले प्रमाण' : 'Sold qty' ?><input name="quantity_sold" type="number" min="0.001" step="0.001" required></label></div>
            <label><?= $language === 'mr' ? 'प्रमाणाचे एकक' : 'Quantity unit' ?><input name="quantity_unit" maxlength="30" value="kg" required></label>
            <label><?= $language === 'mr' ? 'दर प्रति एकक (₹)' : 'Rate per unit (₹)' ?><input name="rate_per_unit" type="number" min="0" step="0.01" required></label>
            <label><?= $language === 'mr' ? 'मिळालेले पैसे (₹)' : 'Payment received (₹)' ?><input name="amount_received" type="number" min="0" step="0.01" value="0" required></label>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'खरेदीदार' : 'Buyer' ?><input name="buyer_name" maxlength="160"></label><label><?= $language === 'mr' ? 'बाजार' : 'Market' ?><input name="market_name" maxlength="160"></label></div>
            <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'विक्री जतन करा' : 'Save sale' ?></button>
        </form>
    </section>
    <?php endif; ?>
</div>
<section class="farmer-panel">
    <h2>📊 <?= $language === 'mr' ? 'पीकनिहाय नफा-तोटा' : 'Profit & loss by crop' ?></h2>
    <?php if ($crops): ?>
        <div class="farmer-pl-summary">
            <div><small><?= $language === 'mr' ? 'एकूण खर्च' : 'Total expenses' ?></small><strong>₹<?= h(number_format($farmExpenses, 2)) ?></strong></div>
            <div><small><?= $language === 'mr' ? 'एकूण उत्पन्न' : 'Total revenue' ?></small><strong>₹<?= h(number_format($farmRevenue, 2)) ?></strong></div>
            <div><small><?= $language === 'mr' ? 'निव्वळ नफा / तोटा' : 'Net profit / loss' ?></small><strong class="<?= $farmNet < 0 ? 'farmer-loss' : 'farmer-profit' ?>">₹<?= h(number_format($farmNet, 2)) ?></strong></div>
        </div>
        <div class="farmer-actions farmer-print-hide">
            <button class="btn btn-secondary" type="button" onclick="window.print()"><?= $language === 'mr' ? 'PDF / प्रिंट' : 'Print / save PDF' ?></button>
            <a class="btn btn-primary" href="<?= h($whatsAppUrl) ?>" target="_blank" rel="noopener"><?= $language === 'mr' ? 'WhatsApp वर शेअर करा' : 'Share on WhatsApp' ?></a>
        </div>
    <?php endif; ?>
    <?php if (!$crops): ?>
        <p><?= $language === 'mr' ? 'सुरुवात करण्यासाठी पहिले पीक नोंदवा.' : 'Add your first crop to start tracking farm records.' ?></p>
    <?php else: ?>
        <div class="proc-table-wrap"><table class="proc-table">
            <thead><tr><th><?= $language === 'mr' ? 'पीक / प्लॉट' : 'Crop / plot' ?></th><th><?= $language === 'mr' ? 'क्षेत्र' : 'Area' ?></th><th><?= $language === 'mr' ? 'एकूण खर्च' : 'Expenses' ?></th><th><?= $language === 'mr' ? 'विक्री उत्पन्न' : 'Revenue' ?></th><th><?= $language === 'mr' ? 'नफा / तोटा' : 'Profit / loss' ?></th></tr></thead>
            <tbody><?php foreach ($crops as $crop): $net = (float) $crop['revenue'] - (float) $crop['expenses']; ?>
                <tr><td><?= h($crop['crop_name']) ?><br><?= h($crop['plot_name']) ?></td><td><?= h($crop['area']) ?> <?= h($crop['area_unit']) ?></td><td>₹<?= h(number_format((float) $crop['expenses'], 2)) ?></td><td>₹<?= h(number_format((float) $crop['revenue'], 2)) ?></td><td><strong class="<?= $net < 0 ? 'farmer-loss' : 'farmer-profit' ?>">₹<?= h(number_format($net, 2)) ?></strong></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<section class="farmer-panel">
    <h2>🗓️ <?= $language === 'mr' ? 'अलीकडील नोंदी' : 'Recent activities' ?></h2>
    <?php if (!$activities): ?><p><?= $language === 'mr' ? 'नोंदी अजून नाहीत.' : 'No activity records yet.' ?></p>
    <?php else: ?><div class="proc-table-wrap"><table class="proc-table"><thead><tr><th><?= $language === 'mr' ? 'तारीख' : 'Date' ?></th><th><?= $language === 'mr' ? 'पीक' : 'Crop' ?></th><th><?= $language === 'mr' ? 'काम / साहित्य' : 'Activity / input' ?></th><th><?= $language === 'mr' ? 'प्रमाण' : 'Quantity' ?></th><th><?= $language === 'mr' ? 'खर्च' : 'Cost' ?></th><th><?= $language === 'mr' ? 'आठवण' : 'Reminder' ?></th></tr></thead><tbody><?php foreach ($activities as $activity): ?><tr><td><?= h(date('d M Y', strtotime($activity['activity_date']))) ?></td><td><?= h($activity['crop_name']) ?></td><td><?= h($activity['activity_type']) ?><br><?= h($activity['input_name']) ?></td><td><?= h($activity['quantity'] ?? '—') ?> <?= h($activity['quantity_unit'] ?? '') ?></td><td>₹<?= h(number_format((float) $activity['cost'], 2)) ?></td><td><?= $activity['next_reminder_date'] ? h(date('d M Y', strtotime($activity['next_reminder_date']))) : '—' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php farmer_page_end(); ?>
