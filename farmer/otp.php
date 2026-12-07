<?php
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

function farmer_otp_response(bool $success, string $message, array $extra = [])
{
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    farmer_otp_response(false, 'Method not allowed.');
}
if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    http_response_code(419);
    farmer_otp_response(false, 'Invalid security token. Refresh the page.');
}

$action = (string) ($_POST['action'] ?? '');
if ($action === 'send') {
    $mobile = preg_replace('/\D/', '', (string) ($_POST['phone'] ?? ''));
    if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
        farmer_otp_response(false, 'योग्य १० अंकी मोबाईल नंबर टाका.');
    }
    $stmt = $pdo->prepare(
        "SELECT a.id, a.farmer_id
         FROM farmer_portal_accounts a
         JOIN farmers f ON f.id = a.farmer_id
         WHERE a.mobile = ? AND a.active = 1 AND f.status = 'active'"
    );
    $stmt->execute([$mobile]);
    $account = $stmt->fetch();
    if (!$account) {
        farmer_otp_response(false, 'हा नंबर शेतकरी पोर्टलसाठी नोंदणीकृत नाही. खरेदी व्यवस्थापकांशी संपर्क करा.');
    }

    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $ipHash = hash_hmac('sha256', $ip, DB_PASS);
    $rate = $pdo->prepare("SELECT COUNT(*) FROM farmer_portal_otp_attempts WHERE mobile = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $rate->execute([$mobile]);
    $mobileAttempts = (int) $rate->fetchColumn();
    $rate = $pdo->prepare("SELECT COUNT(*) FROM farmer_portal_otp_attempts WHERE ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $rate->execute([$ipHash]);
    $ipAttempts = (int) $rate->fetchColumn();
    if ($mobileAttempts >= 3 || $ipAttempts >= 20) {
        farmer_otp_response(false, 'खूप OTP मागण्या झाल्या आहेत. थोड्या वेळाने पुन्हा प्रयत्न करा.');
    }
    if (!empty($_SESSION['farmer_otp_last_sent']) && time() - (int) $_SESSION['farmer_otp_last_sent'] < 30) {
        farmer_otp_response(false, 'पुन्हा OTP मागण्यापूर्वी ३० सेकंद थांबा.');
    }

    $sessionId = send_otp_sms($mobile);
    if (!$sessionId) {
        farmer_otp_response(false, 'OTP SMS सेवा उपलब्ध नाही. व्यवस्थापकांशी संपर्क करा.');
    }
    $pdo->prepare('INSERT INTO farmer_portal_otp_attempts (mobile, ip_hash) VALUES (?, ?)')->execute([$mobile, $ipHash]);
    $_SESSION['farmer_otp_provider_id'] = $sessionId;
    $_SESSION['farmer_otp_account_id'] = (int) $account['id'];
    $_SESSION['farmer_otp_mobile'] = $mobile;
    $_SESSION['farmer_otp_expires_at'] = time() + 300;
    $_SESSION['farmer_otp_last_sent'] = time();
    $_SESSION['farmer_otp_failures'] = 0;
    farmer_otp_response(true, 'OTP पाठवला आहे.');
}

if ($action === 'verify') {
    $otp = trim((string) ($_POST['otp'] ?? ''));
    if (!preg_match('/^[0-9]{6}$/', $otp) || empty($_SESSION['farmer_otp_provider_id'])) {
        farmer_otp_response(false, 'OTP कोड चुकीचा आहे किंवा सत्र संपले आहे. नवीन OTP मागवा.');
    }
    if ((int) ($_SESSION['farmer_otp_expires_at'] ?? 0) <= time() || (int) ($_SESSION['farmer_otp_failures'] ?? 0) >= 5) {
        farmer_otp_response(false, 'OTP सत्र संपले आहे. नवीन OTP मागवा.');
    }
    if (!verify_otp_sms($_SESSION['farmer_otp_provider_id'], $otp)) {
        $_SESSION['farmer_otp_failures'] = (int) ($_SESSION['farmer_otp_failures'] ?? 0) + 1;
        farmer_otp_response(false, 'OTP चुकीचा आहे किंवा त्याची वेळ संपली आहे.');
    }
    $stmt = $pdo->prepare(
        "SELECT a.id, a.farmer_id
         FROM farmer_portal_accounts a
         JOIN farmers f ON f.id = a.farmer_id
         WHERE a.id = ? AND a.mobile = ? AND a.active = 1 AND f.status = 'active'"
    );
    $stmt->execute([(int) $_SESSION['farmer_otp_account_id'], (string) $_SESSION['farmer_otp_mobile']]);
    $account = $stmt->fetch();
    if (!$account) {
        farmer_otp_response(false, 'खाते उपलब्ध नाही. खरेदी व्यवस्थापकांशी संपर्क करा.');
    }
    session_regenerate_id(true);
    $_SESSION['farmer_id'] = (int) $account['farmer_id'];
    $_SESSION['farmer_account_id'] = (int) $account['id'];
    $_SESSION['farmer_auth_expires'] = time() + 30 * 24 * 60 * 60;
    unset(
        $_SESSION['farmer_otp_provider_id'],
        $_SESSION['farmer_otp_account_id'],
        $_SESSION['farmer_otp_mobile'],
        $_SESSION['farmer_otp_expires_at'],
        $_SESSION['farmer_otp_failures'],
        $_SESSION['farmer_otp_last_sent']
    );
    farmer_otp_response(true, 'लॉग इन झाले.');
}

http_response_code(400);
farmer_otp_response(false, 'अवैध विनंती.');
