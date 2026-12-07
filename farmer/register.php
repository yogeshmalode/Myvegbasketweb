<?php
require_once __DIR__ . '/bootstrap.php';

if (!empty($_SESSION['farmer_id']) && (int) ($_SESSION['farmer_auth_expires'] ?? 0) > time()) {
    header('Location: ' . farmer_url('requirements.php'), true, 303);
    exit;
}

$language = $_SESSION['farmer_language'] ?? 'mr';
$loadProducts = function () use ($pdo) {
    return $pdo->query(
        'SELECT p.id, p.name_mr, p.name_en, p.unit
         FROM farmer_portal_products p
         JOIN vegetables v ON v.id = p.vegetable_id
         WHERE p.active = 1 AND v.is_active = 1
         ORDER BY p.name_en'
    )->fetchAll();
};
$products = $loadProducts();
if (!$products) {
    $pdo->exec(
        "INSERT INTO farmer_portal_products (vegetable_id, name_mr, name_en, unit)
         SELECT v.id, LEFT(COALESCE(NULLIF(TRIM(v.name_mr), ''), v.name), 160), LEFT(v.name, 160), v.unit
         FROM vegetables v
         WHERE v.is_active = 1
         ON DUPLICATE KEY UPDATE vegetable_id = VALUES(vegetable_id)"
    );
    $products = $loadProducts();
}
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'शेतकरी नोंदणी' : 'Farmer registration');
?>
<section class="farmer-panel" style="max-width:560px;margin:0 auto">
    <div class="farmer-auth-banner">
        <span class="farmer-auth-mark" aria-hidden="true">🌱</span>
        <div>
            <p class="farmer-eyebrow"><?= $language === 'mr' ? 'शेतकरी म्हणून सहभागी व्हा' : 'JOIN AS A FARMER' ?></p>
            <p><?= $language === 'mr' ? 'ईमेल OTP पडताळल्यानंतर तुमचे खाते लगेच सुरू होईल.' : 'Your account activates as soon as your email code is verified.' ?></p>
        </div>
    </div>
    <div id="registerMessage" class="farmer-notice" role="status" hidden></div>
    <?php if (!$products): ?>
        <p class="farmer-notice farmer-error" role="alert"><?= $language === 'mr' ? 'नोंदणीसाठी सध्या उत्पादने उपलब्ध नाहीत. कृपया व्यवस्थापकांशी संपर्क करा.' : 'No products are available for registration. Please contact the manager.' ?></p>
    <?php endif; ?>
    <form id="farmerRegisterForm" class="farmer-form">
        <label><?= $language === 'mr' ? 'पूर्ण नाव' : 'Full name' ?>
            <input name="name" type="text" maxlength="150" autocomplete="name" required>
        </label>
        <label><?= $language === 'mr' ? 'गाव' : 'Village' ?>
            <input name="village" type="text" maxlength="150" autocomplete="address-level2">
        </label>
        <label><?= $language === 'mr' ? 'मोबाइल (ऐच्छिक)' : 'Mobile (optional)' ?>
            <input name="mobile" type="tel" inputmode="numeric" maxlength="16" autocomplete="tel">
        </label>
        <label>Email
            <input name="email" type="email" maxlength="190" autocomplete="email" required>
        </label>
        <label><?= $language === 'mr' ? 'पासवर्ड (किमान ८ अक्षरे)' : 'Password (at least 8 characters)' ?>
            <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
        </label>
        <fieldset>
            <legend><?= $language === 'mr' ? 'तुम्ही कोणती उत्पादने देऊ शकता?' : 'Which products can you supply?' ?></legend>
            <?php foreach ($products as $product): ?>
                <label style="display:flex;align-items:center;gap:8px;margin:9px 0">
                    <input type="checkbox" name="products[]" value="<?= (int) $product['id'] ?>">
                    <span><?= h($language === 'mr' ? $product['name_mr'] : $product['name_en']) ?> (<?= h($product['unit']) ?>)</span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <button class="btn btn-primary" type="submit"<?= !$products ? ' disabled' : '' ?>><?= $language === 'mr' ? 'ईमेल OTP पाठवा' : 'Send email code' ?></button>
    </form>
    <form id="farmerRegisterVerifyForm" class="farmer-form" hidden>
        <label>Email
            <input name="email" type="email" readonly required>
        </label>
        <label><?= $language === 'mr' ? 'ईमेलवर आलेला ६ अंकी OTP' : '6-digit code from your email' ?>
            <input name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
        </label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'OTP पडताळा आणि नोंदणी पूर्ण करा' : 'Verify code and complete registration' ?></button>
    </form>
    <p><a href="<?= h(farmer_url('login.php')) ?>"><?= $language === 'mr' ? 'आधीच खाते आहे? लॉग इन करा' : 'Already registered? Sign in' ?></a></p>
    <input type="hidden" id="registerCsrf" value="<?= h(csrf_token()) ?>">
</section>
<script>
const registerMessage = document.getElementById('registerMessage');
const registerForm = document.getElementById('farmerRegisterForm');
const registerVerifyForm = document.getElementById('farmerRegisterVerifyForm');
const registerCsrf = document.getElementById('registerCsrf').value;
const registerRequirementsUrl = <?= json_encode(farmer_url('requirements.php')) ?>;
const registerNetworkError = <?= json_encode($language === 'mr' ? 'नेटवर्क समस्या. पुन्हा प्रयत्न करा.' : 'Network error. Please try again.') ?>;

function showRegisterMessage(message, isError) {
    registerMessage.textContent = message;
    registerMessage.hidden = false;
    registerMessage.classList.toggle('farmer-error', !!isError);
}
async function submitFarmerForm(form, action) {
    const body = new URLSearchParams(new FormData(form));
    body.append('action', action);
    body.append('csrf_token', registerCsrf);
    const response = await fetch('auth.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body
    });
    return await response.json();
}
registerForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = registerForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const result = await submitFarmerForm(registerForm, 'begin_registration');
        if (!result.success) return showRegisterMessage(result.message, true);
        registerVerifyForm.elements.email.value = registerForm.elements.email.value.trim();
        registerForm.hidden = true;
        registerVerifyForm.hidden = false;
        registerVerifyForm.elements.otp.focus();
        showRegisterMessage(result.message, false);
    } catch (error) {
        showRegisterMessage(registerNetworkError, true);
    } finally {
        button.disabled = false;
    }
});
registerVerifyForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = registerVerifyForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const result = await submitFarmerForm(registerVerifyForm, 'verify_registration');
        if (!result.success) return showRegisterMessage(result.message, true);
        location.href = registerRequirementsUrl;
    } catch (error) {
        showRegisterMessage(registerNetworkError, true);
    } finally {
        button.disabled = false;
    }
});
</script>
<?php farmer_page_end(); ?>
