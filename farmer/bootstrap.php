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

function farmer_product_image_url(array $row): ?string
{
    $imageByName = [
        'amaranth' => 'amaranth.webp',
        'rajgira' => 'amaranth.webp',
        'apple' => 'apple.webp',
        'banana' => 'banana.webp',
        'beet' => 'beetroot.webp',
        'beetroot' => 'beetroot.webp',
        'bittergourd' => 'bittergourd.webp',
        'bittermelon' => 'bittergourd.webp',
        'karela' => 'bittergourd.webp',
        'bottlegourd' => 'bottlegourd.webp',
        'lauki' => 'bottlegourd.webp',
        'dudhi' => 'bottlegourd.webp',
        'brinjal' => 'brinjal.webp',
        'eggplant' => 'brinjal.webp',
        'aubergine' => 'brinjal.webp',
        'broccoli' => 'broccoli.webp',
        'cabbage' => 'cabbage.webp',
        'capsicum' => 'capsicum.webp',
        'bellpepper' => 'capsicum.webp',
        'carrot' => 'carrot.webp',
        'cauliflower' => 'cauliflower.webp',
        'gobi' => 'cauliflower.webp',
        'chilli' => 'chilli.webp',
        'chili' => 'chilli.webp',
        'greenchilli' => 'chilli.webp',
        'coconut' => 'coconut.webp',
        'coriander' => 'coriander.webp',
        'cilantro' => 'coriander.webp',
        'corn' => 'corn.webp',
        'sweetcorn' => 'corn.webp',
        'cucumber' => 'cucumber.webp',
        'curryleaves' => 'curryleaves.webp',
        'fenugreek' => 'fenugreek.webp',
        'methi' => 'fenugreek.webp',
        'garlic' => 'garlic.webp',
        'ginger' => 'ginger.webp',
        'grapes' => 'grapes.webp',
        'greenbeans' => 'greenbeans.webp',
        'frenchbeans' => 'greenbeans.webp',
        'guava' => 'guava.webp',
        'ladyfinger' => 'ladyfinger.webp',
        'okra' => 'ladyfinger.webp',
        'bhindi' => 'ladyfinger.webp',
        'lettuce' => 'lettuce.webp',
        'mango' => 'mango.webp',
        'mint' => 'mint.webp',
        'onion' => 'onion.webp',
        'orange' => 'orange.webp',
        'papaya' => 'papaya.webp',
        'peas' => 'peas.webp',
        'greenpeas' => 'peas.webp',
        'pineapple' => 'pineapple.webp',
        'pomegranate' => 'pomegranate.webp',
        'anar' => 'pomegranate.webp',
        'potato' => 'potato.webp',
        'radish' => 'radish.webp',
        'mooli' => 'radish.webp',
        'spinach' => 'spinach.webp',
        'palak' => 'spinach.webp',
        'sweetpotato' => 'sweetpotato.webp',
        'tomato' => 'tomato.webp',
        'watermelon' => 'watermelon.webp',
        'chikoo' => 'Chikoo.webp',
        'sapota' => 'Chikoo.webp',
        'milk' => 'milk.webp',
    ];

    $aliases = array_keys($imageByName);
    usort($aliases, function ($left, $right) {
        return strlen($right) - strlen($left);
    });

    foreach (['name_en', 'name_mr'] as $nameField) {
        $name = strtolower((string) ($row[$nameField] ?? ''));
        $name = preg_replace('/[^a-z0-9]/', '', $name);
        if (isset($imageByName[$name])) {
            return rtrim(BASE_URL, '/') . '/img/' . rawurlencode($imageByName[$name]);
        }
        foreach ($aliases as $alias) {
            if (strlen($alias) >= 4 && strpos($name, $alias) !== false) {
                return rtrim(BASE_URL, '/') . '/img/' . rawurlencode($imageByName[$alias]);
            }
        }
    }

    return null;
}

if (isset($_GET['lang']) && in_array($_GET['lang'], ['mr', 'en'], true)) {
    $_SESSION['farmer_language'] = $_GET['lang'];
}
