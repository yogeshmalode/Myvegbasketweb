<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$message = '';
$isError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        farmer_post_csrf();
        $name = trim((string) ($_POST['name'] ?? ''));
        $village = trim((string) ($_POST['village'] ?? ''));
        $upi = trim((string) ($_POST['upi_id'] ?? ''));
        $bankName = trim((string) ($_POST['bank_name'] ?? ''));
        $bankAccount = preg_replace('/\s+/', '', (string) ($_POST['bank_account'] ?? ''));
        $ifsc = strtoupper(trim((string) ($_POST['bank_ifsc'] ?? '')));
        if ($name === '' || strlen($name) > 150 || strlen($village) > 120 || strlen($upi) > 190 || strlen($bankName) > 120 || strlen($bankAccount) > 64) {
            throw new InvalidArgumentException('कृपया माहिती तपासा.');
        }
        if ($ifsc !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
            throw new InvalidArgumentException('IFSC कोड योग्य नाही.');
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE farmers SET name = ?, village = ? WHERE id = ?');
        $stmt->execute([$name, $village !== '' ? $village : null, $farmerId]);
        $stmt = $pdo->prepare(
            'UPDATE farmer_portal_accounts SET upi_id = ?, bank_name = ?, bank_account = ?, bank_ifsc = ? WHERE farmer_id = ?'
        );
        $stmt->execute([
            $upi !== '' ? $upi : null,
            $bankName !== '' ? $bankName : null,
            $bankAccount !== '' ? $bankAccount : null,
            $ifsc !== '' ? $ifsc : null,
            $farmerId,
        ]);
        $pdo->commit();
        $message = $language === 'mr' ? 'माहिती जतन झाली.' : 'Your profile has been saved.';
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $isError = true;
        $message = $exception instanceof PDOException
            ? ($language === 'mr' ? 'माहिती जतन करता आली नाही.' : 'Could not save your profile.')
            : $exception->getMessage();
    }
}

$stmt = $pdo->prepare(
    'SELECT f.name, f.village, f.phone, a.email, a.upi_id, a.bank_name, a.bank_account, a.bank_ifsc
     FROM farmers f JOIN farmer_portal_accounts a ON a.farmer_id = f.id
     WHERE f.id = ? AND a.active = 1'
);
$stmt->execute([$farmerId]);
$profile = $stmt->fetch();
if (!$profile) {
    http_response_code(404);
    exit('Farmer profile not found.');
}
$stmt = $pdo->prepare(
    'SELECT p.id, p.name_mr, p.name_en, p.unit
     FROM farmer_portal_farmer_products fp
     JOIN farmer_portal_products p ON p.id = fp.product_id
     WHERE fp.farmer_id = ? AND p.active = 1 ORDER BY p.name_en'
);
$stmt->execute([$farmerId]);
$products = $stmt->fetchAll();
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'माझी माहिती' : 'My profile');
?>
<?php if ($message): ?><div class="farmer-notice<?= $isError ? ' farmer-error' : '' ?>" role="status"><?= h($message) ?></div><?php endif; ?>
<section class="farmer-panel">
    <div class="farmer-section-heading">
        <span class="farmer-product-icon" aria-hidden="true">👤</span>
        <div>
            <p class="farmer-eyebrow"><?= $language === 'mr' ? 'माझे खाते' : 'MY ACCOUNT' ?></p>
            <h2><?= $language === 'mr' ? 'तुमची माहिती' : 'Your details' ?></h2>
        </div>
    </div>
    <form method="post" class="farmer-form">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <label><?= $language === 'mr' ? 'नाव' : 'Name' ?><input name="name" maxlength="150" value="<?= h($profile['name']) ?>" required></label>
        <label><?= $language === 'mr' ? 'गाव' : 'Village' ?><input name="village" maxlength="120" value="<?= h($profile['village'] ?? '') ?>"></label>
        <label><?= $language === 'mr' ? 'लॉग इन ईमेल (बदलण्यासाठी व्यवस्थापकांशी संपर्क करा)' : 'Login email (contact the manager to change it)' ?><input type="email" value="<?= h($profile['email']) ?>" readonly></label>
        <label><?= $language === 'mr' ? 'मोबाईल नंबर' : 'Mobile number' ?><input value="<?= h($profile['phone'] ?? '') ?>" readonly></label>
        <label>UPI ID<input name="upi_id" maxlength="190" value="<?= h($profile['upi_id'] ?? '') ?>"></label>
        <label><?= $language === 'mr' ? 'बँकेचे नाव' : 'Bank name' ?><input name="bank_name" maxlength="120" value="<?= h($profile['bank_name'] ?? '') ?>"></label>
        <label><?= $language === 'mr' ? 'खाते क्रमांक' : 'Account number' ?><input name="bank_account" inputmode="numeric" maxlength="64" value="<?= h($profile['bank_account'] ?? '') ?>"></label>
        <label>IFSC<input name="bank_ifsc" maxlength="11" autocapitalize="characters" value="<?= h($profile['bank_ifsc'] ?? '') ?>"></label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'माहिती जतन करा' : 'Save profile' ?></button>
    </form>
</section>
<section class="farmer-panel">
    <div class="farmer-section-heading">
        <span class="farmer-product-icon" aria-hidden="true">🌿</span>
        <div>
            <p class="farmer-eyebrow"><?= $language === 'mr' ? 'उत्पादन यादी' : 'PRODUCT LIST' ?></p>
            <h2><?= $language === 'mr' ? 'मी पुरवू शकणारी उत्पादने' : 'Products I can supply' ?></h2>
        </div>
    </div>
    <?php if (!$products): ?><p><?= $language === 'mr' ? 'माहिती उपलब्ध नाही. व्यवस्थापकांशी संपर्क करा.' : 'No products listed. Contact the manager.' ?></p><?php endif; ?>
    <ul><?php foreach ($products as $product): ?><li><?= h(farmer_product_name($product)) ?> (<?= h($product['unit']) ?>)</li><?php endforeach; ?></ul>
</section>
<?php farmer_page_end(); ?>
