<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    $scriptPath = (string) ($_SERVER['SCRIPT_NAME'] ?? '/farmer/');
    $farmerPathPosition = strpos($scriptPath, '/farmer/');
    $cookiePath = $farmerPathPosition === false
        ? '/farmer/'
        : substr($scriptPath, 0, $farmerPathPosition + strlen('/farmer/'));
    session_name('farmer_portal_sid');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) (30 * 24 * 60 * 60));
    session_set_cookie_params([
        'lifetime' => 30 * 24 * 60 * 60,
        'path' => $cookiePath,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

unset($_COOKIE['vegbasket_customer_remember']);
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');
$pdo->exec("SET time_zone = '+05:30'");
if (is_tenant_request()) {
    http_response_code(404);
    exit('Farmer portal is available on the main website only.');
}

function farmer_url(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . '/farmer/' . ltrim($path, '/');
}

function farmer_require_login(): void
{
    global $pdo;
    if (
        empty($_SESSION['farmer_id'])
        || empty($_SESSION['farmer_auth_expires'])
        || (int) $_SESSION['farmer_auth_expires'] <= time()
    ) {
        unset($_SESSION['farmer_id'], $_SESSION['farmer_account_id'], $_SESSION['farmer_auth_expires']);
        header('Location: ' . farmer_url('login.php'), true, 303);
        exit;
    }
    $stmt = $pdo->prepare(
        "SELECT 1
         FROM farmer_portal_accounts a
         JOIN farmers f ON f.id = a.farmer_id
         WHERE a.id = ? AND a.farmer_id = ? AND a.active = 1 AND f.status = 'active'"
    );
    $stmt->execute([(int) $_SESSION['farmer_account_id'], (int) $_SESSION['farmer_id']]);
    if (!$stmt->fetchColumn()) {
        unset($_SESSION['farmer_id'], $_SESSION['farmer_account_id'], $_SESSION['farmer_auth_expires']);
        session_regenerate_id(true);
        header('Location: ' . farmer_url('login.php'), true, 303);
        exit;
    }
}

function farmer_post_csrf(): void
{
    require_csrf($_POST['csrf_token'] ?? null);
}

function farmer_product_name(array $row): string
{
    return ($_SESSION['farmer_language'] ?? 'mr') === 'en'
        ? (string) $row['name_en']
        : (string) $row['name_mr'];
}

if (isset($_GET['lang']) && in_array($_GET['lang'], ['mr', 'en'], true)) {
    $_SESSION['farmer_language'] = $_GET['lang'];
}
