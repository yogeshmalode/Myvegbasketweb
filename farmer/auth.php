<?php
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

function farmer_auth_response(bool $success, string $message, array $extra = [])
{
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function farmer_clear_email_code(): void
{
    unset(
        $_SESSION['farmer_email_code_hash'],
        $_SESSION['farmer_email_code_purpose'],
        $_SESSION['farmer_email_code_email'],
        $_SESSION['farmer_email_code_account_id'],
        $_SESSION['farmer_email_code_expires_at'],
        $_SESSION['farmer_email_code_failures']
    );
}

function farmer_auth_login(array $account): void
{
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['farmer_id'] = (int) $account['farmer_id'];
    $_SESSION['farmer_account_id'] = (int) $account['id'];
    $_SESSION['farmer_auth_expires'] = time() + 30 * 24 * 60 * 60;
    farmer_clear_email_code();
    unset($_SESSION['farmer_registration_pending']);
}

function farmer_send_email_code(string $email, string $purpose, ?int $accountId, string $ipHash, string $language): array
{
    global $pdo;
    if (!empty($_SESSION['farmer_email_code_last_sent']) && time() - (int) $_SESSION['farmer_email_code_last_sent'] < 30) {
        return [
            'success' => false,
            'status' => 429,
            'message' => $language === 'mr' ? 'पुन्हा OTP मागण्यापूर्वी ३० सेकंद थांबा.' : 'Wait 30 seconds before requesting another code.',
        ];
    }

    $rate = $pdo->prepare('SELECT COUNT(*) FROM farmer_portal_email_otp_attempts WHERE email = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $rate->execute([$email]);
    $emailAttempts = (int) $rate->fetchColumn();
    $rate = $pdo->prepare('SELECT COUNT(*) FROM farmer_portal_email_otp_attempts WHERE ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $rate->execute([$ipHash]);
    $ipAttempts = (int) $rate->fetchColumn();
    if ($emailAttempts >= 3 || $ipAttempts >= 100) {
        return [
            'success' => false,
            'status' => 429,
            'message' => $language === 'mr' ? 'खूप OTP मागण्या झाल्या आहेत. थोड्या वेळाने पुन्हा प्रयत्न करा.' : 'Too many OTP requests. Try again later.',
        ];
    }

    farmer_clear_email_code();
    if ($purpose !== 'registration') {
        unset($_SESSION['farmer_registration_pending']);
    }
    $pdo->prepare('INSERT INTO farmer_portal_email_otp_attempts (email, ip_hash) VALUES (?, ?)')->execute([$email, $ipHash]);
    $otp = (string) random_int(100000, 999999);
    $subjects = [
        'login' => 'MyVegBasket Farmer Portal sign-in code',
        'registration' => 'Verify your MyVegBasket Farmer Portal registration',
        'reset' => 'MyVegBasket Farmer Portal password reset code',
    ];
    $body = "Your MyVegBasket Farmer Portal verification code is: {$otp}\n\nIt expires in 10 minutes. If you did not request this, ignore this email.";
    if (!send_transactional_email($email, $subjects[$purpose], $body)) {
        error_log('Farmer portal email code delivery failed.');
        return [
            'success' => false,
            'status' => 503,
            'message' => $purpose === 'registration'
                ? ($language === 'mr' ? 'नोंदणीचा OTP पाठवता आला नाही. व्यवस्थापकांनी ईमेल SMTP सेटिंग तपासावे.' : 'Could not send the registration code. Ask the manager to check the email SMTP setup.')
                : ($language === 'mr' ? 'ईमेल OTP पाठवता आला नाही. पासवर्डने लॉग इन करा किंवा व्यवस्थापकांशी संपर्क करा.' : 'Could not send the email code. Sign in with your password or contact the manager.'),
        ];
    }

    $_SESSION['farmer_email_code_hash'] = password_hash($otp, PASSWORD_DEFAULT);
    $_SESSION['farmer_email_code_purpose'] = $purpose;
    $_SESSION['farmer_email_code_email'] = $email;
    $_SESSION['farmer_email_code_account_id'] = $accountId;
    $_SESSION['farmer_email_code_expires_at'] = time() + 600;
    $_SESSION['farmer_email_code_failures'] = 0;
    $_SESSION['farmer_email_code_last_sent'] = time();
    return ['success' => true];
}

function farmer_verify_email_code(string $purpose, string $email, string $otp, string $language): void
{
    if (
        !preg_match('/^[0-9]{6}$/', $otp)
        || empty($_SESSION['farmer_email_code_hash'])
        || ($_SESSION['farmer_email_code_purpose'] ?? '') !== $purpose
        || (string) ($_SESSION['farmer_email_code_email'] ?? '') !== $email
    ) {
        farmer_auth_response(false, $language === 'mr' ? 'OTP चुकीचा आहे किंवा सत्र संपले आहे.' : 'Invalid or expired code.');
    }
    if (
        (int) ($_SESSION['farmer_email_code_expires_at'] ?? 0) <= time()
        || (int) ($_SESSION['farmer_email_code_failures'] ?? 0) >= 5
    ) {
        farmer_auth_response(false, $language === 'mr' ? 'OTP ची वेळ संपली आहे. नवीन OTP मागवा.' : 'Code expired. Request a new one.');
    }
    if (!password_verify($otp, $_SESSION['farmer_email_code_hash'])) {
        $_SESSION['farmer_email_code_failures'] = (int) ($_SESSION['farmer_email_code_failures'] ?? 0) + 1;
        farmer_auth_response(false, $language === 'mr' ? 'OTP चुकीचा आहे.' : 'Incorrect code.');
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    farmer_auth_response(false, 'Method not allowed.');
}
if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    http_response_code(419);
    farmer_auth_response(false, 'Security token expired. Refresh the page.');
}

$language = $_SESSION['farmer_language'] ?? 'mr';
$action = (string) ($_POST['action'] ?? '');
$allowedActions = [
    'password_login',
    'send_email_otp',
    'verify_email_otp',
    'begin_registration',
    'verify_registration',
    'request_password_reset',
    'complete_password_reset',
];
if (!in_array($action, $allowedActions, true)) {
    http_response_code(400);
    farmer_auth_response(false, 'Invalid request.');
}
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    http_response_code(400);
    farmer_auth_response(false, $language === 'mr' ? 'योग्य ईमेल पत्ता टाका.' : 'Enter a valid email address.');
}

$ipHash = hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), DB_PASS);
$pdo->exec("DELETE FROM farmer_portal_email_otp_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
$pdo->exec("DELETE FROM farmer_portal_login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");

if ($action === 'password_login') {
    $password = (string) ($_POST['password'] ?? '');
    $rate = $pdo->prepare('SELECT COUNT(*) FROM farmer_portal_login_attempts WHERE email = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $rate->execute([$email]);
    $emailFailures = (int) $rate->fetchColumn();
    $rate = $pdo->prepare('SELECT COUNT(*) FROM farmer_portal_login_attempts WHERE ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $rate->execute([$ipHash]);
    $ipFailures = (int) $rate->fetchColumn();
    if ($emailFailures >= 10 || $ipFailures >= 100) {
        http_response_code(429);
        farmer_auth_response(false, $language === 'mr' ? 'अनेक चुकीचे प्रयत्न झाले. एका तासाने पुन्हा प्रयत्न करा.' : 'Too many failed attempts. Try again in an hour.');
    }

    $stmt = $pdo->prepare(
        "SELECT a.id, a.farmer_id, a.password_hash
         FROM farmer_portal_accounts a
         JOIN farmers f ON f.id = a.farmer_id
         WHERE a.email = ? AND a.active = 1 AND f.status = 'active'"
    );
    $stmt->execute([$email]);
    $account = $stmt->fetch();
    if (
        strlen($password) > 72
        || !$account
        || empty($account['password_hash'])
        || !password_verify($password, $account['password_hash'])
    ) {
        $pdo->prepare('INSERT INTO farmer_portal_login_attempts (email, ip_hash) VALUES (?, ?)')->execute([$email, $ipHash]);
        http_response_code(401);
        farmer_auth_response(false, $language === 'mr' ? 'ईमेल किंवा पासवर्ड चुकीचा आहे.' : 'Email or password is incorrect.');
    }

    $pdo->prepare('DELETE FROM farmer_portal_login_attempts WHERE email = ?')->execute([$email]);
    farmer_auth_login($account);
    farmer_auth_response(true, $language === 'mr' ? 'लॉग इन झाले.' : 'Signed in.');
}

if ($action === 'send_email_otp' || $action === 'request_password_reset') {
    $purpose = $action === 'send_email_otp' ? 'login' : 'reset';
    $stmt = $pdo->prepare(
        "SELECT a.id
         FROM farmer_portal_accounts a
         JOIN farmers f ON f.id = a.farmer_id
         WHERE a.email = ? AND a.active = 1 AND f.status = 'active'"
    );
    $stmt->execute([$email]);
    $accountId = $stmt->fetchColumn();
    if ($accountId) {
        $result = farmer_send_email_code($email, $purpose, (int) $accountId, $ipHash, $language);
        if (!$result['success']) {
            http_response_code((int) $result['status']);
            farmer_auth_response(false, $result['message']);
        }
    }
    $message = $language === 'mr'
        ? 'हा ईमेल नोंदणीकृत असल्यास OTP पाठवला आहे. Inbox तपासा.'
        : 'If this email is registered, a code has been sent. Check your inbox.';
    farmer_auth_response(true, $message);
}

if ($action === 'verify_email_otp') {
    $otp = trim((string) ($_POST['otp'] ?? ''));
    farmer_verify_email_code('login', $email, $otp, $language);
    $stmt = $pdo->prepare(
        "SELECT a.id, a.farmer_id
         FROM farmer_portal_accounts a
         JOIN farmers f ON f.id = a.farmer_id
         WHERE a.id = ? AND a.email = ? AND a.active = 1 AND f.status = 'active'"
    );
    $stmt->execute([(int) $_SESSION['farmer_email_code_account_id'], $email]);
    $account = $stmt->fetch();
    if (!$account) {
        farmer_auth_response(false, $language === 'mr' ? 'खाते उपलब्ध नाही. व्यवस्थापकांशी संपर्क करा.' : 'Account is unavailable. Contact the manager.');
    }
    farmer_auth_login($account);
    farmer_auth_response(true, $language === 'mr' ? 'लॉग इन झाले.' : 'Signed in.');
}

if ($action === 'begin_registration') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $village = trim((string) ($_POST['village'] ?? ''));
    $mobile = preg_replace('/\D/', '', (string) ($_POST['mobile'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $productIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['products'] ?? [])), function ($id) {
        return $id > 0;
    })));
    if (
        $name === '' || strlen($name) > 150 || strlen($village) > 150
        || ($mobile !== '' && !preg_match('/^[6-9][0-9]{9}$/', $mobile))
        || strlen($password) < 8 || strlen($password) > 72
        || !$productIds
    ) {
        http_response_code(400);
        farmer_auth_response(false, $language === 'mr'
            ? 'नाव, योग्य माहिती, किमान एक उत्पादन आणि ८ ते ७२ अक्षरांचा पासवर्ड आवश्यक आहे.'
            : 'Enter your name, select at least one product, and use an 8–72 character password.');
    }
    $stmt = $pdo->prepare('SELECT id FROM farmer_portal_accounts WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        http_response_code(409);
        farmer_auth_response(false, $language === 'mr'
            ? 'हा ईमेल आधीच नोंदणीकृत आहे. लॉग इन करा किंवा पासवर्ड reset करा.'
            : 'This email is already registered. Sign in or reset your password.');
    }
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM farmer_portal_products p
         JOIN vegetables v ON v.id = p.vegetable_id AND v.is_active = 1
         WHERE p.active = 1 AND p.id IN ({$placeholders})"
    );
    $stmt->execute($productIds);
    if ((int) $stmt->fetchColumn() !== count($productIds)) {
        http_response_code(400);
        farmer_auth_response(false, $language === 'mr' ? 'उत्पादन यादी बदलली आहे. पान refresh करून पुन्हा निवडा.' : 'The product list changed. Refresh and select again.');
    }

    $_SESSION['farmer_registration_pending'] = [
        'email' => $email,
        'name' => $name,
        'village' => $village,
        'mobile' => $mobile,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'product_ids' => $productIds,
    ];
    $result = farmer_send_email_code($email, 'registration', null, $ipHash, $language);
    if (!$result['success']) {
        unset($_SESSION['farmer_registration_pending']);
        http_response_code((int) $result['status']);
        farmer_auth_response(false, $result['message']);
    }
    farmer_auth_response(true, $language === 'mr'
        ? 'नोंदणीचा OTP ईमेल केला आहे. तो टाकून नोंदणी पूर्ण करा.'
        : 'A registration code was emailed. Enter it to complete registration.');
}

if ($action === 'verify_registration') {
    $otp = trim((string) ($_POST['otp'] ?? ''));
    farmer_verify_email_code('registration', $email, $otp, $language);
    $registration = $_SESSION['farmer_registration_pending'] ?? null;
    if (!is_array($registration) || ($registration['email'] ?? '') !== $email) {
        farmer_auth_response(false, $language === 'mr' ? 'नोंदणी सत्र संपले आहे. पुन्हा नोंदणी करा.' : 'Registration session expired. Start again.');
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id FROM farmer_portal_accounts WHERE email = ? FOR UPDATE');
        $stmt->execute([$email]);
        if ($stmt->fetchColumn()) {
            throw new RuntimeException('This email is already registered.');
        }
        $pdo->prepare("INSERT INTO farmers (name, phone, village, status) VALUES (?, ?, ?, 'active')")
            ->execute([
                $registration['name'],
                $registration['mobile'] !== '' ? $registration['mobile'] : null,
                $registration['village'] !== '' ? $registration['village'] : null,
            ]);
        $farmerId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO farmer_portal_accounts (farmer_id, email, password_hash, active) VALUES (?, ?, ?, 1)')
            ->execute([$farmerId, $email, $registration['password_hash']]);
        $accountId = (int) $pdo->lastInsertId();
        $assign = $pdo->prepare(
            'INSERT INTO farmer_portal_farmer_products (farmer_id, product_id)
             SELECT ?, p.id
             FROM farmer_portal_products p
             JOIN vegetables v ON v.id = p.vegetable_id AND v.is_active = 1
             WHERE p.id = ? AND p.active = 1'
        );
        foreach ($registration['product_ids'] as $productId) {
            $assign->execute([$farmerId, (int) $productId]);
            if ($assign->rowCount() !== 1) {
                throw new RuntimeException('A selected product is no longer available.');
            }
        }
        $pdo->commit();
        farmer_auth_login(['id' => $accountId, 'farmer_id' => $farmerId]);
        farmer_auth_response(true, $language === 'mr' ? 'नोंदणी पूर्ण झाली. स्वागत आहे!' : 'Registration complete. Welcome!');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Farmer self-registration failed: ' . $exception->getMessage());
        $isConflict = ($exception instanceof PDOException && $exception->getCode() === '23000')
            || (!($exception instanceof PDOException) && $exception instanceof RuntimeException);
        http_response_code($isConflict ? 409 : 500);
        farmer_auth_response(false, $isConflict
            ? ($language === 'mr'
                ? 'ईमेल किंवा उत्पादन नोंदणीसाठी उपलब्ध नाही. पुन्हा तपासा किंवा व्यवस्थापकांशी संपर्क करा.'
                : 'The email or a selected product is no longer available. Review your details or contact the manager.')
            : ($language === 'mr'
                ? 'तांत्रिक अडचणीमुळे नोंदणी पूर्ण झाली नाही. कृपया नंतर पुन्हा प्रयत्न करा.'
                : 'Registration could not be completed due to a system error. Please try again later.'));
    }
}

if ($action === 'complete_password_reset') {
    $otp = trim((string) ($_POST['otp'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (strlen($password) < 8 || strlen($password) > 72) {
        http_response_code(400);
        farmer_auth_response(false, $language === 'mr' ? 'पासवर्ड ८ ते ७२ अक्षरांचा असावा.' : 'Password must be 8–72 characters.');
    }
    farmer_verify_email_code('reset', $email, $otp, $language);
    $accountId = (int) ($_SESSION['farmer_email_code_account_id'] ?? 0);
    $stmt = $pdo->prepare(
        "UPDATE farmer_portal_accounts a
         JOIN farmers f ON f.id = a.farmer_id
         SET a.password_hash = ?
         WHERE a.id = ? AND a.email = ? AND a.active = 1 AND f.status = 'active'"
    );
    $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $accountId, $email]);
    if ($stmt->rowCount() !== 1) {
        farmer_auth_response(false, $language === 'mr' ? 'पासवर्ड reset करता आला नाही. नवीन OTP मागवा.' : 'Password reset failed. Request a new code.');
    }
    $stmt = $pdo->prepare('SELECT id, farmer_id FROM farmer_portal_accounts WHERE id = ?');
    $stmt->execute([$accountId]);
    $account = $stmt->fetch();
    farmer_auth_login($account);
    farmer_auth_response(true, $language === 'mr' ? 'पासवर्ड बदलला. लॉग इन झाले.' : 'Password reset. You are signed in.');
}

http_response_code(400);
farmer_auth_response(false, 'Invalid request.');
