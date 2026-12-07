<?php
require_once __DIR__ . '/bootstrap.php';

if (!empty($_SESSION['farmer_id']) && (int) ($_SESSION['farmer_auth_expires'] ?? 0) > time()) {
    header('Location: ' . farmer_url('dashboard.php'), true, 303);
    exit;
}

require_once __DIR__ . '/layout.php';
$language = $_SESSION['farmer_language'] ?? 'mr';
farmer_page_start($language === 'mr' ? 'शेतकरी लॉग इन' : 'Farmer sign in');
?>
<section class="farmer-panel" style="max-width:480px;margin:0 auto">
    <p><?= $language === 'mr' ? 'तुमच्या नोंदणीकृत मोबाईलवर OTP मागवा.' : 'Request an OTP on your registered mobile number.' ?></p>
    <div id="farmerMessage" class="farmer-notice" role="status" hidden></div>
    <div id="farmerPhoneStep" class="farmer-form">
        <label><?= $language === 'mr' ? 'मोबाईल नंबर' : 'Mobile number' ?>
            <span style="display:flex;gap:8px;align-items:center">+91 <input id="farmerPhone" type="tel" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" autocomplete="tel-national" required></span>
        </label>
        <button id="farmerSendOtp" class="btn btn-primary btn-block" type="button"><?= $language === 'mr' ? 'OTP पाठवा' : 'Send OTP' ?></button>
    </div>
    <div id="farmerOtpStep" class="farmer-form" hidden>
        <label><?= $language === 'mr' ? 'OTP कोड' : 'OTP code' ?>
            <input id="farmerOtp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code">
        </label>
        <button id="farmerVerifyOtp" class="btn btn-primary btn-block" type="button"><?= $language === 'mr' ? 'पडताळा आणि लॉग इन' : 'Verify and sign in' ?></button>
        <button id="farmerChangePhone" class="btn btn-secondary btn-block" type="button"><?= $language === 'mr' ? 'दुसरा नंबर वापरा' : 'Change number' ?></button>
    </div>
    <input type="hidden" id="farmerCsrf" value="<?= h(csrf_token()) ?>">
</section>
<script>
const farmerText = {
    invalid: <?= json_encode($language === 'mr' ? 'योग्य १० अंकी मोबाईल नंबर टाका.' : 'Enter a valid 10-digit mobile number.') ?>,
    sent: <?= json_encode($language === 'mr' ? 'OTP पाठवला आहे.' : 'OTP sent.') ?>,
    failed: <?= json_encode($language === 'mr' ? 'OTP पाठवता आला नाही. पुन्हा प्रयत्न करा.' : 'Could not send OTP. Try again.') ?>,
    enterOtp: <?= json_encode($language === 'mr' ? 'OTP कोड टाका.' : 'Enter the OTP code.') ?>,
    network: <?= json_encode($language === 'mr' ? 'नेटवर्क समस्या. पुन्हा प्रयत्न करा.' : 'Network error. Please try again.') ?>
};
const farmerMessage = document.getElementById('farmerMessage');
const farmerPhone = document.getElementById('farmerPhone');
const farmerPhoneStep = document.getElementById('farmerPhoneStep');
const farmerOtpStep = document.getElementById('farmerOtpStep');
const farmerCsrf = document.getElementById('farmerCsrf').value;
function showFarmerMessage(text, error) {
    farmerMessage.textContent = text;
    farmerMessage.hidden = false;
    farmerMessage.classList.toggle('farmer-error', !!error);
}
async function farmerRequest(action, data) {
    const body = new URLSearchParams(Object.assign({action: action, csrf_token: farmerCsrf}, data));
    const response = await fetch('otp.php', {method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: body});
    return response.json();
}
document.getElementById('farmerSendOtp').addEventListener('click', async function () {
    const phone = farmerPhone.value.replace(/\D/g, '');
    if (!/^[6-9][0-9]{9}$/.test(phone)) return showFarmerMessage(farmerText.invalid, true);
    this.disabled = true;
    try {
        const result = await farmerRequest('send', {phone: phone});
        if (!result.success) return showFarmerMessage(result.message || farmerText.failed, true);
        farmerPhoneStep.hidden = true;
        farmerOtpStep.hidden = false;
        document.getElementById('farmerOtp').focus();
        showFarmerMessage(farmerText.sent, false);
    } catch (error) {
        showFarmerMessage(farmerText.network, true);
    } finally {
        this.disabled = false;
    }
});
document.getElementById('farmerVerifyOtp').addEventListener('click', async function () {
    const otp = document.getElementById('farmerOtp').value.trim();
    if (!/^[0-9]{6}$/.test(otp)) return showFarmerMessage(farmerText.enterOtp, true);
    this.disabled = true;
    try {
        const result = await farmerRequest('verify', {otp: otp});
        if (!result.success) return showFarmerMessage(result.message || farmerText.failed, true);
        location.href = <?= json_encode(farmer_url('dashboard.php')) ?>;
    } catch (error) {
        showFarmerMessage(farmerText.network, true);
    } finally {
        this.disabled = false;
    }
});
document.getElementById('farmerChangePhone').addEventListener('click', function () {
    farmerOtpStep.hidden = true;
    farmerPhoneStep.hidden = false;
    farmerMessage.hidden = true;
});
</script>
<?php farmer_page_end(); ?>
