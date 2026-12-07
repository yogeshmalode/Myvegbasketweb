<?php
require_once __DIR__ . '/bootstrap.php';

if (!empty($_SESSION['farmer_id']) && (int) ($_SESSION['farmer_auth_expires'] ?? 0) > time()) {
    header('Location: ' . farmer_url('requirements.php'), true, 303);
    exit;
}

require_once __DIR__ . '/layout.php';
$language = $_SESSION['farmer_language'] ?? 'mr';
farmer_page_start($language === 'mr' ? 'शेतकरी लॉग इन' : 'Farmer sign in');
?>
<section class="farmer-panel" style="max-width:480px;margin:0 auto">
    <div class="farmer-auth-banner">
        <span class="farmer-auth-mark" aria-hidden="true">🔐</span>
        <div>
            <p class="farmer-eyebrow"><?= $language === 'mr' ? 'शेतकऱ्यांसाठी सुरक्षित प्रवेश' : 'SECURE FARMER ACCESS' ?></p>
            <p><?= $language === 'mr' ? 'ईमेल आणि पासवर्डने लॉग इन करा किंवा ईमेलवर OTP मागवा.' : 'Sign in with your email and password, or request a one-time email code.' ?></p>
        </div>
    </div>
    <div class="farmer-actions" role="group" aria-label="<?= $language === 'mr' ? 'लॉग इन पद्धत' : 'Sign-in method' ?>">
        <button id="farmerPasswordTab" class="btn btn-primary" type="button" aria-pressed="true"><?= $language === 'mr' ? 'पासवर्ड' : 'Password' ?></button>
        <button id="farmerEmailOtpTab" class="btn btn-secondary" type="button" aria-pressed="false"><?= $language === 'mr' ? 'ईमेल OTP' : 'Email OTP' ?></button>
    </div>
    <div id="farmerMessage" class="farmer-notice" role="status" hidden></div>
    <form id="farmerPasswordForm" class="farmer-form">
        <label>Email
            <input name="email" type="email" maxlength="190" autocomplete="username" required>
        </label>
        <label><?= $language === 'mr' ? 'पासवर्ड' : 'Password' ?>
            <input name="password" type="password" maxlength="72" autocomplete="current-password" required>
        </label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'लॉग इन' : 'Sign in' ?></button>
        <a href="<?= h(farmer_url('forgot_password.php')) ?>"><?= $language === 'mr' ? 'पासवर्ड विसरलात?' : 'Forgot password?' ?></a>
    </form>
    <form id="farmerEmailOtpForm" class="farmer-form" hidden>
        <label>Email
            <input name="email" type="email" maxlength="190" autocomplete="email" required>
        </label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'ईमेलवर OTP पाठवा' : 'Send email code' ?></button>
    </form>
    <form id="farmerEmailOtpVerifyForm" class="farmer-form" hidden>
        <label>Email
            <input name="email" type="email" maxlength="190" autocomplete="email" readonly required>
        </label>
        <label><?= $language === 'mr' ? 'ईमेलवर आलेला ६ अंकी OTP' : '6-digit code from your email' ?>
            <input name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
        </label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'पडताळा आणि लॉग इन' : 'Verify and sign in' ?></button>
        <button id="farmerChangeEmail" class="btn btn-secondary" type="button"><?= $language === 'mr' ? 'ईमेल बदला' : 'Change email' ?></button>
    </form>
    <input type="hidden" id="farmerCsrf" value="<?= h(csrf_token()) ?>">
    <p><?= $language === 'mr' ? 'नवीन शेतकरी आहात?' : 'New farmer?' ?> <a href="<?= h(farmer_url('register.php')) ?>"><?= $language === 'mr' ? 'नोंदणी करा' : 'Register' ?></a></p>
</section>
<script>
const farmerText = {
    sent: <?= json_encode($language === 'mr' ? 'हा ईमेल नोंदणीकृत असल्यास OTP पाठवला आहे. Inbox तपासा.' : 'If this email is registered, a code has been sent. Check your inbox.') ?>,
    failed: <?= json_encode($language === 'mr' ? 'लॉग इन करता आले नाही. पुन्हा प्रयत्न करा.' : 'Could not sign in. Try again.') ?>,
    network: <?= json_encode($language === 'mr' ? 'नेटवर्क समस्या. पुन्हा प्रयत्न करा.' : 'Network error. Please try again.') ?>,
    enterCode: <?= json_encode($language === 'mr' ? 'ईमेलवरील ६ अंकी OTP टाका.' : 'Enter the 6-digit code from your email.') ?>
};
const farmerMessage = document.getElementById('farmerMessage');
const passwordTab = document.getElementById('farmerPasswordTab');
const emailOtpTab = document.getElementById('farmerEmailOtpTab');
const passwordForm = document.getElementById('farmerPasswordForm');
const emailOtpForm = document.getElementById('farmerEmailOtpForm');
const emailOtpVerifyForm = document.getElementById('farmerEmailOtpVerifyForm');
const farmerCsrf = document.getElementById('farmerCsrf').value;
const requirementsUrl = <?= json_encode(farmer_url('requirements.php')) ?>;

function showFarmerMessage(text, error) {
    farmerMessage.textContent = text;
    farmerMessage.hidden = false;
    farmerMessage.classList.toggle('farmer-error', !!error);
}
function setFarmerMethod(method) {
    const usePassword = method === 'password';
    passwordForm.hidden = !usePassword;
    emailOtpForm.hidden = usePassword || !emailOtpVerifyForm.hidden;
    emailOtpTab.setAttribute('aria-pressed', String(!usePassword));
    passwordTab.setAttribute('aria-pressed', String(usePassword));
    farmerMessage.hidden = true;
}
async function farmerRequest(action, data) {
    const body = new URLSearchParams(Object.assign({action: action, csrf_token: farmerCsrf}, data));
    const response = await fetch('auth.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body
    });
    const result = await response.json();
    return result;
}
passwordTab.addEventListener('click', function () {
    emailOtpVerifyForm.hidden = true;
    setFarmerMethod('password');
});
emailOtpTab.addEventListener('click', function () {
    emailOtpVerifyForm.hidden = true;
    setFarmerMethod('email_otp');
});
passwordForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = passwordForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const values = new FormData(passwordForm);
        const result = await farmerRequest('password_login', {
            email: values.get('email'),
            password: values.get('password')
        });
        if (!result.success) return showFarmerMessage(result.message || farmerText.failed, true);
        location.href = requirementsUrl;
    } catch (error) {
        showFarmerMessage(farmerText.network, true);
    } finally {
        button.disabled = false;
    }
});
emailOtpForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = emailOtpForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const values = new FormData(emailOtpForm);
        const email = values.get('email');
        const result = await farmerRequest('send_email_otp', {email: email});
        if (!result.success) return showFarmerMessage(result.message || farmerText.failed, true);
        emailOtpVerifyForm.elements.email.value = email;
        emailOtpForm.hidden = true;
        emailOtpVerifyForm.hidden = false;
        emailOtpVerifyForm.elements.otp.focus();
        showFarmerMessage(result.message || farmerText.sent, false);
    } catch (error) {
        showFarmerMessage(farmerText.network, true);
    } finally {
        button.disabled = false;
    }
});
emailOtpVerifyForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = emailOtpVerifyForm.querySelector('button[type="submit"]');
    const otp = emailOtpVerifyForm.elements.otp.value.trim();
    if (!/^[0-9]{6}$/.test(otp)) return showFarmerMessage(farmerText.enterCode, true);
    button.disabled = true;
    try {
        const result = await farmerRequest('verify_email_otp', {
            email: emailOtpVerifyForm.elements.email.value,
            otp: otp
        });
        if (!result.success) return showFarmerMessage(result.message || farmerText.failed, true);
        location.href = requirementsUrl;
    } catch (error) {
        showFarmerMessage(farmerText.network, true);
    } finally {
        button.disabled = false;
    }
});
document.getElementById('farmerChangeEmail').addEventListener('click', function () {
    emailOtpVerifyForm.hidden = true;
    emailOtpForm.hidden = false;
    farmerMessage.hidden = true;
});
</script>
<?php farmer_page_end(); ?>
