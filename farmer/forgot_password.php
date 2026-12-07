<?php
require_once __DIR__ . '/bootstrap.php';

if (!empty($_SESSION['farmer_id']) && (int) ($_SESSION['farmer_auth_expires'] ?? 0) > time()) {
    header('Location: ' . farmer_url('requirements.php'), true, 303);
    exit;
}

$language = $_SESSION['farmer_language'] ?? 'mr';
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'पासवर्ड reset' : 'Reset password');
?>
<section class="farmer-panel" style="max-width:480px;margin:0 auto">
    <div class="farmer-auth-banner">
        <span class="farmer-auth-mark" aria-hidden="true">🛡️</span>
        <div>
            <p class="farmer-eyebrow"><?= $language === 'mr' ? 'खाते सुरक्षित ठेवा' : 'KEEP YOUR ACCOUNT SECURE' ?></p>
            <p><?= $language === 'mr' ? 'नोंदणीकृत ईमेलवर आलेल्या OTP ने पासवर्ड बदला.' : 'Use the code sent to your registered email to reset your password.' ?></p>
        </div>
    </div>
    <div id="resetMessage" class="farmer-notice" role="status" hidden></div>
    <form id="resetRequestForm" class="farmer-form">
        <label>Email
            <input name="email" type="email" maxlength="190" autocomplete="email" required>
        </label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'ईमेल OTP पाठवा' : 'Send email code' ?></button>
    </form>
    <form id="resetCompleteForm" class="farmer-form" hidden>
        <label>Email
            <input name="email" type="email" readonly required>
        </label>
        <label><?= $language === 'mr' ? 'ईमेलवर आलेला ६ अंकी OTP' : '6-digit code from your email' ?>
            <input name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
        </label>
        <label><?= $language === 'mr' ? 'नवीन पासवर्ड (किमान ८ अक्षरे)' : 'New password (at least 8 characters)' ?>
            <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
        </label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'पासवर्ड बदला' : 'Reset password' ?></button>
    </form>
    <p><a href="<?= h(farmer_url('login.php')) ?>"><?= $language === 'mr' ? 'लॉग इनकडे परत जा' : 'Back to sign in' ?></a></p>
    <input type="hidden" id="resetCsrf" value="<?= h(csrf_token()) ?>">
</section>
<script>
const resetMessage = document.getElementById('resetMessage');
const resetRequestForm = document.getElementById('resetRequestForm');
const resetCompleteForm = document.getElementById('resetCompleteForm');
const resetCsrf = document.getElementById('resetCsrf').value;
const resetRequirementsUrl = <?= json_encode(farmer_url('requirements.php')) ?>;
const resetNetworkError = <?= json_encode($language === 'mr' ? 'नेटवर्क समस्या. पुन्हा प्रयत्न करा.' : 'Network error. Please try again.') ?>;

function showResetMessage(message, isError) {
    resetMessage.textContent = message;
    resetMessage.hidden = false;
    resetMessage.classList.toggle('farmer-error', !!isError);
}
async function sendResetRequest(action, form) {
    const body = new URLSearchParams(new FormData(form));
    body.append('action', action);
    body.append('csrf_token', resetCsrf);
    const response = await fetch('auth.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body
    });
    return await response.json();
}
resetRequestForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = resetRequestForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const result = await sendResetRequest('request_password_reset', resetRequestForm);
        if (!result.success) return showResetMessage(result.message, true);
        resetCompleteForm.elements.email.value = resetRequestForm.elements.email.value.trim();
        resetRequestForm.hidden = true;
        resetCompleteForm.hidden = false;
        resetCompleteForm.elements.otp.focus();
        showResetMessage(result.message, false);
    } catch (error) {
        showResetMessage(resetNetworkError, true);
    } finally {
        button.disabled = false;
    }
});
resetCompleteForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = resetCompleteForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const result = await sendResetRequest('complete_password_reset', resetCompleteForm);
        if (!result.success) return showResetMessage(result.message, true);
        location.href = resetRequirementsUrl;
    } catch (error) {
        showResetMessage(resetNetworkError, true);
    } finally {
        button.disabled = false;
    }
});
</script>
<?php farmer_page_end(); ?>
