<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
if (is_tenant_request()) {
    http_response_code(404);
    exit('Mandi rates are unavailable.');
}

$page_title = 'Local Mandi Rates';
$errors = [];
$flash = $_SESSION['mandi_rates_flash'] ?? '';
unset($_SESSION['mandi_rates_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf($_POST['csrf_token'] ?? null);
    try {
        $market = trim((string) ($_POST['market_name'] ?? ''));
        $crop = trim((string) ($_POST['crop_name'] ?? ''));
        $unit = trim((string) ($_POST['unit'] ?? 'क्विंटल'));
        $rateDate = trim((string) ($_POST['rate_date'] ?? ''));
        $minPrice = filter_var($_POST['min_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $maxPrice = filter_var($_POST['max_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $modalPrice = filter_var($_POST['modal_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $date = DateTime::createFromFormat('!Y-m-d', $rateDate);

        if ($market === '' || strlen($market) > 120 || $crop === '' || strlen($crop) > 150
            || $unit === '' || strlen($unit) > 30 || !$date || $date->format('Y-m-d') !== $rateDate
            || $minPrice === false || $maxPrice === false || $modalPrice === false
            || $minPrice < 0 || $maxPrice < $minPrice
            || $modalPrice < $minPrice || $modalPrice > $maxPrice) {
            throw new InvalidArgumentException('बाजारभावाची माहिती तपासा. / Check the market rate details.');
        }

        $statement = $pdo->prepare(
            'INSERT INTO mandi_rates
                (market_name, crop_name, min_price, max_price, modal_price, unit, rate_date, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                min_price = VALUES(min_price),
                max_price = VALUES(max_price),
                modal_price = VALUES(modal_price),
                created_by = VALUES(created_by),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            $market,
            $crop,
            $minPrice,
            $maxPrice,
            $modalPrice,
            $unit,
            $rateDate,
            (int) ($_SESSION['admin_id'] ?? 0) ?: null,
        ]);
        $_SESSION['mandi_rates_flash'] = 'दर जतन झाले. / Mandi rate saved.';
        header('Location: mandi_rates.php', true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($exception instanceof PDOException) {
            error_log('Mandi rate save failed: ' . $exception->getMessage());
            $errors[] = 'दर जतन झाले नाहीत. Migration तपासा आणि पुन्हा प्रयत्न करा.';
        } else {
            $errors[] = $exception->getMessage();
        }
    }
}

try {
    $rates = $pdo->query(
        'SELECT market_name, crop_name, min_price, max_price, modal_price, unit, rate_date, updated_at
         FROM mandi_rates
         ORDER BY rate_date DESC, market_name, crop_name
         LIMIT 100'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log('Mandi rates could not be loaded: ' . $exception->getMessage());
    $rates = [];
    $errors[] = 'Mandi rates table is missing. Import migration_mandi_rates.sql first.';
}

include __DIR__ . '/includes/admin_header.php';
?>
<style>
.mandi-admin{max-width:1080px;margin:18px auto;padding:0 12px}
.mandi-admin-card{margin:14px 0;padding:20px;border:1px solid #e1e9e3;border-radius:14px;background:#fff;box-shadow:0 3px 14px rgba(28,60,39,.06)}
.mandi-admin-form{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));align-items:end;gap:12px}
.mandi-admin-form label{display:grid;min-width:0;gap:5px;font-weight:650}
.mandi-admin-form input{box-sizing:border-box;width:100%;min-height:42px;padding:8px 10px;border:1px solid #d6e2d9;border-radius:8px}
.mandi-admin-form button{grid-column:1/-1;width:fit-content}
.mandi-admin-note{margin:10px 0;padding:10px 12px;border-radius:8px;background:#edf7ef;color:#245a37}
.mandi-admin-note.error{background:#fff0ed;color:#8f2f25}
.mandi-rates-table{width:100%;border-collapse:collapse}
.mandi-rates-table th,.mandi-rates-table td{padding:10px;border-bottom:1px solid #e9eee9;text-align:left;white-space:nowrap}
.mandi-rates-table th{background:#f3f8f3;color:#234c31}
@media(max-width:760px){.mandi-admin-form{grid-template-columns:repeat(2,minmax(0,1fr))}.mandi-rates-table th,.mandi-rates-table td{padding:8px;font-size:.84rem}}
@media(max-width:480px){.mandi-admin-form{grid-template-columns:minmax(0,1fr)}.mandi-admin-form button{grid-column:auto;width:100%}}
</style>
<div class="page-header"><div><h1>Local Mandi Rates / स्थानिक बाजारभाव</h1><p>Add or update today's local rates. Same market, crop, unit and date updates the existing row.</p></div></div>
<div class="mandi-admin">
    <?php foreach ($errors as $error): ?><div class="mandi-admin-note error" role="alert"><?= h($error) ?></div><?php endforeach; ?>
    <?php if ($flash): ?><div class="mandi-admin-note" role="status"><?= h($flash) ?></div><?php endif; ?>
    <section class="mandi-admin-card">
        <h2>Add / Update Rate · दर भरा</h2>
        <form method="post" class="mandi-admin-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <label>Market / बाजार<input name="market_name" maxlength="120" placeholder="Pune / पुणे" required></label>
            <label>Crop / पीक<input name="crop_name" maxlength="150" placeholder="टोमॅटो / Tomato" required></label>
            <label>Min price ₹ / किमान दर<input name="min_price" type="number" min="0" step="0.01" required></label>
            <label>Max price ₹ / कमाल दर<input name="max_price" type="number" min="0" step="0.01" required></label>
            <label>Modal price ₹ / सर्वसाधारण दर<input name="modal_price" type="number" min="0" step="0.01" required></label>
            <label>Unit / एकक<input name="unit" maxlength="30" value="क्विंटल" required></label>
            <label>Date / तारीख<input name="rate_date" type="date" value="<?= h(date('Y-m-d')) ?>" required></label>
            <button type="submit" class="btn btn-primary">Save rate / दर जतन करा</button>
        </form>
    </section>
    <section class="mandi-admin-card">
        <h2>Recent rates / अलीकडील दर</h2>
        <div class="proc-table-wrap"><table class="mandi-rates-table">
            <thead><tr><th>Date</th><th>Market</th><th>Crop</th><th>Min ₹</th><th>Max ₹</th><th>Modal ₹</th><th>Unit</th></tr></thead>
            <tbody>
            <?php foreach ($rates as $rate): ?><tr>
                <td><?= h(date('d M Y', strtotime($rate['rate_date']))) ?></td><td><?= h($rate['market_name']) ?></td><td><?= h($rate['crop_name']) ?></td>
                <td><?= h(number_format((float) $rate['min_price'], 2)) ?></td><td><?= h(number_format((float) $rate['max_price'], 2)) ?></td>
                <td><strong><?= h(number_format((float) $rate['modal_price'], 2)) ?></strong></td><td><?= h($rate['unit']) ?></td>
            </tr><?php endforeach; ?>
            <?php if (!$rates): ?><tr><td colspan="7">No rates available yet.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
</div>
<?php include __DIR__ . '/includes/admin_footer.php'; ?>
