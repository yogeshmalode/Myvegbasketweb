<?php
// =========================================================
// VegBasket - Central Configuration
// =========================================================
require_once __DIR__ . '/lib/vegetable_image_optimizer.php';

// ---- Database settings (edit these for your server) ----
define('DB_HOST', 'localhost');
define('DB_NAME', 'u437666696_Vegbasket');
define('DB_USER', 'u437666696_yogesh');
define('DB_PASS', 'Python@9753');
//define('DB_HOST', 'localhost');
//define('DB_NAME', 'vegbasket_test');
//define('DB_USER', 'root');
//define('DB_PASS', '');

// ---- Razorpay settings (Test Mode) ----
// Get your test keys from https://dashboard.razorpay.com/app/keys
// NEVER commit your live keys to a public repo.
$razorpayKeyId = 'rzp_test_xxxxxxxxxxxxxx';
$razorpayKeySecret = 'your_test_key_secret_here';

// ---- UPI QR payment settings ----
// PAYMENT_MODE controls what checkout.php shows:
//   'upi_qr'   -> show your QR code, customer pays manually, order saved as "awaiting verification"
//   'razorpay' -> use the original Razorpay checkout flow
$paymentMode = 'upi_qr';
// Image shown on the checkout page. Put your QR code file at this path.
$paymentQrImage = '/assets/images/payment-qr.jpg';
// Name printed under the QR code (should match the QR's registered UPI name)
$paymentQrName = 'Yogesh Bhausaheb Malode';
$siteCurrency = '₹';

// ---- Mobile OTP login (2Factor.in) ----
// Sign up free at https://2factor.in, verify your account, and paste your
// API key below (Dashboard -> API Keys). 2Factor handles OTP generation,
// SMS delivery, and verification for you — nothing to store yourself.
define('TWOFACTOR_API_KEY', 'your_2factor_api_key_here');

// ---- Mobile OTP login (Firebase Phone Auth) ----
// From console.firebase.google.com: create a project -> Authentication ->
// Sign-in method -> enable Phone -> Project settings -> add a Web app ->
// copy the config values below. NOTE: Firebase requires the Blaze
// (pay-as-you-go) plan with a billing card attached to send real SMS —
// it is NOT free beyond 10 test SMS/day. See our conversation for details.
define('FIREBASE_API_KEY', 'your_firebase_api_key_here');
define('FIREBASE_AUTH_DOMAIN', 'your-project.firebaseapp.com');
define('FIREBASE_PROJECT_ID', 'your-project-id');

// ---- Order alert settings ----
// Email address that receives a notification every time a new order is placed.
// Change this to your own email address.
$adminAlertEmail = 'myvegbasketcare@gmail.com';
// Turn email alerts on/off (set to false if your host doesn't support mail())
$adminAlertEmailEnabled = true;

// ---- SMTP settings (Gmail) ----
// Sends alert emails via Gmail's SMTP server through PHPMailer instead of
// PHP's built-in mail() — mail() silently fails on localhost/XAMPP and on
// many shared hosts with no local MTA configured, so this is what actually
// makes the "bot"-like instant alert reliable.
//
// Setup (one time):
//   1. Use a Gmail account (can be the same as ADMIN_ALERT_EMAIL or another one).
//   2. Turn on 2-Step Verification: https://myaccount.google.com/security
//   3. Create an App Password: https://myaccount.google.com/apppasswords
//      (choose app "Mail", device "Other" -> name it "MyVegBasket")
//   4. Set MYVEGBASKET_SMTP_APP_PASSWORD on the server (not your normal Gmail password).
define('SMTP_ENABLED', true);
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'myvegbasketcare@gmail.com');
$smtpAppPassword = getenv('MYVEGBASKET_SMTP_APP_PASSWORD');
define('SMTP_APP_PASSWORD', $smtpAppPassword !== false ? trim($smtpAppPassword) : 'PASTE_YOUR_16_CHAR_GMAIL_APP_PASSWORD_HERE');
define('SMTP_FROM_NAME', 'MyVegBasket Alerts');

// ---- Site settings ----
$siteName = 'MyVegBasket';
define('BASE_URL', ''); // change if hosted in a sub-folder

$myvegbasket_maps = require __DIR__ . '/config/maps.php';
define('MAP_PROVIDER', $myvegbasket_maps['provider'] ?? 'leaflet');
define('GOOGLE_MAPS_JS_API_KEY', $myvegbasket_maps['google_maps_js_api_key'] ?? '');
define('GOOGLE_ROUTES_API_KEY', $myvegbasket_maps['google_routes_api_key'] ?? '');

$storeLat = (float)($myvegbasket_maps['default_store']['lat'] ?? 18.5011);
$storeLng = (float)($myvegbasket_maps['default_store']['lng'] ?? 73.9268);
$storeName = $myvegbasket_maps['default_store']['name'] ?? 'Hadapsar Store';

// Used for SEO meta tags (canonical URLs, Open Graph, sitemap, robots.txt).
// Change this if the domain ever changes.
$siteUrl = 'https://myvegbasket.com';
define('SITE_DESCRIPTION', 'Farm-fresh vegetables and fruits delivered to your door the same day. Order online and pay easily via UPI.');

// ---- Start session (needed for cart + admin login) ----
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax'
    ]);
    session_start();
}

// ---- Database connection (PDO) ----
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed. Please check config.php -> ' . htmlspecialchars($e->getMessage()));
}

// Tenant routing is opt-in. When the private runtime config is not explicitly
// set, this application continues using its existing central-store database.
$tenant_context = null;
$GLOBALS['tenant_context'] = null;
$tenant_runtime_config = getenv('VEGBASKET_TENANT_RUNTIME_CONFIG');
if ($tenant_runtime_config !== false && $tenant_runtime_config !== '') {
    require_once __DIR__ . '/platform/TenantResolver.php';
    require_once __DIR__ . '/platform/TenantSecretFileProvider.php';
    require_once __DIR__ . '/platform/TenantDomainNotFoundException.php';
    require_once __DIR__ . '/platform/TenantRuntime.php';
    require_once __DIR__ . '/platform/TenantRuntimeBootstrap.php';

    try {
        $tenant_runtime = \MyVegBasket\Platform\TenantRuntimeBootstrap::connectForRequest(
            $tenant_runtime_config,
            $_SERVER['HTTP_HOST'] ?? '',
            $pdo
        );
        if ($tenant_runtime['is_tenant']) {
            $tenant_context = $tenant_runtime['tenant'];
            $GLOBALS['tenant_context'] = $tenant_context;
            $pdo = $tenant_runtime['pdo'];
            $tenantEmail = (string)$tenant_context['notification_email'];
            $tenantQrImage = (string)$tenant_context['payment_qr_image'];
            $tenantQrName = trim((string)$tenant_context['payment_qr_name']);
            if (
                !filter_var($tenantEmail, FILTER_VALIDATE_EMAIL)
                || !preg_match('/\A\/[A-Za-z0-9._\/-]+\z/D', $tenantQrImage)
                || str_starts_with($tenantQrImage, '//')
                || str_contains($tenantQrImage, '..')
                || !preg_match('/\A[\p{L}\p{S}]{1,8}\z/uD', (string)$tenant_context['currency_symbol'])
                || trim((string)$tenant_context['display_name']) === ''
                || $tenantQrName === ''
                || trim((string)$tenant_context['store_name']) === ''
                || !is_numeric($tenant_context['store_lat'])
                || !is_numeric($tenant_context['store_lng'])
                || (float)$tenant_context['store_lat'] < -90
                || (float)$tenant_context['store_lat'] > 90
                || (float)$tenant_context['store_lng'] < -180
                || (float)$tenant_context['store_lng'] > 180
            ) {
                throw new RuntimeException('Tenant store settings are incomplete.');
            }
            $adminAlertEmail = $tenantEmail;
            $siteName = (string)$tenant_context['display_name'];
            $siteUrl = 'https://' . \MyVegBasket\Platform\TenantResolver::normalizeHost($_SERVER['HTTP_HOST']);
            $siteCurrency = (string)$tenant_context['currency_symbol'];
            $storeName = (string)$tenant_context['store_name'];
            $storeLat = (float)$tenant_context['store_lat'];
            $storeLng = (float)$tenant_context['store_lng'];
            $paymentQrImage = $tenantQrImage;
            $paymentQrName = $tenantQrName;
            $paymentMode = 'upi_qr';
        }
    } catch (\MyVegBasket\Platform\TenantDomainNotFoundException $e) {
        http_response_code(404);
        exit('Store not found.');
    } catch (InvalidArgumentException $e) {
        http_response_code(404);
        exit('Store not found.');
    } catch (Throwable $e) {
        error_log('Tenant runtime bootstrap failed: ' . $e->getMessage());
        http_response_code(503);
        exit('Store temporarily unavailable.');
    }

}

define('RAZORPAY_KEY_ID', $razorpayKeyId);
define('RAZORPAY_KEY_SECRET', $razorpayKeySecret);
define('PAYMENT_MODE', $paymentMode);
define('PAYMENT_QR_IMAGE', $paymentQrImage);
define('PAYMENT_QR_NAME', $paymentQrName);
define('ADMIN_ALERT_EMAIL', $adminAlertEmail);
define('ADMIN_ALERT_EMAIL_ENABLED', $adminAlertEmailEnabled);
define('SITE_NAME', $siteName);
define('SITE_URL', $siteUrl);
define('SITE_CURRENCY', $siteCurrency);
define('STORE_LAT', $storeLat);
define('STORE_LNG', $storeLng);
define('STORE_NAME', $storeName);

function is_tenant_request() {
    return isset($GLOBALS['tenant_context']) && is_array($GLOBALS['tenant_context']);
}

// ---- Self-healing schema guard ----
// Previously ensure_management_schema() only ran on admin pages (called from
// admin/includes/auth.php), so if a customer placed an order, or a rider
// logged in, before any admin page had loaded on a fresh deploy, tables like
// dark_stores or columns like orders.rider_id / the widened order_status
// might not exist yet — causing exactly the "auto-assign failed" / "rider
// can't pick up" errors reported in practice. Running it from here instead
// means EVERY request (customer, rider, or admin) self-heals the schema.
// Throttled via a marker file so it only actually re-checks every 5 minutes,
// not on every single page view.
function maybe_heal_schema($pdo) {
    $marker = sys_get_temp_dir() . '/vegbasket_schema_healed.flag';
    $lastRun = @filemtime($marker);
    if ($lastRun !== false && (time() - $lastRun) < 300) {
        return;
    }
    try {
        ensure_management_schema($pdo);
    } catch (Throwable $e) {
        // Never let a schema-heal failure break the page that triggered it.
    }
    @touch($marker);
}
if (!is_tenant_request()) {
    maybe_heal_schema($pdo);
}

// ---- Application security helpers ----
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function verify_csrf($token) {
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
function require_csrf($token = null) {
    if ($token !== null) {
        $_POST['csrf_token'] = $token;
    }
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        http_response_code(419);
        exit('Invalid security token. Please go back and try again.');
    }
}
function admin_role() {
    return $_SESSION['admin_role'] ?? null;
}
function is_admin_role() {
    return admin_role() === 'admin';
}

// Which dark store (physical location) the logged-in admin/staff session is
// restricted to, or null if they can see/act on every store — true for role
// 'admin' always, and also for staff/delivery accounts not yet assigned to
// a specific store (keeps older single-store installs working unchanged).
function session_store_id() {
    if (admin_role() === 'admin') return null;
    $id = $_SESSION['admin_store_id'] ?? null;
    return $id ? (int)$id : null;
}
function is_store_restricted() {
    return session_store_id() !== null;
}

// Pages every logged-in admin user can always reach, regardless of role,
// so nobody gets locked out of their own dashboard or the logout link.
function rbac_always_allowed_pages() {
    return ['dashboard.php', 'logout.php', 'index.php', 'change_password.php'];
}

// Returns the list of admin/*.php page filenames a given role is allowed
// to open. Admins always get null (meaning "all pages", checked separately).
function get_role_allowed_pages($pdo, $role) {
    if ($role === 'admin') return null;
    try {
        $st = $pdo->prepare('SELECT page FROM role_page_permissions WHERE role = ? ORDER BY page');
        $st->execute([$role]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return [];
    }
}

// Central RBAC gate: call this after confirming the user is logged in.
// Admin passes through untouched. Staff/Delivery are redirected to their
// dashboard (with a flash message) if the current page isn't in their
// role's allowed list.
function require_page_access($pdo, $currentPage) {
    $role = admin_role();
    if ($role === 'admin' || $role === null) return;
    if (in_array($currentPage, rbac_always_allowed_pages(), true)) return;

    // Order actions are used from the Orders workspace and follow the same
    // role permission as that page.
    $orderWorkflowPages = [
        'update_order.php',
        'update_order_status.php',
        'assign_picker.php',
        'assign_rider.php',
        'picking_sheet.php',
    ];
    if (in_array($currentPage, $orderWorkflowPages, true)) {
        $currentPage = 'orders.php';
    }

    // store_procurement.php isn't gated by the normal per-role table — it's
    // a per-user grant (admins.can_procure) combined with that user's own
    // store being in 'independent' mode, so it needs its own check instead
    // of a role-wide allow-list entry that every staff member would share.
    if ($currentPage === 'store_procurement.php') {
        if (can_access_store_procurement($pdo)) return;
        if (defined('JSON_API_REQUEST') && JSON_API_REQUEST) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'You do not have permission to access that page.']);
            exit;
        }
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'You do not have permission to access that page.'];
        header('Location: dashboard.php');
        exit;
    }

    $allowed = get_role_allowed_pages($pdo, $role);
    if (in_array($currentPage, $allowed, true)) return;

    if (defined('JSON_API_REQUEST') && JSON_API_REQUEST) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'You do not have permission to manage orders.']);
        exit;
    }
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'You do not have permission to access that page.'];
    header('Location: dashboard.php');
    exit;
}

// True if the currently logged-in user is allowed to open
// store_procurement.php: always true for admin (they can manage any
// independent store via a dropdown), otherwise only true for a staff login
// that an admin has specifically flagged can_procure = 1 AND whose assigned
// store is itself set to procurement_mode = 'independent'.
function can_access_store_procurement($pdo) {
    if (admin_role() === 'admin') return true;
    $adminId = $_SESSION['admin_id'] ?? null;
    if (!$adminId) return false;
    try {
        $st = $pdo->prepare("SELECT a.can_procure, ds.procurement_mode FROM admins a
            LEFT JOIN dark_stores ds ON ds.id = a.dark_store_id WHERE a.id = ?");
        $st->execute([(int)$adminId]);
        $row = $st->fetch();
        return (bool)$row && (int)$row['can_procure'] === 1 && ($row['procurement_mode'] ?? '') === 'independent';
    } catch (Throwable $e) {
        return false;
    }
}
function can_manage_inventory() {
    return in_array(admin_role(), ['admin','staff'], true);
}
function auto_sale_price($cost) {
    return round((float)$cost * 1.45, 2);
}

// ---- Small helpers used across the site ----
function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function is_serviceable_delivery_pincode($pincode) {
    $pincode = trim((string)$pincode);
    return preg_match('/\A[0-9]{6}\z/', $pincode) === 1
        && in_array($pincode, array_values(get_serviceable_delivery_areas()), true);
}

function get_serviceable_delivery_areas() {
    return [
        'Fursungi / Bhekrai Nagar' => '412308',
        'Magarpatta City (Hadapsar)' => '411013',
        'Magarpatta City (Kharadi side)' => '411028',
        'Wanowrie' => '411040',
        'Kondhwa Budruk / Khurd' => '411048',
        'Undri / Pisoli' => '411060',
        'Manjari Budruk' => '412307',
        'Uruli Devachi' => '412308',
        'Mundhwa' => '411036',
        'Panchavati' => '422003',
    ];
}

function get_serviceable_delivery_area_aliases() {
    return [
        'Fursungi / Bhekrai Nagar' => ['Fursungi', 'Bhekrai Nagar', 'Bhekrai', 'फुरसुंगी', 'भेकराई नगर'],
        'Magarpatta City (Hadapsar)' => ['Magarpatta', 'Magarpatta City', 'Hadapsar', 'मगरपट्टा', 'हडपसर'],
        'Magarpatta City (Kharadi side)' => ['Kharadi', 'खराडी'],
        'Wanowrie' => ['Wanowrie', 'Wanwadi', 'वानवडी', 'वानोरी'],
        'Kondhwa Budruk / Khurd' => ['Kondhwa', 'Kondhwa Budruk', 'Kondhwa Khurd', 'कोंढवा'],
        'Undri / Pisoli' => ['Undri', 'Pisoli', 'उंड्री', 'पिसोळी'],
        'Manjari Budruk' => ['Manjari', 'Manjari Budruk', 'मांजरी', 'मांजरी बुद्रुक'],
        'Uruli Devachi' => ['Uruli Devachi', 'Uruli', 'उरुळी देवाची', 'उरुळी'],
        'Mundhwa' => ['Mundhwa', 'मुंढवा'],
        'Panchavati' => ['Panchavati', 'Panchawati', 'पंचवटी'],
    ];
}

function is_serviceable_delivery_area($area, $pincode) {
    $areas = get_serviceable_delivery_areas();
    $area = trim((string)$area);
    $pincode = trim((string)$pincode);
    return isset($areas[$area]) && hash_equals($areas[$area], $pincode);
}

function cart_count() {
    global $pdo;
    reconcile_cart_stock($pdo);
    if (empty($_SESSION['cart'])) return 0;
    return array_sum(array_column($_SESSION['cart'], 'qty'));
}

function cart_total() {
    global $pdo;
    reconcile_cart_stock($pdo);
    refresh_cart_prices($pdo);
    if (empty($_SESSION['cart'])) return 0;
    $total = 0;
    foreach ($_SESSION['cart'] as $item) {
        $total += $item['price'] * $item['qty'];
    }
    return $total;
}

// ---- Delivery charge ----
// Free delivery from DELIVERY_FREE_THRESHOLD upwards; a flat charge below it.
define('DELIVERY_CHARGE', 25);
define('DELIVERY_FREE_THRESHOLD', 99);

function get_delivery_charge($subtotal) {
    return $subtotal >= DELIVERY_FREE_THRESHOLD ? 0 : DELIVERY_CHARGE;
}

function cart_grand_total() {
    global $pdo;
    $subtotal = cart_total();
    return get_cart_offer_totals($pdo, $subtotal)['total'];
}

// ---- WhatsApp cart order link ----
define('WHATSAPP_NUMBER', '917972381861');

// Builds a readable "Item Name / Quantity / Total Price" message from the
// current cart and returns a ready-to-use https://wa.me/... click-to-chat URL.
function cart_whatsapp_url() {
    $cart = $_SESSION['cart'] ?? [];

    $lines = ['Hello, I would like to order the following items:', ''];

    if (empty($cart)) {
        $lines[] = 'My cart is empty.';
    } else {
        foreach ($cart as $item) {
            $qty = (int)($item['qty'] ?? 0);
            $price = (float)($item['price'] ?? 0);
            $lineTotal = $qty * $price;

            $lines[] = 'Item Name: ' . ($item['name'] ?? 'Unknown Item');
            $lines[] = 'Quantity: ' . $qty . (!empty($item['unit']) ? ' ' . $item['unit'] : '');
            $lines[] = 'Total Price: ' . SITE_CURRENCY . number_format($lineTotal, 2);
            $lines[] = '--------------------';
        }
        $lines[] = 'Grand Total: ' . SITE_CURRENCY . number_format(cart_grand_total(), 2);
    }

    $message = implode("\n", $lines);
    return 'https://wa.me/' . WHATSAPP_NUMBER . '?text=' . rawurlencode($message);
}

// ---- Offers / coupon codes ----

// Fetches every currently-redeemable offer (active, not expired) for
// display on the public Offers page.
function get_active_offers($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM offers WHERE is_active = 1 AND (valid_until IS NULL OR valid_until >= CURDATE()) ORDER BY created_at DESC");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        // Table doesn't exist yet (migration not run) — degrade to "no
        // offers" instead of taking the whole homepage down.
        return [];
    }
}

function get_active_storefront_banners($pdo) {
    try {
        $stmt = $pdo->query(
            "SELECT * FROM storefront_banners
             WHERE is_active = 1
             ORDER BY sort_order ASC, id DESC"
        );
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        if ((string)$e->getCode() !== '42S02') {
            throw $e;
        }
        error_log('Storefront banners are unavailable; run migration_storefront_banners.sql.');
        return [];
    }
}

// Validates a coupon code against the cart subtotal and returns what it's
// worth, without trusting anything from the browser. Returns:
//   ['valid' => true, 'offer' => [...], 'discount' => 12.50, 'free_delivery' => bool]
// or ['valid' => false, 'message' => '...']
function validate_coupon($pdo, $code, $subtotal) {
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['valid' => false, 'message' => 'Enter a coupon code.'];
    }

    $stmt = $pdo->prepare("SELECT * FROM offers WHERE coupon_code = ? AND is_active = 1");
    try {
        $stmt->execute([$code]);
    } catch (PDOException $e) {
        return ['valid' => false, 'message' => 'Coupons aren\'t set up yet on this site.'];
    }
    $offer = $stmt->fetch();

    if (!$offer) {
        return ['valid' => false, 'message' => 'Invalid or expired coupon code.'];
    }
    if ($offer['valid_until'] && $offer['valid_until'] < date('Y-m-d')) {
        return ['valid' => false, 'message' => 'This coupon has expired.'];
    }
    if ($subtotal < $offer['min_order_amount']) {
        return ['valid' => false, 'message' => 'This coupon needs a minimum order of ' . SITE_CURRENCY . number_format($offer['min_order_amount'], 2) . '.'];
    }

    $discount = 0;
    $freeDelivery = false;

    if ($offer['discount_type'] === 'percent') {
        $discount = min((float)$subtotal, round($subtotal * ($offer['discount_value'] / 100), 2));
    } elseif ($offer['discount_type'] === 'flat') {
        $discount = min((float)$offer['discount_value'], $subtotal);
    } elseif ($offer['discount_type'] === 'free_delivery') {
        $freeDelivery = true;
    }

    return ['valid' => true, 'offer' => $offer, 'discount' => $discount, 'free_delivery' => $freeDelivery];
}

function get_automatic_offer_savings($pdo, $subtotal) {
    try {
        $stmt = $pdo->prepare(
            "SELECT * FROM offers
             WHERE is_active = 1 AND auto_apply = 1
               AND (valid_until IS NULL OR valid_until >= CURDATE())
               AND min_order_amount <= ?
             ORDER BY created_at DESC"
        );
        $stmt->execute([(float)$subtotal]);
        $offers = $stmt->fetchAll();
    } catch (PDOException $e) {
        if (!in_array((string)$e->getCode(), ['42S02', '42S22'], true)) {
            throw $e;
        }
        error_log('Automatic offers are unavailable; run migration_automatic_offers.sql after setting up the offers table.');
        return [
            'discount' => 0.0,
            'discount_offer' => null,
            'free_delivery' => false,
            'free_delivery_offer' => null,
        ];
    }

    $bestDiscount = 0.0;
    $discountOffer = null;
    $freeDeliveryOffer = null;
    foreach ($offers as $offer) {
        if ($offer['discount_type'] === 'free_delivery') {
            $freeDeliveryOffer = $offer;
            continue;
        }

        $discount = $offer['discount_type'] === 'percent'
            ? min((float)$subtotal, round((float)$subtotal * ((float)$offer['discount_value'] / 100), 2))
            : min((float)$offer['discount_value'], (float)$subtotal);
        if ($discount > $bestDiscount) {
            $bestDiscount = $discount;
            $discountOffer = $offer;
        }
    }

    return [
        'discount' => $bestDiscount,
        'discount_offer' => $discountOffer,
        'free_delivery' => $freeDeliveryOffer !== null,
        'free_delivery_offer' => $freeDeliveryOffer,
    ];
}

function get_cart_offer_totals($pdo, $subtotal) {
    $automaticSavings = get_automatic_offer_savings($pdo, $subtotal);
    $discount = $automaticSavings['discount'];
    $freeDelivery = $automaticSavings['free_delivery'];
    $coupon = null;

    if (!empty($_SESSION['applied_coupon_code'])) {
        $couponCheck = validate_coupon($pdo, $_SESSION['applied_coupon_code'], $subtotal);
        if ($couponCheck['valid']) {
            $coupon = $couponCheck;
            $discount = $couponCheck['discount'];
            $freeDelivery = $freeDelivery || $couponCheck['free_delivery'];
        }
    }

    $deliveryCharge = $freeDelivery ? 0 : get_delivery_charge($subtotal);
    return [
        'automatic_savings' => $automaticSavings,
        'coupon' => $coupon,
        'discount' => $discount,
        'delivery_charge' => $deliveryCharge,
        'total' => (float)$subtotal - $discount + $deliveryCharge,
    ];
}

// MySQL's CURRENT_TIMESTAMP stores time in the server's own timezone
// (UTC on most hosts, including Hostinger by default), but the shop and
// its customers are in India. Use this everywhere a stored date/time is
// shown to a person, instead of raw date(strtotime(...)), which just
// reads the UTC clock time as if it were already IST.
function format_ist($mysqlDatetime, $format = 'd M Y, h:i A') {
    if (!$mysqlDatetime) return '';
    try {
        $dt = new DateTime($mysqlDatetime, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));
        return $dt->format($format);
    } catch (Exception $e) {
        return date($format, strtotime($mysqlDatetime));
    }
}

function get_order_refresh_version(array $orders): string {
    $snapshot = [];
    foreach ($orders as $order) {
        $snapshot[] = [
            'id' => (int)$order['id'],
            'order_status' => (string)$order['order_status'],
            'payment_status' => (string)$order['payment_status'],
            'rider_id' => $order['rider_id'] !== null ? (int)$order['rider_id'] : null,
            'rider_accepted_at' => $order['rider_accepted_at'] ?? null,
            'assigned_picker_id' => $order['assigned_picker_id'] !== null ? (int)$order['assigned_picker_id'] : null,
            'total_amount' => (string)$order['total_amount'],
        ];
    }
    usort($snapshot, static fn(array $left, array $right): int => $left['id'] <=> $right['id']);

    return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function get_order_items_by_order_ids(PDO $pdo, array $orderIds): array {
    $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
    if (!$orderIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT oi.order_id, oi.name, oi.quantity, oi.price, oi.subtotal, oi.variant_label, v.unit
         FROM order_items oi
         LEFT JOIN vegetables v ON v.id = oi.vegetable_id
         WHERE oi.order_id IN ($placeholders)
         ORDER BY oi.order_id, oi.id"
    );
    $stmt->execute($orderIds);

    $itemsByOrder = [];
    foreach ($stmt->fetchAll() as $item) {
        $itemsByOrder[(int)$item['order_id']][] = $item;
    }

    return $itemsByOrder;
}

function get_admin_order_refresh_version(PDO $pdo, ?int $storeId = null): string {
    if ($storeId === null) {
        $stmt = $pdo->query('SELECT id, order_status, payment_status, rider_id, rider_accepted_at, assigned_picker_id, packing_completed_at, total_amount FROM orders');
    } else {
        $stmt = $pdo->prepare('SELECT id, order_status, payment_status, rider_id, rider_accepted_at, assigned_picker_id, packing_completed_at, total_amount FROM orders WHERE dark_store_id = ? OR dark_store_id IS NULL');
        $stmt->execute([$storeId]);
    }

    return get_order_refresh_version($stmt->fetchAll());
}

function get_order_status_options() {
    return [
        'pending'                    => 'Pending',
        'placed'                     => 'Order Placed',
        'processing'                 => 'Preparing',
        'ready_for_pickup'          => 'Ready for Pickup',
        'assigning_rider'           => 'Assigning Rider',
        'delivery_partner_assigned' => 'Delivery Partner Assigned',
        'out_for_delivery'          => 'Out for Delivery',
        'arriving_soon'             => 'Arriving Soon',
        'delivered'                 => 'Delivered',
        'cancelled'                 => 'Cancelled',
    ];
}

function get_delivery_status_steps() {
    return [
        'placed'                     => 'Order Placed',
        'processing'                 => 'Preparing',
        'ready_for_pickup'          => 'Ready for Pickup',
        'assigning_rider'           => 'Assigning Rider',
        'delivery_partner_assigned' => 'Delivery Partner Assigned',
        'out_for_delivery'          => 'Out for Delivery',
        'arriving_soon'             => 'Arriving Soon',
        'delivered'                 => 'Delivered',
    ];
}

function normalize_order_status($status) {
    $status = strtolower(trim((string) $status));
    $aliases = [
        'packing'                  => 'processing',
        'preparing'                => 'processing',
        'ready_to_dispatch'        => 'ready_for_pickup',
        'assigning'                => 'assigning_rider',
        'assigning_rider'          => 'assigning_rider',
        'dispatched'               => 'out_for_delivery',
        'picked_up'                => 'out_for_delivery',
        'on_the_way'               => 'out_for_delivery',
        'driver_assigned'          => 'delivery_partner_assigned',
        'delivery_partner_assigned' => 'delivery_partner_assigned',
        'arriving'                 => 'arriving_soon',
        'completed'                => 'delivered',
    ];

    if (isset($aliases[$status])) {
        return $aliases[$status];
    }

    return array_key_exists($status, get_order_status_options()) ? $status : 'placed';
}

function get_allowed_order_status_transitions() {
    return [
        'pending' => ['placed', 'cancelled'],
        'placed' => ['processing', 'cancelled'],
        'processing' => ['ready_for_pickup', 'cancelled'],
        'ready_for_pickup' => ['assigning_rider', 'cancelled'],
        'assigning_rider' => ['delivery_partner_assigned', 'ready_for_pickup', 'cancelled'],
        'delivery_partner_assigned' => ['out_for_delivery', 'ready_for_pickup', 'cancelled'],
        'out_for_delivery' => ['arriving_soon', 'delivered', 'cancelled'],
        'arriving_soon' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];
}

function can_transition_order_status($fromStatus, $toStatus) {
    $fromStatus = normalize_order_status($fromStatus);
    $toStatus = normalize_order_status($toStatus);
    if ($fromStatus === $toStatus) {
        return true;
    }
    $transitions = get_allowed_order_status_transitions();
    return in_array($toStatus, $transitions[$fromStatus] ?? [], true);
}

// Online checkout, Razorpay verification, and the billing/POS counter all
// deduct vegetables.stock the instant an order is created, and each of those
// deductions is logged as a 'sale' row in inventory_movements (quantity in
// the vegetable's own base unit — kg/litre/piece — already converted from
// whatever display unit the customer/cashier picked). When an order is
// later cancelled, that stock was never actually used, so it must be added
// back — otherwise live stock keeps drifting lower than what's really on
// the shelf every time an order is cancelled.
//
// We reverse the exact 'sale' movements instead of recalculating from
// order_items, since order_items.quantity is stored in the original display
// unit (grams/packs) while inventory_movements already has the correct
// base-unit amount that was actually subtracted from stock.
//
// Safe to call multiple times for the same order — it no-ops if this order
// was already restocked once (idempotency guard via the 'adjustment' row
// it leaves behind). Does not manage its own transaction, so it can be
// called from inside a caller's already-open transaction.
function restock_cancelled_order($pdo, $orderId) {
    $orderId = (int)$orderId;
    if ($orderId <= 0) return;

    $already = $pdo->prepare("SELECT COUNT(*) FROM inventory_movements WHERE reference_id = ? AND movement_type = 'adjustment' AND notes = 'Order cancelled: stock restored'");
    $already->execute([$orderId]);
    if ((int)$already->fetchColumn() > 0) {
        return;
    }

    $sums = $pdo->prepare("SELECT vegetable_id, SUM(quantity) AS total_qty FROM inventory_movements WHERE reference_id = ? AND movement_type = 'sale' GROUP BY vegetable_id");
    $sums->execute([$orderId]);
    $rows = $sums->fetchAll();
    if (!$rows) return;

    $restock = $pdo->prepare("UPDATE vegetables SET stock = stock + ? WHERE id = ?");
    $logMovement = $pdo->prepare("INSERT INTO inventory_movements (vegetable_id, movement_type, quantity, reference_id, notes) VALUES (?, 'adjustment', ?, ?, 'Order cancelled: stock restored')");

    foreach ($rows as $row) {
        $restoreQty = abs((float)$row['total_qty']); // 'sale' movements are stored as negative quantities
        if ($restoreQty <= 0) continue;
        $restock->execute([$restoreQty, (int)$row['vegetable_id']]);
        $logMovement->execute([(int)$row['vegetable_id'], $restoreQty, $orderId]);
    }
}

function haversine_km($lat1, $lng1, $lat2, $lng2) {
    $lat1 = (float)$lat1;
    $lng1 = (float)$lng1;
    $lat2 = (float)$lat2;
    $lng2 = (float)$lng2;
    $radius = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) * sin($dLng / 2);
    return $radius * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function estimate_eta_minutes($distanceKm) {
    $distanceKm = max((float)$distanceKm, 0.1);
    return (int)max(4, round(($distanceKm / 24) * 60));
}

// =========================================================================
// Multi-store stock: products in stock_mode='shared' always use the single
// vegetables.stock column (unchanged, original behaviour). Products in
// stock_mode='per_store' keep an independent number per dark store in
// store_inventory — a sale/wastage/purchase at Store A never touches
// Store B's count for that product.
// =========================================================================

// Current available stock for a product, store-aware. $darkStoreId is
// ignored for shared-mode products (and for per_store ones with no store
// given, which falls back to 0 since there's no single "the" stock then).
function get_effective_stock($pdo, $vegId, $darkStoreId = null) {
    $st = $pdo->prepare("SELECT stock, stock_mode FROM vegetables WHERE id = ?");
    $st->execute([$vegId]);
    $row = $st->fetch();
    if (!$row) return 0.0;
    if (($row['stock_mode'] ?? 'shared') !== 'per_store' || empty($darkStoreId)) {
        return (float)$row['stock'];
    }
    $storeSt = $pdo->prepare("SELECT stock FROM store_inventory WHERE dark_store_id = ? AND vegetable_id = ?");
    $storeSt->execute([$darkStoreId, $vegId]);
    $stock = $storeSt->fetchColumn();
    return $stock !== false ? (float)$stock : 0.0;
}

// The public storefront (shop listing, add-to-cart cap, cart page) doesn't
// know which dark store an order will be fulfilled from until checkout
// resolves the delivery address — so it can't show one store's exact stock
// number. Instead it shows/caps against the TOTAL available across every
// store for per_store products (summed from store_inventory), or the plain
// shared vegetables.stock otherwise. This is only ever a display/soft-cap
// value — apply_stock_delta() still does the real, store-specific,
// race-safe check at the moment of actual checkout.
function get_storefront_display_stock($pdo, $vegId, $stockMode, $sharedStock) {
    if (($stockMode ?? 'shared') !== 'per_store') {
        return (float)$sharedStock;
    }
    $st = $pdo->prepare("SELECT COALESCE(SUM(stock),0) FROM store_inventory WHERE vegetable_id = ?");
    $st->execute([$vegId]);
    return (float)$st->fetchColumn();
}

function get_cart_item_stock_limit($pdo, $vegId, $stock, $unit, $variantId = null) {
    $max = (int)$stock;
    if ($variantId) {
        try {
            $vstmt = $pdo->prepare("SELECT label FROM vegetable_variants WHERE id = ? AND vegetable_id = ?");
            $vstmt->execute([(int)$variantId, (int)$vegId]);
            $variant = $vstmt->fetch();
            if ($variant) {
                $fraction = size_fraction_of_base_unit($variant['label'], $unit);
                if ($fraction !== null && $fraction > 0) {
                    $max = (int)floor((float)$stock / $fraction);
                }
            }
        } catch (PDOException $e) {
            // Older installations may not have the optional variants table.
        }
    }
    return max(0, $max);
}

function reconcile_cart_stock($pdo) {
    if (empty($_SESSION['cart'])) return;

    $productStmt = $pdo->prepare("SELECT id, stock, stock_mode, unit, is_active FROM vegetables WHERE id = ?");
    foreach ($_SESSION['cart'] as $key => $item) {
        $productStmt->execute([(int)($item['id'] ?? 0)]);
        $product = $productStmt->fetch();
        if (!$product || !(int)$product['is_active']) {
            unset($_SESSION['cart'][$key]);
            continue;
        }
        $stock = get_storefront_display_stock($pdo, $product['id'], $product['stock_mode'] ?? 'shared', $product['stock']);
        $max = get_cart_item_stock_limit($pdo, $product['id'], $stock, $product['unit'], $item['variant_id'] ?? null);
        if ($max <= 0) {
            unset($_SESSION['cart'][$key]);
            continue;
        }
        $_SESSION['cart'][$key]['qty'] = min((int)$item['qty'], $max);
    }
}

// Atomically applies a stock change (negative = sale/wastage deduction,
// positive = purchase/return/restock) to the correct pool for this product
// — store_inventory if it's a per_store product and a store was given,
// otherwise the shared vegetables.stock column. Returns true if applied,
// false if it would have gone negative (never lets stock dip below 0),
// unless $clamp is true, in which case it clamps to exactly 0 instead of
// rejecting (used when reversing/undoing a previous stock-adding entry,
// where "can't go below 0" should just mean "stop at 0", not fail).
function apply_stock_delta($pdo, $vegId, $delta, $darkStoreId = null, $clamp = false) {
    $modeSt = $pdo->prepare("SELECT stock_mode FROM vegetables WHERE id = ? FOR UPDATE");
    $modeSt->execute([$vegId]);
    $mode = $modeSt->fetchColumn();
    $isPerStore = ($mode === 'per_store') && !empty($darkStoreId);

    if (!$isPerStore) {
        if ($clamp) {
            $pdo->prepare("UPDATE vegetables SET stock = GREATEST(stock + ?, 0) WHERE id = ?")->execute([$delta, $vegId]);
            return true;
        }
        $upd = $pdo->prepare("UPDATE vegetables SET stock = stock + ? WHERE id = ? AND stock + ? >= 0");
        $upd->execute([$delta, $vegId, $delta]);
        return $upd->rowCount() > 0;
    }

    // Make sure a row exists for this store/product pair before locking it.
    $pdo->prepare("INSERT IGNORE INTO store_inventory (dark_store_id, vegetable_id, stock) VALUES (?, ?, 0)")
        ->execute([$darkStoreId, $vegId]);
    $lockSt = $pdo->prepare("SELECT stock FROM store_inventory WHERE dark_store_id = ? AND vegetable_id = ? FOR UPDATE");
    $lockSt->execute([$darkStoreId, $vegId]);
    $current = $lockSt->fetchColumn();
    if ($current === false) return false;
    if ((float)$current + $delta < 0) {
        if (!$clamp) return false;
        $delta = -(float)$current;
    }

    $upd = $pdo->prepare("UPDATE store_inventory SET stock = stock + ? WHERE dark_store_id = ? AND vegetable_id = ?");
    $upd->execute([$delta, $darkStoreId, $vegId]);
    return true;
}

// =========================================================================
// Quick-commerce dispatch: Dark Store geofencing, rider allocation, ETA
// =========================================================================

// Finds the dark store hub nearest to a given lat/lng. Always returns the
// closest ACTIVE store (never blocks an order just because geofencing
// missed), but flags whether it's actually within that store's own
// service_radius_km via 'in_range' so callers can warn/handle accordingly.
// Returns null only if there are no active dark stores at all yet.
function find_nearest_dark_store($pdo, $lat, $lng) {
    if ($lat === null || $lng === null || $lat === '' || $lng === '') return null;
    try {
        $stores = $pdo->query("SELECT * FROM dark_stores WHERE is_active = 1")->fetchAll();
    } catch (PDOException $e) {
        return null;
    }
    if (!$stores) return null;

    $best = null;
    $bestDistanceKm = null;
    foreach ($stores as $store) {
        $distanceKm = haversine_km($store['lat'], $store['lng'], $lat, $lng);
        if ($best === null || $distanceKm < $bestDistanceKm) {
            $best = $store;
            $bestDistanceKm = $distanceKm;
        }
    }

    $best['distance_km'] = round($bestDistanceKm, 3);
    $best['in_range'] = $bestDistanceKm <= (float)$best['service_radius_km'];
    return $best;
}

// Best-effort estimate of where a rider currently is, in priority order:
// 1) the live GPS ping from any order they're actively delivering right now,
// 2) a manually-set base_lat/base_lng on their own rider profile,
// 3) the dark store hub they're stationed at,
// 4) the site's single default store location, as a last resort.
function get_rider_current_location($pdo, array $rider) {
    try {
        $st = $pdo->prepare("SELECT delivery_lat, delivery_lng FROM orders
            WHERE rider_id = ? AND order_status IN ('delivery_partner_assigned','out_for_delivery','arriving_soon')
            AND delivery_lat IS NOT NULL AND delivery_lng IS NOT NULL
            ORDER BY location_updated_at DESC LIMIT 1");
        $st->execute([$rider['id']]);
        $row = $st->fetch();
        if ($row && $row['delivery_lat'] !== null && $row['delivery_lng'] !== null) {
            return ['lat' => (float)$row['delivery_lat'], 'lng' => (float)$row['delivery_lng']];
        }
    } catch (PDOException $e) {
        // orders table may not have these columns on a very old install — fall through
    }

    if (!empty($rider['base_lat']) && !empty($rider['base_lng'])) {
        return ['lat' => (float)$rider['base_lat'], 'lng' => (float)$rider['base_lng']];
    }

    if (!empty($rider['dark_store_id'])) {
        try {
            $st = $pdo->prepare("SELECT lat, lng FROM dark_stores WHERE id = ?");
            $st->execute([$rider['dark_store_id']]);
            $store = $st->fetch();
            if ($store) return ['lat' => (float)$store['lat'], 'lng' => (float)$store['lng']];
        } catch (PDOException $e) {
            // dark_stores table may not exist yet — fall through
        }
    }

    return ['lat' => STORE_LAT, 'lng' => STORE_LNG];
}

// Smart Rider Allocation: finds the nearest currently-AVAILABLE rider
// stationed at the given dark store's hub. Riders idle near their hub
// between deliveries, so distance is measured rider -> store. Returns null
// if every rider at that hub is busy/offline/inactive.
function allocate_nearest_available_rider($pdo, $darkStoreId) {
    if (empty($darkStoreId)) return null;

    try {
        $st = $pdo->prepare("SELECT r.* FROM riders r
            WHERE r.is_active = 1 AND r.availability_status = 'available' AND r.dark_store_id = ?
              AND EXISTS (SELECT 1 FROM worker_attendance wa
                  WHERE wa.worker_type = 'rider' AND wa.worker_id = r.id AND wa.clock_out_at IS NULL)");
        $st->execute([$darkStoreId]);
        $candidates = $st->fetchAll();
    } catch (PDOException $e) {
        return null;
    }
    if (!$candidates) return null;

    try {
        $storeSt = $pdo->prepare("SELECT lat, lng FROM dark_stores WHERE id = ?");
        $storeSt->execute([$darkStoreId]);
        $store = $storeSt->fetch();
    } catch (PDOException $e) {
        $store = null;
    }
    if (!$store) return null;

    $best = null;
    $bestDistanceKm = null;
    foreach ($candidates as $rider) {
        $loc = get_rider_current_location($pdo, $rider);
        $distanceKm = haversine_km($loc['lat'], $loc['lng'], $store['lat'], $store['lng']);
        if ($best === null || $distanceKm < $bestDistanceKm) {
            $best = $rider;
            $bestDistanceKm = $distanceKm;
        }
    }

    $best['distance_km'] = round($bestDistanceKm, 3);
    return $best;
}

function auto_assign_ready_order_to_nearest_rider($pdo, $orderId) {
    $orderId = (int)$orderId;
    if ($orderId <= 0) {
        return ['assigned' => false, 'reason' => 'Invalid order'];
    }

    try {
        $order = get_order_with_geocoded_address($pdo, $orderId);
        if (!$order || normalize_order_status($order['order_status']) !== 'ready_for_pickup') {
            return ['assigned' => false, 'reason' => 'Order is no longer waiting for a rider'];
        }
        if (!empty($order['rider_id'])) {
            return ['assigned' => false, 'reason' => 'A rider is already assigned'];
        }

        $darkStoreId = (int)($order['dark_store_id'] ?? 0);
        if (!$darkStoreId) {
            $store = find_nearest_dark_store($pdo, $order['address_lat'] ?? null, $order['address_lng'] ?? null);
            if (!$store) {
                return ['assigned' => false, 'reason' => 'No active dark store could be found'];
            }
            $darkStoreId = (int)$store['id'];
            $pdo->prepare('UPDATE orders SET dark_store_id = ? WHERE id = ? AND dark_store_id IS NULL')
                ->execute([$darkStoreId, $orderId]);
            auto_assign_picker_for_order($pdo, $orderId, $darkStoreId);
        }

        $storeStmt = $pdo->prepare('SELECT lat, lng FROM dark_stores WHERE id = ? AND is_active = 1');
        $storeStmt->execute([$darkStoreId]);
        $store = $storeStmt->fetch();
        if (!$store) {
            return ['assigned' => false, 'reason' => 'The order dark store is unavailable'];
        }

        $pdo->beginTransaction();
        $lockOrder = $pdo->prepare('SELECT id, rider_id, order_status, dark_store_id FROM orders WHERE id = ? FOR UPDATE');
        $lockOrder->execute([$orderId]);
        $freshOrder = $lockOrder->fetch();
        if (!$freshOrder || normalize_order_status($freshOrder['order_status']) !== 'ready_for_pickup' || !empty($freshOrder['rider_id'])) {
            $pdo->rollBack();
            return ['assigned' => false, 'reason' => 'Order is no longer waiting for a rider'];
        }
        if ((int)$freshOrder['dark_store_id'] !== $darkStoreId) {
            $pdo->rollBack();
            return ['assigned' => false, 'reason' => 'The order dark store changed; retry assignment'];
        }

        $ridersStmt = $pdo->prepare("SELECT r.* FROM riders r
            WHERE r.is_active = 1 AND r.availability_status = 'available' AND r.dark_store_id = ?
              AND EXISTS (SELECT 1 FROM worker_attendance wa
                  WHERE wa.worker_type = 'rider' AND wa.worker_id = r.id AND wa.clock_out_at IS NULL)
              AND NOT EXISTS (
                  SELECT 1 FROM orders active_order
                  WHERE active_order.rider_id = r.id
                    AND active_order.order_status IN ('delivery_partner_assigned', 'out_for_delivery', 'arriving_soon')
              )
            FOR UPDATE");
        $ridersStmt->execute([$darkStoreId]);
        $candidates = $ridersStmt->fetchAll();
        if (!$candidates) {
            $pdo->rollBack();
            return ['assigned' => false, 'reason' => 'No available riders at this dark store'];
        }

        $best = null;
        $bestDistanceKm = null;
        foreach ($candidates as $rider) {
            $location = get_rider_current_location($pdo, $rider);
            $distanceKm = haversine_km($location['lat'], $location['lng'], $store['lat'], $store['lng']);
            if ($best === null || $distanceKm < $bestDistanceKm) {
                $best = $rider;
                $bestDistanceKm = $distanceKm;
            }
        }

        $pdo->prepare("UPDATE orders SET rider_id = ?, rider_accepted_at = NULL, order_status = 'delivery_partner_assigned', updated_at = NOW() WHERE id = ?")
            ->execute([(int)$best['id'], $orderId]);
        $pdo->prepare("UPDATE riders SET availability_status = 'busy' WHERE id = ?")
            ->execute([(int)$best['id']]);
        $pdo->commit();

        try {
            send_order_alert(
                "Order #$orderId rider assigned",
                ["Order #$orderId was automatically assigned to {$best['name']} and is waiting for pickup confirmation."]
            );
        } catch (Throwable $notificationError) {
            error_log('Rider assignment alert failed for order #' . $orderId . ': ' . $notificationError->getMessage());
        }

        return ['assigned' => true, 'rider_id' => (int)$best['id'], 'rider_name' => $best['name']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Automatic rider assignment failed for order #' . $orderId . ': ' . $e->getMessage());
        return ['assigned' => false, 'reason' => 'Automatic assignment failed; assign a rider manually'];
    }
}

// Called right after a rider is freed back to 'available' (order delivered,
// cancelled, or rejected by the rider). Instead of leaving the rider idle
// until an admin manually clicks Auto-Assign again, immediately try to hand
// them the oldest order still waiting in "Ready for Dispatch" at their own
// dark store — this is what makes the queue drain on its own instead of
// piling up in the Ready for Dispatch tab.
function auto_assign_next_order_to_rider($pdo, $riderId, $excludeOrderId = null) {
    $riderId = (int)$riderId;
    if ($riderId <= 0) return null;

    try {
        $riderSt = $pdo->prepare("SELECT id, is_active, availability_status, dark_store_id FROM riders WHERE id = ?");
        $riderSt->execute([$riderId]);
        $rider = $riderSt->fetch();
    } catch (PDOException $e) {
        return null;
    }
    if (!$rider || !$rider['is_active'] || $rider['availability_status'] !== 'available' || empty($rider['dark_store_id'])) {
        return null;
    }

    try {
        $activeOrderSt = $pdo->prepare("SELECT 1 FROM orders
            WHERE rider_id = ? AND order_status IN ('delivery_partner_assigned', 'out_for_delivery', 'arriving_soon')
            LIMIT 1");
        $activeOrderSt->execute([$riderId]);
        if ($activeOrderSt->fetchColumn()) {
            return null;
        }
        $attendanceSt = $pdo->prepare("SELECT 1 FROM worker_attendance
            WHERE worker_type = 'rider' AND worker_id = ? AND clock_out_at IS NULL
            LIMIT 1");
        $attendanceSt->execute([$riderId]);
        if (!$attendanceSt->fetchColumn()) {
            return null;
        }

        $sql = "
            SELECT id, address_lat, address_lng, dark_store_id, order_status
            FROM orders
            WHERE dark_store_id = ?
              AND order_status IN ('ready_for_pickup', 'assigning_rider')
              AND rider_id IS NULL
        ";
        $params = [$rider['dark_store_id']];
        if ($excludeOrderId) {
            $sql .= " AND id != ?";
            $params[] = (int)$excludeOrderId;
        }
        $sql .= " ORDER BY created_at ASC LIMIT 1";
        $orderSt = $pdo->prepare($sql);
        $orderSt->execute($params);
        $order = $orderSt->fetch();
    } catch (PDOException $e) {
        return null;
    }
    if (!$order) return null;

    try {
        $pdo->beginTransaction();
        // Re-check the order hasn't been grabbed by someone else and the
        // rider hasn't gone busy in the meantime (two riders freeing up at
        // once, or an admin manually assigning, could both race here).
        $lockOrder = $pdo->prepare("SELECT id, rider_id, order_status FROM orders WHERE id = ? FOR UPDATE");
        $lockOrder->execute([$order['id']]);
        $freshOrder = $lockOrder->fetch();
        $lockRider = $pdo->prepare("SELECT id, availability_status FROM riders WHERE id = ? FOR UPDATE");
        $lockRider->execute([$riderId]);
        $freshRider = $lockRider->fetch();

        if (!$freshOrder || !empty($freshOrder['rider_id']) || !in_array($freshOrder['order_status'], ['ready_for_pickup', 'assigning_rider'], true)
            || !$freshRider || $freshRider['availability_status'] !== 'available') {
            $pdo->rollBack();
            return null;
        }

        $pdo->prepare("UPDATE orders SET rider_id = ?, rider_accepted_at = NULL, order_status = 'delivery_partner_assigned', updated_at = NOW() WHERE id = ?")
            ->execute([$riderId, $order['id']]);
        $pdo->prepare("UPDATE riders SET availability_status = 'busy' WHERE id = ?")->execute([$riderId]);
        $pdo->commit();

        send_order_alert("Order #{$order['id']} rider assigned", ["Order #{$order['id']} was auto-assigned to rider #$riderId as soon as they became available."]);
        return $order['id'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return null;
    }
}

// Smart Staff Allocation: as soon as a new order's dark store is known,
// automatically hand it to whichever staff/admin member stationed at that
// store currently has the lightest packing queue, instead of leaving it
// in "New" for someone to manually pick from a dropdown. Mirrors
// allocate_nearest_available_rider() but for in-store picking/packing
// (distance doesn't matter here, only workload). "Busy" = how many orders
// they're already holding that haven't reached a terminal state yet.
function auto_assign_picker_for_order($pdo, $orderId, $darkStoreId) {
    $orderId = (int)$orderId;
    if ($orderId <= 0) return null;

    try {
        $candidates = [];
        if (!empty($darkStoreId)) {
            $st = $pdo->prepare("SELECT id, username FROM admins WHERE role IN ('admin','staff') AND dark_store_id = ?");
            $st->execute([(int)$darkStoreId]);
            $candidates = $st->fetchAll();
        }
        // No staff dedicated to this particular store (or the store itself
        // couldn't be resolved) — fall back to head-office staff who aren't
        // tied to any single store, rather than leaving the order unpacked.
        if (!$candidates) {
            $candidates = $pdo->query("SELECT id, username FROM admins WHERE role IN ('admin','staff') AND dark_store_id IS NULL")->fetchAll();
        }
        if (!$candidates) return null;

        $ids = array_map('intval', array_column($candidates, 'id'));
        $idPlaceholders = implode(',', array_fill(0, count($ids), '?'));
        $activeStatuses = ['pending', 'placed', 'processing', 'ready_for_pickup', 'assigning_rider', 'delivery_partner_assigned', 'out_for_delivery', 'arriving_soon'];
        $statusPlaceholders = implode(',', array_fill(0, count($activeStatuses), '?'));
        $countSt = $pdo->prepare("SELECT assigned_picker_id, COUNT(*) AS cnt FROM orders
            WHERE assigned_picker_id IN ($idPlaceholders) AND order_status IN ($statusPlaceholders) AND id != ?
            GROUP BY assigned_picker_id");
        $countSt->execute(array_merge($ids, $activeStatuses, [$orderId]));
        $loadMap = [];
        foreach ($countSt->fetchAll() as $row) {
            $loadMap[(int)$row['assigned_picker_id']] = (int)$row['cnt'];
        }

        $best = null;
        $bestLoad = null;
        foreach ($candidates as $c) {
            $load = $loadMap[(int)$c['id']] ?? 0;
            if ($best === null || $load < $bestLoad) {
                $best = $c;
                $bestLoad = $load;
            }
        }
        if (!$best) return null;

        $pdo->prepare("UPDATE orders SET assigned_picker_id = ? WHERE id = ?")->execute([(int)$best['id'], $orderId]);
        return $best;
    } catch (PDOException $e) {
        return null;
    }
}

// 10-Minute ETA Calculator: Store Packing time (fixed ~2-3 min band,
// defaults to the midpoint) + Transit time (store -> customer distance at
// an average urban speed of 25 km/h).
function estimate_delivery_eta($storeLat, $storeLng, $customerLat, $customerLng, $packingMinutes = null) {
    $packing = $packingMinutes !== null ? (float)$packingMinutes : 2.5;
    $distanceKm = haversine_km($storeLat, $storeLng, $customerLat, $customerLng);
    $transitMinutes = ($distanceKm / 25) * 60;
    $total = $packing + $transitMinutes;

    return [
        'distance_km'     => round($distanceKm, 3),
        'packing_minutes' => round($packing, 1),
        'transit_minutes' => round($transitMinutes, 1),
        'total_minutes'   => round($total, 1),
    ];
}

// Sends an OTP to an Indian mobile number via 2Factor.in. Returns the
// session_id needed to verify it later, or null on failure. 2Factor
// generates and tracks the actual OTP code themselves — we never see or
// store the code, only this session token.
function send_otp_sms($phone) {
    if (!function_exists('curl_init')) return null;
    if (!defined('TWOFACTOR_API_KEY') || TWOFACTOR_API_KEY === 'your_2factor_api_key_here') return null;

    $url = 'https://2factor.in/API/V1/' . TWOFACTOR_API_KEY . '/SMS/' . urlencode($phone) . '/AUTOGEN';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    if (!$response) return null;

    $data = json_decode($response, true);
    if (($data['Status'] ?? '') === 'Success') {
        return $data['Details']; // this is the session_id
    }
    return null;
}

// Verifies an OTP the customer typed in against the session_id 2Factor
// gave us when the SMS was sent. Returns true/false.
function verify_otp_sms($sessionId, $otp) {
    if (!function_exists('curl_init')) return false;
    if (!defined('TWOFACTOR_API_KEY') || TWOFACTOR_API_KEY === 'your_2factor_api_key_here') return false;

    $url = 'https://2factor.in/API/V1/' . TWOFACTOR_API_KEY . '/SMS/VERIFY/' . urlencode($sessionId) . '/' . urlencode($otp);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    if (!$response) return false;

    $data = json_decode($response, true);
    return ($data['Status'] ?? '') === 'Success';
}

// Sends a one-time login code to a customer's email — completely free,
// using the same built-in mail() the order-alert emails already use.
// No third-party SMS provider or account needed.
function send_email_otp($email, $otp) {
    $subject = 'Your ' . SITE_NAME . ' login code: ' . $otp;
    $body = "Your one-time login code is:\n\n    $otp\n\nThis code expires in 10 minutes. If you didn't request this, you can safely ignore this email.\n\n— " . SITE_NAME;
    $headers = 'From: ' . SITE_NAME . ' <no-reply@' . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'localhost') . ">\r\n" .
               "Content-Type: text/plain; charset=UTF-8\r\n";

    return @mail($email, $subject, $body, $headers);
}

function ensure_management_schema($pdo) {
    // The management pages are backward-compatible with older MyVegBasket databases.
    // We only add missing columns/tables; existing data is preserved.
    try {
        $db = DB_NAME;
        $hasColumn = function($table, $column) use ($pdo, $db) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $q->execute([$db, $table, $column]);
            return (int)$q->fetchColumn() > 0;
        };
        $hasTable = function($table) use ($pdo, $db) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?");
            $q->execute([$db, $table]);
            return (int)$q->fetchColumn() > 0;
        };

        if ($hasTable('admins') && !$hasColumn('admins', 'role')) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN role ENUM('admin','staff','delivery') NOT NULL DEFAULT 'admin'");
        }
        if ($hasTable('admins') && $hasColumn('admins', 'role')) {
            // Widen the enum to add the 'delivery' role for older installs
            // that only had admin/staff.
            $roleTypeQ = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'role'");
            $roleTypeQ->execute([$db]);
            $roleType = (string)$roleTypeQ->fetchColumn();
            if (strpos($roleType, "'delivery'") === false) {
                $pdo->exec("ALTER TABLE admins MODIFY COLUMN role ENUM('admin','staff','delivery') NOT NULL DEFAULT 'admin'");
            }
        }
        if ($hasTable('admins') && !$hasColumn('admins', 'dark_store_id')) {
            // Multi-store staff restriction: a staff/delivery login tied to
            // one specific store only sees that store's orders/billing/
            // inventory. NULL means "all stores" — always true for role
            // admin, and also the default for staff/delivery on older
            // single-store installs so nothing breaks on upgrade.
            $pdo->exec("ALTER TABLE admins ADD COLUMN dark_store_id INT DEFAULT NULL");
        }
        if ($hasTable('admins') && !$hasColumn('admins', 'can_procure')) {
            // Independent-store franchise right: admin grants this to ONE
            // specific staff login (the store's owner/manager) so only they
            // — not every staff member assigned to that store — can open
            // store_procurement.php and buy stock for it. Meaningless unless
            // their dark_store_id also points at a procurement_mode =
            // 'independent' store (checked in can_access_store_procurement()).
            $pdo->exec("ALTER TABLE admins ADD COLUMN can_procure TINYINT(1) NOT NULL DEFAULT 0");
        }

        // ---- Role-Based Access Control: which admin/*.php pages each
        // non-admin role is allowed to open. Admin always has full access
        // and is never checked against this table.
        $pdo->exec("CREATE TABLE IF NOT EXISTS role_page_permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role ENUM('staff','delivery') NOT NULL,
            page VARCHAR(100) NOT NULL,
            UNIQUE KEY uniq_role_page (role, page)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $permCount = (int)$pdo->query("SELECT COUNT(*) FROM role_page_permissions")->fetchColumn();
        if ($permCount === 0) {
            // Sensible first-run defaults: Staff get day-to-day operational
            // pages; Delivery gets strictly delivery tracking/management
            // pages. The admin can adjust these anytime from Role Permissions.
            // Buying (procurement) is a central/admin-only job — stores only
            // receive stock via a Stock Transfer from the admin, then sell/
            // waste it — so those two pages are intentionally left out here.
            $defaultPerms = [
                'staff' => [
                    'dashboard.php', 'billing.php', 'vegetables.php', 'categories.php', 'inventory.php',
                    'orders.php', 'wastage.php', 'offers.php', 'subscriptions.php',
                    'catalog_pricing.php', 'b2b_billing.php', 'attendance.php',
                ],
                'delivery' => [
                    'dashboard.php', 'orders.php', 'deliveries.php', 'riders.php',
                    'dark_stores.php', 'scan_delivery.php', 'manifest.php',
                    'picking_sheet.php', 'route_sheet.php', 'attendance.php',
                ],
            ];
            $insPerm = $pdo->prepare("INSERT IGNORE INTO role_page_permissions (role, page) VALUES (?, ?)");
            foreach ($defaultPerms as $role => $pages) {
                foreach ($pages as $page) {
                    $insPerm->execute([$role, $page]);
                }
            }
        }

        // ---- One-time migrations table: for schema/config changes that
        // must run exactly once, even on installs that already seeded data
        // above (so changing the defaults doesn't retroactively apply). ----
        $pdo->exec("CREATE TABLE IF NOT EXISTS app_migrations (
            name VARCHAR(100) PRIMARY KEY,
            applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");
        $migrationApplied = function ($name) use ($pdo) {
            $s = $pdo->prepare("SELECT 1 FROM app_migrations WHERE name = ?");
            $s->execute([$name]);
            return (bool)$s->fetchColumn();
        };
        $markMigrationApplied = function ($name) use ($pdo) {
            $pdo->prepare("INSERT IGNORE INTO app_migrations (name) VALUES (?)")->execute([$name]);
        };

        // Centralized procurement model: buying stock is now an admin-only
        // job (admin buys into a central pool, then explicitly transfers
        // quantities out to each store via Stock Transfer). Revoke any
        // already-seeded staff access to the two procurement pages so this
        // takes effect immediately on upgrade, not just for fresh installs.
        if (!$migrationApplied('centralize_procurement_2026_10')) {
            $pdo->exec("DELETE FROM role_page_permissions WHERE role = 'staff' AND page IN ('procurement.php', 'daily_procurement_dashboard.php')");
            $markMigrationApplied('centralize_procurement_2026_10');
        }

        // Grant staff access to the new B2B Billing page on installs that
        // already seeded role_page_permissions before it existed (fresh
        // installs get it from $defaultPerms above already).
        if (!$migrationApplied('grant_staff_b2b_billing_2026_10')) {
            $pdo->prepare("INSERT IGNORE INTO role_page_permissions (role, page) VALUES ('staff', 'b2b_billing.php')")->execute();
            $markMigrationApplied('grant_staff_b2b_billing_2026_10');
        }
        if (!$migrationApplied('grant_worker_attendance_2026_10')) {
            $insAttendancePermission = $pdo->prepare("INSERT IGNORE INTO role_page_permissions (role, page) VALUES (?, 'attendance.php')");
            $insAttendancePermission->execute(['staff']);
            $insAttendancePermission->execute(['delivery']);
            $markMigrationApplied('grant_worker_attendance_2026_10');
        }
        if (!$migrationApplied('grant_staff_order_operations_2026_10')) {
            $insOrderPermission = $pdo->prepare("INSERT IGNORE INTO role_page_permissions (role, page) VALUES ('staff', ?)");
            $insOrderPermission->execute(['orders.php']);
            $insOrderPermission->execute(['picking_sheet.php']);
            $markMigrationApplied('grant_staff_order_operations_2026_10');
        }
        if (!$migrationApplied('limit_staff_permissions_2026_10')) {
            $pdo->exec("DELETE FROM role_page_permissions
                WHERE role = 'staff'
                  AND page NOT IN ('orders.php', 'picking_sheet.php', 'attendance.php')");
            $markMigrationApplied('limit_staff_permissions_2026_10');
        }

        // ---- Product categories: a proper managed list instead of free-
        // text typing on the Add/Edit Vegetable form (which caused near-
        // duplicate categories like "Vegetable" vs "Vegetables" that each
        // got their own storefront filter chip). ----
        $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            image_path VARCHAR(255) DEFAULT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_category_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!$hasColumn('categories', 'image_path')) {
            $pdo->exec("ALTER TABLE categories ADD COLUMN image_path VARCHAR(255) DEFAULT NULL AFTER name");
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS back_in_stock_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vegetable_id INT NOT NULL,
            email VARCHAR(254) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            notified_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uniq_back_in_stock_email (vegetable_id, email),
            KEY idx_back_in_stock_pending (notified_at, vegetable_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if ($hasTable('vegetables')) {
            $catCount = (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
            $existingCats = $pdo->query("SELECT DISTINCT TRIM(category) FROM vegetables WHERE category IS NOT NULL AND TRIM(category) <> '' ORDER BY TRIM(category)")->fetchAll(PDO::FETCH_COLUMN);
            $insCat = $pdo->prepare("INSERT IGNORE INTO categories (name, sort_order) VALUES (?, ?)");
            $order = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM categories")->fetchColumn();
            foreach ($existingCats as $catName) {
                $insCat->execute([$catName, $order++]);
            }
            if ($catCount === 0 && empty($existingCats)) {
                // Brand-new install with no products yet — give it a
                // sensible starting point instead of an empty dropdown.
                foreach (['Vegetable', 'Fruit', 'Leafy Greens', 'Flower'] as $i => $catName) {
                    $insCat->execute([$catName, $i]);
                }
            }
        }

        if ($hasTable('vegetables')) {
            if (!$hasColumn('vegetables', 'supplier_name')) $pdo->exec("ALTER TABLE vegetables ADD COLUMN supplier_name VARCHAR(120) DEFAULT NULL");
            if (!$hasColumn('vegetables', 'cost_price')) $pdo->exec("ALTER TABLE vegetables ADD COLUMN cost_price DECIMAL(10,2) NOT NULL DEFAULT 0");
            // Lets admins upload a real product photo from the Add/Edit
            // Vegetable page instead of having to edit veg_thumb_html()'s
            // hardcoded filename map every time a new product is added.
            if (!$hasColumn('vegetables', 'image_path')) $pdo->exec("ALTER TABLE vegetables ADD COLUMN image_path VARCHAR(255) DEFAULT NULL");

            // Multi-store stock mode: 'shared' (default) keeps every existing
            // product working exactly as before — one stock number used by
            // every store/POS terminal. 'per_store' opts a product into
            // independent stock per store (tracked in store_inventory below),
            // for products an owner wants managed separately at each location.
            if (!$hasColumn('vegetables', 'stock_mode')) $pdo->exec("ALTER TABLE vegetables ADD COLUMN stock_mode ENUM('shared','per_store') NOT NULL DEFAULT 'shared'");

            // Critical fix: older installs created `stock` as INT, which
            // silently rounds fractional weight-based deductions (e.g. 0.25 kg
            // for a 250 g sale) to the nearest whole number. That mismatch
            // between the intended and stored value is exactly what caused
            // "Stock changed during checkout" to fire on every weighed sale.
            // Widen it to DECIMAL so fractional kg/litre amounts persist exactly.
            $stockTypeQ = $pdo->prepare("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'vegetables' AND COLUMN_NAME = 'stock'");
            $stockTypeQ->execute([$db]);
            $stockType = strtolower((string)$stockTypeQ->fetchColumn());
            if (in_array($stockType, ['int', 'tinyint', 'smallint', 'mediumint', 'bigint'], true)) {
                $pdo->exec("ALTER TABLE vegetables MODIFY COLUMN stock DECIMAL(10,3) NOT NULL DEFAULT 0");
            }
        }
        if ($hasTable('inventory_movements')) {
            // Same rounding problem as vegetables.stock above: older installs
            // created this as INT, which truncates fractional kg movements.
            $movTypeQ = $pdo->prepare("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'inventory_movements' AND COLUMN_NAME = 'quantity'");
            $movTypeQ->execute([$db]);
            $movType = strtolower((string)$movTypeQ->fetchColumn());
            if (in_array($movType, ['int', 'tinyint', 'smallint', 'mediumint', 'bigint'], true)) {
                $pdo->exec("ALTER TABLE inventory_movements MODIFY COLUMN quantity DECIMAL(10,3) NOT NULL DEFAULT 0");
            }
        }
        if ($hasTable('order_items')) {
            if (!$hasColumn('order_items', 'cost_price')) $pdo->exec("ALTER TABLE order_items ADD COLUMN cost_price DECIMAL(10,2) NOT NULL DEFAULT 0");
            if (!$hasColumn('order_items', 'updated_at')) $pdo->exec("ALTER TABLE order_items ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL");
            if (!$hasColumn('order_items', 'measured_quantity')) $pdo->exec("ALTER TABLE order_items ADD COLUMN measured_quantity DECIMAL(10,3) DEFAULT NULL");
        }
        if ($hasTable('orders')) {
            if (!$hasColumn('orders', 'discount_amount')) $pdo->exec("ALTER TABLE orders ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0");
            if (!$hasColumn('orders', 'customer_note')) $pdo->exec("ALTER TABLE orders ADD COLUMN customer_note VARCHAR(500) DEFAULT NULL");
            if (!$hasColumn('orders', 'updated_at')) $pdo->exec("ALTER TABLE orders ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
            if (!$hasColumn('orders', 'assigned_picker_id')) $pdo->exec("ALTER TABLE orders ADD COLUMN assigned_picker_id INT DEFAULT NULL");
            if (!$hasColumn('orders', 'rider_id')) $pdo->exec("ALTER TABLE orders ADD COLUMN rider_id INT DEFAULT NULL");
            if (!$hasColumn('orders', 'rider_accepted_at')) $pdo->exec("ALTER TABLE orders ADD COLUMN rider_accepted_at TIMESTAMP NULL DEFAULT NULL");
            if (!$hasColumn('orders', 'packing_completed_at')) $pdo->exec("ALTER TABLE orders ADD COLUMN packing_completed_at DATETIME DEFAULT NULL");
            if (!$hasColumn('orders', 'manifest_id')) $pdo->exec("ALTER TABLE orders ADD COLUMN manifest_id INT DEFAULT NULL");
            if (!$hasColumn('orders', 'delivery_lat')) $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_lat DECIMAL(10,7) DEFAULT NULL");
            if (!$hasColumn('orders', 'delivery_lng')) $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_lng DECIMAL(10,7) DEFAULT NULL");
            if (!$hasColumn('orders', 'location_updated_at')) $pdo->exec("ALTER TABLE orders ADD COLUMN location_updated_at TIMESTAMP NULL DEFAULT NULL");
            if (!$hasColumn('orders', 'delivered_at')) $pdo->exec("ALTER TABLE orders ADD COLUMN delivered_at TIMESTAMP NULL DEFAULT NULL");
            // Quick-commerce dispatch: which dark store hub is fulfilling this
            // order, and the 10-minute-style ETA estimate shown to the customer.
            if (!$hasColumn('orders', 'dark_store_id')) $pdo->exec("ALTER TABLE orders ADD COLUMN dark_store_id INT DEFAULT NULL");
            if (!$hasColumn('orders', 'eta_minutes')) $pdo->exec("ALTER TABLE orders ADD COLUMN eta_minutes DECIMAL(5,1) DEFAULT NULL");
            if (!$hasColumn('orders', 'packing_started_at')) $pdo->exec("ALTER TABLE orders ADD COLUMN packing_started_at TIMESTAMP NULL DEFAULT NULL");
            // Customer-chosen delivery date/time-slot picker at checkout.
            // Previously only added via migration_delivery_schedule.sql, which
            // requires a manual run — if that was never run, every checkout
            // failed with "Unknown column 'delivery_date'". Self-heal it here
            // too so it can never silently regress again.
            if (!$hasColumn('orders', 'delivery_date')) $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_date DATE DEFAULT NULL AFTER address");
            if (!$hasColumn('orders', 'delivery_pincode')) $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_pincode VARCHAR(6) DEFAULT NULL AFTER delivery_date");
            if (!$hasColumn('orders', 'delivery_area')) $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_area VARCHAR(100) DEFAULT NULL AFTER delivery_pincode");
            if (!$hasColumn('orders', 'delivery_slot')) $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_slot VARCHAR(50) DEFAULT NULL AFTER delivery_date");

            // Exceptions tab (cancellations/returns/refunds) on the admin
            // Orders dashboard needs somewhere to record why an order was
            // cancelled and whether a refund has been issued.
            if (!$hasColumn('orders', 'exception_reason')) $pdo->exec("ALTER TABLE orders ADD COLUMN exception_reason VARCHAR(255) DEFAULT NULL");
            if (!$hasColumn('orders', 'refund_status')) $pdo->exec("ALTER TABLE orders ADD COLUMN refund_status ENUM('none','requested','processed') NOT NULL DEFAULT 'none'");
            if (!$hasColumn('orders', 'refund_amount')) $pdo->exec("ALTER TABLE orders ADD COLUMN refund_amount DECIMAL(10,2) DEFAULT NULL");

            // Billing/POS counter sales and the online delivery storefront
            // both write to this same table, but they need completely
            // different handling — a POS sale is a walk-in customer who
            // already paid and walked out with their bag, so it has no
            // rider/delivery workflow at all. Without a way to tell them
            // apart, POS bills were cluttering the same 6-stage delivery
            // pipeline as real online orders and confusing rider assignment.
            if (!$hasColumn('orders', 'source')) $pdo->exec("ALTER TABLE orders ADD COLUMN source ENUM('online','pos') NOT NULL DEFAULT 'online'");

            // Critical fix: older installs created order_status as an ENUM
            // limited to ('pending','placed','processing','out_for_delivery',
            // 'delivered','cancelled'). The rider workflow needs additional
            // values (ready_for_pickup, assigning_rider,
            // delivery_partner_assigned, arriving_soon) that aren't in that
            // ENUM — writing them fails outright in strict SQL mode (common
            // on shared hosts) which is exactly what breaks rider
            // login/pickup/deliver actions. Widen it to a plain VARCHAR so
            // any status key from get_order_status_options() can be stored;
            // existing values are preserved as-is during the type change.
            $statusTypeQ = $pdo->prepare("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'order_status'");
            $statusTypeQ->execute([$db]);
            $statusType = strtolower((string)$statusTypeQ->fetchColumn());
            if ($statusType === 'enum') {
                $pdo->exec("ALTER TABLE orders MODIFY COLUMN order_status VARCHAR(40) NOT NULL DEFAULT 'placed'");
            }
        }

        // ---- Quick-commerce dispatch: Dark Stores ----
        // Multiple fulfillment hubs, each with its own lat/lng and service
        // radius. Orders are auto-routed to whichever hub is nearest.
        $pdo->exec("CREATE TABLE IF NOT EXISTS dark_stores (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            lat DECIMAL(10,7) NOT NULL,
            lng DECIMAL(10,7) NOT NULL,
            service_radius_km DECIMAL(6,2) NOT NULL DEFAULT 5,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $darkStoreCount = (int)$pdo->query("SELECT COUNT(*) FROM dark_stores")->fetchColumn();
        if ($darkStoreCount === 0) {
            // Seed one dark store from the site's existing single-store
            // config so behaviour is unchanged on first run after upgrade.
            $seedStore = $pdo->prepare("INSERT INTO dark_stores (name, lat, lng, service_radius_km, is_active) VALUES (?, ?, ?, 5, 1)");
            $seedStore->execute([STORE_NAME, STORE_LAT, STORE_LNG]);
        }
        if ($hasTable('dark_stores') && !$hasColumn('dark_stores', 'procurement_mode')) {
            // 'centralized' (default): this store only ever receives stock
            // via admin's Stock Transfer — matches every existing store's
            // current behaviour exactly, nothing changes for them.
            // 'independent': this store runs its own franchise-style
            // procurement instead — its designated owner (admins.can_procure
            // = 1) buys stock directly into this store via
            // store_procurement.php, completely bypassing the central pool.
            $pdo->exec("ALTER TABLE dark_stores ADD COLUMN procurement_mode ENUM('centralized','independent') NOT NULL DEFAULT 'centralized'");
        }

        // Per-store stock for products set to stock_mode='per_store' above.
        // Products left on 'shared' never touch this table — they keep using
        // the single vegetables.stock column exactly as every existing
        // install already does, so nothing breaks on upgrade.
        $pdo->exec("CREATE TABLE IF NOT EXISTS store_inventory (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dark_store_id INT NOT NULL,
            vegetable_id INT NOT NULL,
            stock DECIMAL(10,3) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_store_veg (dark_store_id, vegetable_id),
            FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS wastage (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vegetable_id INT NOT NULL,
            quantity INT NOT NULL,
            reason ENUM('Expired','Damaged','Spoiled','Other') NOT NULL,
            notes VARCHAR(255) DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE RESTRICT,
            FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB");
        // Which store this spoilage/damage happened at, so per-store stock
        // gets reduced from the right pool and Reports can break wastage
        // loss down by store. NULL on old rows = recorded before multi-store
        // existed (treated as "unknown store" everywhere it's shown).
        if (!$hasColumn('wastage', 'dark_store_id')) $pdo->exec("ALTER TABLE wastage ADD COLUMN dark_store_id INT DEFAULT NULL");
        $pdo->exec("CREATE TABLE IF NOT EXISTS inventory_movements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vegetable_id INT NOT NULL,
            movement_type ENUM('purchase','adjustment','sale','wastage') NOT NULL,
            quantity DECIMAL(10,3) NOT NULL,
            reference_id INT DEFAULT NULL,
            notes VARCHAR(255) DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS vendors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            type ENUM('farmer','vendor','aggregator') NOT NULL DEFAULT 'vendor',
            phone VARCHAR(20) DEFAULT NULL,
            address VARCHAR(255) DEFAULT NULL,
            gst_no VARCHAR(50) DEFAULT NULL,
            payment_terms VARCHAR(50) DEFAULT NULL,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS farmers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            phone VARCHAR(20) DEFAULT NULL,
            village VARCHAR(150) DEFAULT NULL,
            address VARCHAR(255) DEFAULT NULL,
            payment_terms VARCHAR(50) DEFAULT NULL,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vendor_id INT DEFAULT NULL,
            farmer_id INT DEFAULT NULL,
            source_type ENUM('mandi','farm','direct') NOT NULL DEFAULT 'mandi',
            market_name VARCHAR(120) DEFAULT NULL,
            purchase_date DATE NOT NULL,
            item_name VARCHAR(150) NOT NULL,
            quantity_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            rate_per_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            agent_commission DECIMAL(10,2) NOT NULL DEFAULT 0,
            market_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
            transport_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
            payment_terms VARCHAR(50) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE SET NULL,
            FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE SET NULL
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS inward_goods (
            id INT AUTO_INCREMENT PRIMARY KEY,
            purchase_id INT NOT NULL,
            received_date DATE NOT NULL,
            gross_weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            tare_weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            net_weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            quality_grade ENUM('A','B','C') NOT NULL DEFAULT 'A',
            wastage_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            status ENUM('received','qc_pending','rejected') NOT NULL DEFAULT 'received',
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (purchase_id) REFERENCES purchase_entries(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS vehicles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vehicle_no VARCHAR(50) NOT NULL,
            type VARCHAR(50) NOT NULL,
            max_capacity_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            driver_name VARCHAR(100) DEFAULT NULL,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS dispatch_trips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vehicle_id INT NOT NULL,
            route_name VARCHAR(150) DEFAULT NULL,
            dispatch_date DATE NOT NULL,
            order_weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            usable_weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            capacity_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            fuel_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
            toll_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
            driver_name VARCHAR(100) DEFAULT NULL,
            status ENUM('planned','dispatched','completed','blocked') NOT NULL DEFAULT 'planned',
            trip_cost_per_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB");

        if (!$hasTable('riders')) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS riders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(200) NOT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                vehicle VARCHAR(120) DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                password_hash VARCHAR(255) DEFAULT NULL,
                pin_code VARCHAR(20) DEFAULT NULL,
                last_login_at TIMESTAMP NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS worker_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            worker_type ENUM('staff','rider') NOT NULL,
            worker_id INT NOT NULL,
            clock_in_at DATETIME NOT NULL,
            clock_out_at DATETIME DEFAULT NULL,
            shift_summary TEXT DEFAULT NULL,
            correction_reason VARCHAR(500) DEFAULT NULL,
            corrected_by INT DEFAULT NULL,
            corrected_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_attendance_worker_time (worker_type, worker_id, clock_in_at),
            KEY idx_attendance_open_shift (worker_type, worker_id, clock_out_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!$hasColumn('worker_attendance', 'shift_summary')) {
            $pdo->exec("ALTER TABLE worker_attendance ADD COLUMN shift_summary TEXT DEFAULT NULL");
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS worker_attendance_adjustments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            attendance_id INT NOT NULL,
            adjusted_by INT NOT NULL,
            old_clock_out_at DATETIME DEFAULT NULL,
            new_clock_out_at DATETIME NOT NULL,
            reason VARCHAR(500) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_attendance_adjustment_record (attendance_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS worker_overtime_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            attendance_id INT NOT NULL,
            requested_minutes SMALLINT UNSIGNED NOT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            decided_by INT DEFAULT NULL,
            decided_at DATETIME DEFAULT NULL,
            UNIQUE KEY uniq_overtime_request_attendance (attendance_id),
            KEY idx_overtime_request_status (status, requested_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS worker_compensation (
            worker_type ENUM('staff','rider') NOT NULL,
            worker_id INT NOT NULL,
            employment_type ENUM('full_time','part_time','gig') NOT NULL DEFAULT 'full_time',
            pay_mode ENUM('attendance_only','hourly','monthly','per_km') NOT NULL DEFAULT 'attendance_only',
            shift_work_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 480,
            break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
            hourly_rate DECIMAL(10,2) DEFAULT NULL,
            monthly_salary DECIMAL(10,2) DEFAULT NULL,
            per_km_rate DECIMAL(10,2) DEFAULT NULL,
            updated_by INT DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (worker_type, worker_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS gig_order_payouts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            rider_id INT NOT NULL,
            billable_km DECIMAL(8,2) NOT NULL,
            rate_per_km DECIMAL(10,2) NOT NULL,
            payout_amount DECIMAL(10,2) NOT NULL,
            confirmed_by INT NOT NULL,
            confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_gig_order_payout (order_id),
            KEY idx_gig_payout_rider_time (rider_id, confirmed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS gig_payout_settings (
            setting_id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            common_billable_km DECIMAL(8,2) NOT NULL,
            updated_by INT DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        if (!$hasTable('delivery_manifests')) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS delivery_manifests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                rider_id INT DEFAULT NULL,
                created_by INT DEFAULT NULL,
                total_orders INT NOT NULL DEFAULT 0,
                total_km DECIMAL(8,2) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }

        if (!$hasTable('delivery_confirmations')) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS delivery_confirmations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                manifest_id INT DEFAULT NULL,
                rider_id INT DEFAULT NULL,
                confirmed_by VARCHAR(120) DEFAULT NULL,
                method VARCHAR(40) DEFAULT 'manual',
                note TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }

        if ($hasTable('riders')) {
            if (!$hasColumn('riders', 'password_hash')) $pdo->exec("ALTER TABLE riders ADD COLUMN password_hash VARCHAR(255) DEFAULT NULL");
            if (!$hasColumn('riders', 'pin_code')) $pdo->exec("ALTER TABLE riders ADD COLUMN pin_code VARCHAR(20) DEFAULT NULL");
            if (!$hasColumn('riders', 'last_login_at')) $pdo->exec("ALTER TABLE riders ADD COLUMN last_login_at TIMESTAMP NULL DEFAULT NULL");
            $riderCount = (int)$pdo->query("SELECT COUNT(*) FROM riders")->fetchColumn();
            if ($riderCount === 0) {
                $pdo->exec("INSERT INTO riders (name, phone, vehicle, is_active, password_hash, pin_code) VALUES ('Default Rider', '0000000000', 'Bike', 1, NULL, '1234')");
            }

            // Which dark store hub a rider is stationed at, their live
            // availability for auto-allocation, and an optional manually-set
            // base location (falls back to their hub's location otherwise).
            if (!$hasColumn('riders', 'dark_store_id')) $pdo->exec("ALTER TABLE riders ADD COLUMN dark_store_id INT DEFAULT NULL");
            if (!$hasColumn('riders', 'availability_status')) $pdo->exec("ALTER TABLE riders ADD COLUMN availability_status ENUM('available','busy','offline') NOT NULL DEFAULT 'available'");
            if (!$hasColumn('riders', 'base_lat')) $pdo->exec("ALTER TABLE riders ADD COLUMN base_lat DECIMAL(10,7) DEFAULT NULL");
            if (!$hasColumn('riders', 'base_lng')) $pdo->exec("ALTER TABLE riders ADD COLUMN base_lng DECIMAL(10,7) DEFAULT NULL");

            // Attach any riders with no hub yet to the first dark store, so
            // auto-allocation has candidates to work with immediately.
            if ($hasTable('dark_stores')) {
                $defaultStoreId = (int)$pdo->query("SELECT id FROM dark_stores ORDER BY id ASC LIMIT 1")->fetchColumn();
                if ($defaultStoreId > 0) {
                    $pdo->exec("UPDATE riders SET dark_store_id = $defaultStoreId WHERE dark_store_id IS NULL");
                }
            }
        }

        if ($hasTable('vegetables')) {
            if (!$hasColumn('vegetables', 'min_buffer_stock')) $pdo->exec("ALTER TABLE vegetables ADD COLUMN min_buffer_stock DECIMAL(10,2) NOT NULL DEFAULT 0");
            if (!$hasColumn('vegetables', 'sale_price')) $pdo->exec("ALTER TABLE vegetables ADD COLUMN sale_price DECIMAL(10,2) DEFAULT NULL");
            $pdo->exec("UPDATE vegetables SET cost_price = ROUND(price / 1.45, 2) WHERE cost_price = 0 AND price > 0");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS procurement_inward (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vegetable_id INT NOT NULL,
            source_type ENUM('mandi','farmer','direct') NOT NULL DEFAULT 'mandi',
            source_name VARCHAR(150) DEFAULT NULL,
            purchase_date DATE NOT NULL,
            raw_weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            usable_weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            wastage_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            mandi_rate_per_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            total_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_procurement_inward_date (purchase_date),
            KEY idx_procurement_inward_veg (vegetable_id),
            CONSTRAINT fk_procurement_inward_veg FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        // Kept for backward compatibility with older per-store inward
        // entries. Under the centralized-procurement model all new buying
        // always targets the central pool (NULL) — stock only reaches a
        // specific store via a logged Stock Transfer (see stock_transfers).
        if (!$hasColumn('procurement_inward', 'dark_store_id')) $pdo->exec("ALTER TABLE procurement_inward ADD COLUMN dark_store_id INT DEFAULT NULL");

        // ---- Stock Transfers: admin moves purchased stock out of the
        // central pool into a specific store's own pool (store_inventory),
        // for per_store products only. This is the ONLY way a store's stock
        // increases under the centralized-buying model — stores themselves
        // only sell (billing) and record wastage from what they were sent.
        $pdo->exec("CREATE TABLE IF NOT EXISTS stock_transfers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vegetable_id INT NOT NULL,
            dark_store_id INT NOT NULL,
            quantity DECIMAL(10,3) NOT NULL,
            notes VARCHAR(255) DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_stock_transfers_veg (vegetable_id),
            KEY idx_stock_transfers_store (dark_store_id),
            KEY idx_stock_transfers_created (created_at),
            CONSTRAINT fk_stock_transfers_veg FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE CASCADE,
            CONSTRAINT fk_stock_transfers_store FOREIGN KEY (dark_store_id) REFERENCES dark_stores(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $transferDateIndex = $pdo->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stock_transfers' AND INDEX_NAME = 'idx_stock_transfers_created'");
        $transferDateIndex->execute([$db]);
        if (!(int)$transferDateIndex->fetchColumn()) {
            $pdo->exec("ALTER TABLE stock_transfers ADD INDEX idx_stock_transfers_created (created_at)");
        }
        $transferQuantityScale = $pdo->prepare("SELECT NUMERIC_SCALE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'quantity'");
        $transferQuantityScale->execute([$db]);
        $transferScale = $transferQuantityScale->fetchColumn();
        if ($transferScale !== false && (int)$transferScale < 3) {
            $pdo->exec("ALTER TABLE stock_transfers MODIFY COLUMN quantity DECIMAL(10,3) NOT NULL");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS dynamic_prices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vegetable_id INT NOT NULL,
            selling_price DECIMAL(10,2) NOT NULL,
            effective_date DATE NOT NULL,
            is_current TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_dynamic_prices_veg_current (vegetable_id, is_current),
            CONSTRAINT fk_dynamic_prices_veg FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");

        // ---- Account security: optional email for admin/staff (needed for
        // self-service "Forgot password"), a forced-password-change flag
        // (set whenever an admin force-resets someone's password, or a user
        // completes a reset-link flow with a brand-new password), and
        // failed-login lockout counters. State lives directly on the
        // admins/customers row, matching how e.g. riders.availability_status
        // already lives directly on that table rather than in a side log.
        if ($hasTable('admins')) {
            if (!$hasColumn('admins', 'email')) $pdo->exec("ALTER TABLE admins ADD COLUMN email VARCHAR(150) DEFAULT NULL");
            if (!$hasColumn('admins', 'must_change_password')) $pdo->exec("ALTER TABLE admins ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
            if (!$hasColumn('admins', 'failed_login_count')) $pdo->exec("ALTER TABLE admins ADD COLUMN failed_login_count INT NOT NULL DEFAULT 0");
            if (!$hasColumn('admins', 'locked_until')) $pdo->exec("ALTER TABLE admins ADD COLUMN locked_until DATETIME DEFAULT NULL");
        }
        if ($hasTable('customers')) {
            if (!$hasColumn('customers', 'must_change_password')) $pdo->exec("ALTER TABLE customers ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
            if (!$hasColumn('customers', 'failed_login_count')) $pdo->exec("ALTER TABLE customers ADD COLUMN failed_login_count INT NOT NULL DEFAULT 0");
            if (!$hasColumn('customers', 'locked_until')) $pdo->exec("ALTER TABLE customers ADD COLUMN locked_until DATETIME DEFAULT NULL");
        }
        // Shared table for both customer and admin/staff "Forgot password"
        // reset links. Only a SHA-256 hash of the token is ever stored —
        // never the raw token — so a leaked database still can't be used
        // to reset anyone's password.
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_type ENUM('admin','customer') NOT NULL,
            user_id INT NOT NULL,
            token_hash VARCHAR(255) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_password_resets_lookup (user_type, user_id),
            KEY idx_password_resets_token (token_hash)
        ) ENGINE=InnoDB");

        // ---- B2B supply (Hotel & Shop customers): wholesale accounts that
        // order in bulk, either self-service (logged into the storefront) or
        // via admin/staff manual order entry, often on credit (pay later).
        // Reuses the existing `customers` table (adds a type + business/
        // credit fields) rather than a separate table, so a hotel/shop
        // account is still just a normal login — only customer_type governs
        // wholesale pricing + credit eligibility.
        if ($hasTable('customers')) {
            if (!$hasColumn('customers', 'customer_type')) $pdo->exec("ALTER TABLE customers ADD COLUMN customer_type ENUM('retail','hotel','shop') NOT NULL DEFAULT 'retail'");
            if (!$hasColumn('customers', 'business_name')) $pdo->exec("ALTER TABLE customers ADD COLUMN business_name VARCHAR(150) DEFAULT NULL");
            if (!$hasColumn('customers', 'gst_number')) $pdo->exec("ALTER TABLE customers ADD COLUMN gst_number VARCHAR(20) DEFAULT NULL");
            // credit_limit = 0 means "no credit allowed, cash/UPI only" —
            // the safe default for every existing retail customer on
            // upgrade. An admin must explicitly grant a credit_limit > 0
            // per hotel/shop account for "Bill Me Later" to be offered.
            if (!$hasColumn('customers', 'credit_limit')) $pdo->exec("ALTER TABLE customers ADD COLUMN credit_limit DECIMAL(10,2) NOT NULL DEFAULT 0");
            if (!$hasColumn('customers', 'payment_terms_days')) $pdo->exec("ALTER TABLE customers ADD COLUMN payment_terms_days INT NOT NULL DEFAULT 0");
        }

        // One shared wholesale price list used for every hotel/shop account
        // (simpler than per-customer negotiated rates) — a product with no
        // row here just falls back to its normal retail/effective price.
        $pdo->exec("CREATE TABLE IF NOT EXISTS wholesale_prices (
            vegetable_id INT PRIMARY KEY,
            wholesale_price DECIMAL(10,2) NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_wholesale_prices_veg FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");

        // Running credit ledger per B2B customer: every order placed "on
        // credit" is a positive (amount owed) entry, every payment received
        // is a negative entry. Outstanding balance = SUM(amount). Kept as a
        // simple append-only log (never edited/deleted) so the statement is
        // always auditable.
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_ledger (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            order_id INT DEFAULT NULL,
            entry_type ENUM('order','payment','adjustment') NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            notes VARCHAR(255) DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_customer_ledger_customer (customer_id),
            CONSTRAINT fk_customer_ledger_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");

        // Snapshot of which price list (retail vs wholesale) an order used,
        // for reporting — orders.customer_id can change type later, so this
        // keeps historical reports accurate even if a customer's type changes.
        if ($hasTable('orders') && !$hasColumn('orders', 'customer_type')) {
            $pdo->exec("ALTER TABLE orders ADD COLUMN customer_type ENUM('retail','hotel','shop') NOT NULL DEFAULT 'retail'");
        }

        // Widen orders.source to accept 'b2b' (manual Hotel & Shop billing
        // entries from admin/b2b_billing.php) alongside the existing
        // 'online'/'pos' values — same ENUM-widen-is-safe approach used for
        // order_status above, strict SQL mode would otherwise reject the
        // new value outright.
        if ($hasTable('orders') && $hasColumn('orders', 'source')) {
            $sourceTypeQ = $pdo->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'source'");
            $sourceTypeQ->execute([$db]);
            $sourceType = (string)$sourceTypeQ->fetchColumn();
            if ($sourceType !== '' && stripos($sourceType, "'b2b'") === false) {
                $pdo->exec("ALTER TABLE orders MODIFY COLUMN source ENUM('online','pos','b2b') NOT NULL DEFAULT 'online'");
            }
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function is_admin_logged_in() {
    return !empty($_SESSION['admin_id']) && !empty($_SESSION['admin_role']);
}

// ---- Firebase Phone Auth: server-side ID token verification ----
// Firebase doesn't publish an official PHP Admin SDK, so we verify the ID
// token ourselves: it's a standard JWT signed by Google, checkable against
// Google's published public keys. This avoids needing Composer or any
// extra library on your host.

function base64url_decode_firebase($data) {
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
}

// Google's public keys rotate periodically; cache them for an hour so we
// aren't fetching this on every single login attempt.
function get_firebase_public_certs() {
    $cacheFile = sys_get_temp_dir() . '/vegbasket_firebase_certs.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 3600)) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if ($cached) return $cached;
    }
    if (!function_exists('curl_init')) return null;

    $ch = curl_init('https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $resp = curl_exec($ch);
    curl_close($ch);
    if (!$resp) return null;

    $certs = json_decode($resp, true);
    if ($certs) @file_put_contents($cacheFile, $resp);
    return $certs;
}

// Verifies a Firebase ID token's signature and standard claims. Returns
// the decoded payload (containing phone_number, sub/uid, etc.) on success,
// or null if the token is invalid, expired, or from a different project.
function verify_firebase_id_token($idToken) {
    if (!defined('FIREBASE_PROJECT_ID') || FIREBASE_PROJECT_ID === 'your-project-id') return null;

    $parts = explode('.', $idToken);
    if (count($parts) !== 3) return null;
    [$headerB64, $payloadB64, $sigB64] = $parts;

    $header  = json_decode(base64url_decode_firebase($headerB64), true);
    $payload = json_decode(base64url_decode_firebase($payloadB64), true);
    if (!$header || !$payload || empty($header['kid'])) return null;

    $certs = get_firebase_public_certs();
    if (!$certs || !isset($certs[$header['kid']])) return null;

    $publicKey = openssl_pkey_get_public($certs[$header['kid']]);
    if (!$publicKey) return null;

    $signedData = $headerB64 . '.' . $payloadB64;
    $signature  = base64url_decode_firebase($sigB64);
    if (openssl_verify($signedData, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) return null;

    // Standard Firebase ID token claim checks
    if (($payload['aud'] ?? '') !== FIREBASE_PROJECT_ID) return null;
    if (($payload['iss'] ?? '') !== 'https://securetoken.google.com/' . FIREBASE_PROJECT_ID) return null;
    if (($payload['exp'] ?? 0) < time()) return null;
    if (($payload['iat'] ?? PHP_INT_MAX) > time() + 60) return null;
    if (empty($payload['phone_number'])) return null;

    return $payload;
}

function is_customer_logged_in() {
    return !empty($_SESSION['customer_id']);
}

function customer_remember_cookie_options($expires) {
    $path = rtrim(BASE_URL, '/');
    return [
        'expires' => $expires,
        'path' => $path === '' ? '/' : $path . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function set_customer_remember_cookie($value, $expires) {
    setcookie('vegbasket_customer_remember', $value, customer_remember_cookie_options($expires));
    if ($expires > time()) {
        $_COOKIE['vegbasket_customer_remember'] = $value;
    } else {
        unset($_COOKIE['vegbasket_customer_remember']);
    }
}

function revoke_customer_remember_token() {
    global $pdo;

    $cookie = $_COOKIE['vegbasket_customer_remember'] ?? '';
    if (is_string($cookie) && preg_match('/\A([a-f0-9]{32})\.[a-f0-9]{64}\z/i', $cookie, $matches)) {
        $stmt = $pdo->prepare('DELETE FROM customer_login_tokens WHERE selector = ?');
        $stmt->execute([$matches[1]]);
    }

    set_customer_remember_cookie('', time() - 3600);
}

function issue_customer_remember_token($customerId) {
    global $pdo;

    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare('INSERT INTO customer_login_tokens (customer_id, selector, validator_hash) VALUES (?, ?, ?)');
    $stmt->execute([(int)$customerId, $selector, hash('sha256', $validator)]);

    set_customer_remember_cookie($selector . '.' . $validator, time() + (10 * 365 * 24 * 60 * 60));
}

function login_customer($customerId, $customerName) {
    revoke_customer_remember_token();
    session_regenerate_id(true);
    $_SESSION['customer_id'] = (int)$customerId;
    $_SESSION['customer_name'] = (string)$customerName;
    issue_customer_remember_token($customerId);
}

function restore_customer_login() {
    global $pdo;

    $cookieName = 'vegbasket_customer_remember';
    $cookie = $_COOKIE[$cookieName] ?? '';

    if (!empty($_SESSION['customer_id'])) {
        if (is_string($cookie) && preg_match('/\A([a-f0-9]{32})\.[a-f0-9]{64}\z/i', $cookie)) {
            set_customer_remember_cookie($cookie, time() + (10 * 365 * 24 * 60 * 60));
            return;
        }

        $stmt = $pdo->prepare('SELECT id, name FROM customers WHERE id = ?');
        $stmt->execute([(int)$_SESSION['customer_id']]);
        $customer = $stmt->fetch();
        if ($customer) {
            $_SESSION['customer_name'] = $customer['name'];
            issue_customer_remember_token($customer['id']);
        } else {
            unset($_SESSION['customer_id'], $_SESSION['customer_name']);
        }
        return;
    }

    if (!is_string($cookie) || !preg_match('/\A([a-f0-9]{32})\.([a-f0-9]{64})\z/i', $cookie, $matches)) {
        if ($cookie !== '') {
            set_customer_remember_cookie('', time() - 3600);
        }
        return;
    }

    $stmt = $pdo->prepare(
        'SELECT c.id, c.name, t.validator_hash
         FROM customer_login_tokens t
         JOIN customers c ON c.id = t.customer_id
         WHERE t.selector = ?'
    );
    $stmt->execute([$matches[1]]);
    $token = $stmt->fetch();
    if (!$token || !hash_equals($token['validator_hash'], hash('sha256', $matches[2]))) {
        set_customer_remember_cookie('', time() - 3600);
        return;
    }

    session_regenerate_id(true);
    $_SESSION['customer_id'] = (int)$token['id'];
    $_SESSION['customer_name'] = $token['name'];
    $pdo->prepare('UPDATE customer_login_tokens SET last_used_at = CURRENT_TIMESTAMP WHERE selector = ?')
        ->execute([$matches[1]]);
    set_customer_remember_cookie($cookie, time() + (10 * 365 * 24 * 60 * 60));
}

restore_customer_login();

// Fetches the logged-in customer's row (name, email, phone, etc), or null
// if nobody's logged in. Cached per-request so it only hits the DB once.
function current_customer() {
    static $customer = null;
    static $loaded = false;
    if ($loaded) return $customer;
    $loaded = true;

    if (empty($_SESSION['customer_id'])) return null;

    global $pdo;
    $stmt = $pdo->prepare("SELECT id, name, email, phone, must_change_password, customer_type, business_name, credit_limit, payment_terms_days FROM customers WHERE id = ?");
    $stmt->execute([$_SESSION['customer_id']]);
    $customer = $stmt->fetch() ?: null;
    return $customer;
}

// 'retail' for guests and ordinary customers, 'hotel'/'shop' once a B2B
// account is logged in — the single switch that makes the storefront show
// wholesale pricing instead of normal retail pricing.
function current_customer_type() {
    $customer = current_customer();
    return $customer['customer_type'] ?? 'retail';
}

function is_rider_logged_in() {
    return !empty($_SESSION['rider_id']);
}

function current_rider() {
    static $rider = null;
    static $loaded = false;
    if ($loaded) return $rider;
    $loaded = true;

    if (empty($_SESSION['rider_id'])) return null;

    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM riders WHERE id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$_SESSION['rider_id']]);
    $rider = $stmt->fetch() ?: null;
    return $rider;
}

function rider_login($pdo, $phone, $pin) {
    $phone = preg_replace('/\D+/', '', trim((string)$phone));
    $pin = trim((string)$pin);
    if ($phone === '' || $pin === '') {
        return false;
    }

    $stmt = $pdo->prepare('SELECT * FROM riders WHERE phone = ? AND is_active = 1 ORDER BY id DESC');
    $stmt->execute([$phone]);
    foreach ($stmt->fetchAll() as $rider) {
        $hash = $rider['password_hash'] ?? '';
        $legacyCode = (string)($rider['pin_code'] ?? '');
        $validHash = $hash !== '' && password_verify($pin, $hash);
        $validLegacyPin = !$validHash && $legacyCode !== '' && hash_equals($legacyCode, $pin);
        if (!$validHash && !$validLegacyPin) {
            continue;
        }

        if ($validLegacyPin) {
            $pdo->prepare('UPDATE riders SET password_hash = ?, pin_code = NULL WHERE id = ?')
                ->execute([password_hash($pin, PASSWORD_DEFAULT), (int)$rider['id']]);
        }
        $_SESSION['rider_id'] = (int)$rider['id'];
        $_SESSION['rider_name'] = $rider['name'];
        $pdo->prepare('UPDATE riders SET last_login_at = NOW() WHERE id = ?')->execute([$rider['id']]);
        return true;
    }
    return false;
}

function require_rider_login() {
    if (!is_rider_logged_in()) {
        redirect('login.php');
    }
}

function redirect($url) {
    header("Location: $url");
    exit;
}

// Sends a plain-text email to ADMIN_ALERT_EMAIL whenever a new order comes in
// (or a customer confirms they've paid). Tries reliable Gmail SMTP via
// PHPMailer first (see SMTP_* constants above); falls back to PHP's
// built-in mail() if SMTP isn't configured, since some hosts support that
// out of the box. If your host blocks both, set ADMIN_ALERT_EMAIL_ENABLED
// to false and rely on the admin/orders.php dashboard instead.
function send_order_alert($subject, $lines) {
    $body = implode("\n", $lines);

    // WhatsApp auto-send (no customer/admin login needed) will be wired up
    // here later — see send_whatsapp_alert() below, currently a no-op stub.
    send_whatsapp_alert($subject . "\n\n" . $body);

    if (!defined('ADMIN_ALERT_EMAIL_ENABLED') || !ADMIN_ALERT_EMAIL_ENABLED) return false;
    if (!defined('ADMIN_ALERT_EMAIL') || !ADMIN_ALERT_EMAIL) return false;

    if (send_email_via_smtp(ADMIN_ALERT_EMAIL, $subject, $body)) {
        return true;
    }

    $headers = 'From: ' . SITE_NAME . ' <no-reply@' . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'localhost') . ">\r\n" .
               "Content-Type: text/plain; charset=UTF-8\r\n";

    // @ suppresses warnings if mail() isn't configured on this host — we don't
    // want a failed email to break order placement.
    return @mail(ADMIN_ALERT_EMAIL, $subject, $body, $headers);
}

// Sends a plain-text email through Gmail's SMTP server using PHPMailer
// (bundled in lib/PHPMailer, no Composer needed). Returns true on success,
// false if SMTP isn't configured or the send fails — callers should fall
// back to mail() in that case so an alert is never silently lost.
function send_email_via_smtp($to, $subject, $body, $isHtml = false) {
    if (!defined('SMTP_ENABLED') || !SMTP_ENABLED) return false;
    if (!defined('SMTP_APP_PASSWORD') || SMTP_APP_PASSWORD === '' || SMTP_APP_PASSWORD === 'PASTE_YOUR_16_CHAR_GMAIL_APP_PASSWORD_HERE') return false;

    require_once __DIR__ . '/lib/PHPMailer/Exception.php';
    require_once __DIR__ . '/lib/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/lib/PHPMailer/SMTP.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_APP_PASSWORD;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        $mail->Timeout    = 10;

        $mail->setFrom(SMTP_USERNAME, SMTP_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML($isHtml);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        if ($isHtml) $mail->AltBody = trim(strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>'], "\n", $body)));

        return $mail->send();
    } catch (Exception $e) {
        return false;
    }
}

// Sends an email via SMTP first, falling back to PHP's built-in mail() —
// the same resilient pattern send_order_alert() uses. Used for password
// reset links and other transactional (non-marketing) emails.
function send_transactional_email($to, $subject, $body) {
    if (send_email_via_smtp($to, $subject, $body)) return true;
    $headers = 'From: ' . SITE_NAME . ' <no-reply@' . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'localhost') . ">\r\n" .
               "Content-Type: text/plain; charset=UTF-8\r\n";
    return @mail($to, $subject, $body, $headers);
}

function send_notification_email($to, $subject, $htmlBody, $textBody) {
    $subject = str_replace(["\r", "\n"], ' ', $subject);
    if (send_email_via_smtp($to, $subject, $htmlBody, true)) return true;

    $boundary = '=_VegBasket_' . bin2hex(random_bytes(12));
    $headers = 'From: ' . SITE_NAME . ' <no-reply@' . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'localhost') . ">\r\n" .
        "MIME-Version: 1.0\r\n" .
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"' . "\r\n";
    $body = '--' . $boundary . "\r\n" .
        "Content-Type: text/plain; charset=UTF-8\r\n" .
        "Content-Transfer-Encoding: 8bit\r\n\r\n" . $textBody . "\r\n" .
        '--' . $boundary . "\r\n" .
        "Content-Type: text/html; charset=UTF-8\r\n" .
        "Content-Transfer-Encoding: 8bit\r\n\r\n" . $htmlBody . "\r\n" .
        '--' . $boundary . '--';
    return @mail($to, $subject, $body, $headers);
}

function send_customer_order_status_notification($pdo, $orderId, $status = null) {
    $stmt = $pdo->prepare('SELECT customer_name, email, order_status FROM orders WHERE id = ?');
    $stmt->execute([(int)$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        return 'missing_email';
    }

    $status = normalize_order_status($status ?? $order['order_status']);
    if (!in_array($status, ['processing', 'delivered'], true)) {
        return 'skipped';
    }
    if (!filter_var($order['email'], FILTER_VALIDATE_EMAIL)) {
        return 'missing_email';
    }

    $statusLabel = $status === 'processing' ? 'Order confirmed' : 'Order completed';
    $orderNumber = 'ORD-' . str_pad((string)$orderId, 5, '0', STR_PAD_LEFT);
    $subject = SITE_NAME . ' order ' . $orderNumber . ': ' . $statusLabel;
    $safeName = h($order['customer_name']);
    $safeStatus = h($statusLabel);
    $safeOrderNumber = h($orderNumber);
    $html = '<!doctype html><html><body style="margin:0;background:#f4f7f1;font-family:Arial,sans-serif;color:#26301f;">' .
        '<div style="max-width:560px;margin:32px auto;background:#fff;border-radius:14px;overflow:hidden;">' .
        '<div style="padding:22px 28px;background:#1f4d36;color:#fff;font-size:20px;font-weight:bold;">' . h(SITE_NAME) . '</div>' .
        '<div style="padding:28px;"><p>Hello ' . $safeName . ',</p>' .
        '<p><strong>' . $safeOrderNumber . '</strong>: ' . $safeStatus . '.</p>' .
        ($status === 'processing' ? '<p>We have started preparing your order. We will email you again when it has been delivered.</p>' : '<p>Your order has been delivered. Thank you for shopping with us!</p>') .
        '<p style="color:#65715f;font-size:13px;margin-top:28px;">Thank you for shopping with ' . h(SITE_NAME) . '.</p></div></div></body></html>';
    $text = "Hello {$order['customer_name']},\n\n{$orderNumber}: {$statusLabel}.\n" .
        ($status === 'processing' ? "We have started preparing your order. We will email you again when it has been delivered.\n\n" : "Your order has been delivered. Thank you for shopping with us!\n\n") .
        'Thank you for shopping with ' . SITE_NAME . '.';

    try {
        $sent = send_notification_email($order['email'], $subject, $html, $text);
        if (!$sent) {
            error_log('Customer order status email could not be sent for order #' . (int)$orderId);
            return 'failed';
        }
        return 'sent';
    } catch (Throwable $e) {
        error_log('Customer order status email failed for order #' . (int)$orderId . ': ' . $e->getMessage());
        return 'failed';
    }
}

function send_notification_confirmation($email, $productName) {
    $safeName = h($productName);
    $subject = 'Notification Confirmed! We will let you know when ' . $productName . ' is back.';
    $html = '<!doctype html><html><body style="margin:0;background:#f4f7f1;font-family:Arial,sans-serif;color:#26301f;">' .
        '<div style="max-width:560px;margin:32px auto;background:#fff;border-radius:14px;overflow:hidden;">' .
        '<div style="padding:22px 28px;background:#1f4d36;color:#fff;font-size:20px;font-weight:bold;">' . h(SITE_NAME) . '</div>' .
        '<div style="padding:28px;"><h1 style="font-size:22px;margin:0 0 14px;">You’re on the list!</h1>' .
        '<p style="line-height:1.6;">We’ll email you as soon as <strong>' . $safeName . '</strong> is back in stock.</p>' .
        '<p style="margin-top:24px;"><a href="' . h(SITE_URL) . '" style="display:inline-block;padding:12px 18px;background:#1f4d36;color:#fff;text-decoration:none;border-radius:8px;">Visit MyVegBasket</a></p>' .
        '<p style="color:#65715f;font-size:13px;margin-top:28px;">You received this email because you requested a restock alert.</p></div></div></body></html>';
    $text = "Your restock alert is confirmed. We'll email you when {$productName} is back in stock.\n\n" . SITE_URL;
    return send_notification_email($email, $subject, $html, $text);
}

function dispatch_back_in_stock_notifications($pdo, $productId) {
    $productId = (int)$productId;
    if ($productId <= 0) return ['sent' => 0, 'failed' => 0];

    $productStmt = $pdo->prepare("SELECT id, name, stock, stock_mode, is_active FROM vegetables WHERE id = ?");
    $productStmt->execute([$productId]);
    $product = $productStmt->fetch();
    if (!$product || !(int)$product['is_active']) return ['sent' => 0, 'failed' => 0];

    $stock = get_storefront_display_stock($pdo, $product['id'], $product['stock_mode'] ?? 'shared', $product['stock']);
    if ($stock <= 0) return ['sent' => 0, 'failed' => 0];

    $pending = $pdo->prepare("SELECT id, email FROM back_in_stock_notifications
        WHERE vegetable_id = ? AND notified_at IS NULL ORDER BY created_at, id");
    $pending->execute([$productId]);
    $markNotified = $pdo->prepare("UPDATE back_in_stock_notifications SET notified_at = CURRENT_TIMESTAMP WHERE id = ? AND notified_at IS NULL");
    $sent = 0;
    $failed = 0;
    $safeName = h($product['name']);
    $subject = $product['name'] . ' is back in stock at ' . SITE_NAME;
    $html = '<!doctype html><html><body style="margin:0;background:#f4f7f1;font-family:Arial,sans-serif;color:#26301f;">' .
        '<div style="max-width:560px;margin:32px auto;background:#fff;border-radius:14px;overflow:hidden;">' .
        '<div style="padding:22px 28px;background:#1f4d36;color:#fff;font-size:20px;font-weight:bold;">' . h(SITE_NAME) . '</div>' .
        '<div style="padding:28px;"><div style="font-size:34px;">🥬</div><h1 style="font-size:24px;margin:8px 0 14px;">It’s back in stock!</h1>' .
        '<p style="line-height:1.6;"><strong>' . $safeName . '</strong> is available again. Order now while it’s in stock.</p>' .
        '<p style="margin-top:24px;"><a href="' . h(SITE_URL) . '" style="display:inline-block;padding:12px 18px;background:#1f4d36;color:#fff;text-decoration:none;border-radius:8px;">Shop now</a></p>' .
        '<p style="color:#65715f;font-size:13px;margin-top:28px;">You received this email because you requested a restock alert.</p></div></div></body></html>';
    $text = "{$product['name']} is back in stock at " . SITE_NAME . ". Shop now: " . SITE_URL;

    foreach ($pending->fetchAll() as $notification) {
        try {
            if (!send_notification_email($notification['email'], $subject, $html, $text)) {
                $failed++;
                error_log('Back-in-stock email could not be sent for notification ' . (int)$notification['id']);
                continue;
            }
            $markNotified->execute([(int)$notification['id']]);
            $sent++;
        } catch (Throwable $e) {
            $failed++;
            error_log('Back-in-stock email failed for notification ' . (int)$notification['id'] . ': ' . $e->getMessage());
        }
    }

    return ['sent' => $sent, 'failed' => $failed];
}

// ---- Login lockout: throttles brute-force password guessing on both the
// admin/staff login and the customer login. State is stored directly on
// the admins/customers row (failed_login_count + locked_until) rather
// than a separate attempts log, consistent with existing conventions.
// The remaining-lockout time is always computed in SQL (TIMESTAMPDIFF
// against NOW()), never in PHP, since the app/web server's timezone can
// differ from the database server's — comparing locked_until against
// PHP's time() would then be wrong.
define('LOGIN_LOCKOUT_THRESHOLD', 5);
define('LOGIN_LOCKOUT_MINUTES', 15);

function record_failed_login($pdo, $table, $id) {
    $table = $table === 'admins' ? 'admins' : 'customers';
    $pdo->prepare("UPDATE $table SET failed_login_count = failed_login_count + 1,
        locked_until = IF(failed_login_count + 1 >= ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), locked_until)
        WHERE id = ?")->execute([LOGIN_LOCKOUT_THRESHOLD, LOGIN_LOCKOUT_MINUTES, $id]);
}

function reset_failed_login($pdo, $table, $id) {
    $table = $table === 'admins' ? 'admins' : 'customers';
    $pdo->prepare("UPDATE $table SET failed_login_count = 0, locked_until = NULL WHERE id = ?")->execute([$id]);
}

// ---- Password reset tokens: random, hashed at rest (only the SHA-256
// hash is ever stored — never the raw token), single-use, 1-hour expiry.
// Shared by both the customer-facing and admin-facing "Forgot password"
// flows via the user_type discriminator.
function create_password_reset_token($pdo, $userType, $userId) {
    $raw = bin2hex(random_bytes(32));
    $hash = hash('sha256', $raw);
    $pdo->prepare("INSERT INTO password_resets (user_type, user_id, token_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))")
        ->execute([$userType, $userId, $hash]);
    return $raw;
}

function find_password_reset($pdo, $userType, $rawToken) {
    if ((string)$rawToken === '') return null;
    $hash = hash('sha256', (string)$rawToken);
    $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE user_type = ? AND token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1");
    $stmt->execute([$userType, $hash]);
    return $stmt->fetch() ?: null;
}

function consume_password_reset($pdo, $resetId) {
    $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")->execute([$resetId]);
}

// Generates a short, human-typeable temporary password (excludes
// look-alike characters like 0/O/1/l) for admin-initiated "Reset
// Password" actions — shown to the admin once, never stored or
// retrievable again afterward (only its hash is saved).
function generate_temp_password() {
    $chars = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    $pass = '';
    for ($i = 0; $i < 10; $i++) {
        $pass .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $pass;
}

// ---- WhatsApp alerts (pending integration) ----
// Placeholder only — the CallMeBot integration was removed at the user's
// request. Replace this function body with whichever WhatsApp sending
// method is chosen later (Meta Cloud API, Gupshup, Twilio, etc.). Keeping
// the function + its call site in send_order_alert() above means no other
// file needs to change once a real provider is wired in.
function send_whatsapp_alert($message) {
    return false;
}


// Looks up latitude/longitude for a text address using OpenStreetMap's free
// Nominatim geocoder (no API key needed). Used once per order to place a pin
// at the delivery address on the tracking map, then cached in the orders
// table so we don't call it again. Nominatim's usage policy allows light,
// non-bulk use like this; don't call it in a loop over many orders at once.
function geocode_address($address) {
    $address = trim((string) $address);
    if ($address === '') {
        return ['lat' => 18.5011, 'lng' => 73.9268];
    }
    $fallback = function ($addr) {
        $cityHints = [
            'hadapsar' => [18.5011, 73.9268],
            'pune' => [18.5204, 73.8567],
            'wakad' => [18.5998, 73.7423],
            'kharadi' => [18.5512, 73.9370],
            'hinjewadi' => [18.5913, 73.7376],
            'baner' => [18.5595, 73.7796],
            'chinchwad' => [18.6315, 73.7998],
            'mumbai' => [19.0760, 72.8777],
            'nashik' => [20.5937, 78.9629],
            'aurangabad' => [19.8762, 75.3433],
            'solapur' => [17.6599, 75.9064],
            'satara' => [17.6809, 74.0183],
        ];

        $lower = strtolower($addr);
        foreach ($cityHints as $token => [$lat, $lng]) {
            if (strpos($lower, $token) !== false) {
                return ['lat' => (float)$lat, 'lng' => (float)$lng];
            }
        }

        return ['lat' => 18.5011, 'lng' => 73.9268];
    };

    if (!function_exists('curl_init')) {
        return $fallback($address);
    }

    $url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' . urlencode($address);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_USERAGENT      => 'VegBasketOrderTracking/1.0 (' . (defined('ADMIN_ALERT_EMAIL') ? ADMIN_ALERT_EMAIL : 'contact@example.com') . ')',
    ]);
    $result = curl_exec($ch);
    curl_close($ch);

    if (!$result) return $fallback($address);
    $data = json_decode($result, true);
    if (!empty($data[0]['lat']) && !empty($data[0]['lon'])) {
        return ['lat' => (float)$data[0]['lat'], 'lng' => (float)$data[0]['lon']];
    }
    return $fallback($address);
}

// Fetches an order's row and makes sure its delivery address has a cached
// lat/lng (geocoding it on first use if missing). Returns the order array
// (with fresh address_lat/address_lng) or null if the order doesn't exist.
function get_order_with_geocoded_address($pdo, $orderId) {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) return null;

    if (!$order['address_lat'] || !$order['address_lng']) {
        $geo = geocode_address($order['address']);
        if ($geo) {
            $upd = $pdo->prepare("UPDATE orders SET address_lat = ?, address_lng = ? WHERE id = ?");
            $upd->execute([$geo['lat'], $geo['lng'], $orderId]);
            $order['address_lat'] = $geo['lat'];
            $order['address_lng'] = $geo['lng'];
        }
    }
    return $order;
}

// Best-effort post-checkout hook: geocodes the address if needed, finds the
// nearest active dark store, and stores an ETA estimate on the order. Meant
// to be called right after an order's transaction commits — any failure
// here (geocoding down, no dark stores yet, etc.) is swallowed so it can
// never break checkout itself.
function dispatch_order_to_dark_store($pdo, $orderId) {
    try {
        $order = get_order_with_geocoded_address($pdo, $orderId);
        if (!$order || !$order['address_lat'] || !$order['address_lng']) return null;

        $store = find_nearest_dark_store($pdo, $order['address_lat'], $order['address_lng']);
        if (!$store) return null;

        $eta = estimate_delivery_eta($store['lat'], $store['lng'], $order['address_lat'], $order['address_lng']);

        $upd = $pdo->prepare("UPDATE orders SET dark_store_id = ?, eta_minutes = ? WHERE id = ?");
        $upd->execute([$store['id'], $eta['total_minutes'], $orderId]);

        return ['dark_store' => $store, 'eta' => $eta];
    } catch (Throwable $e) {
        return null;
    }
}

// Returns the price a customer actually pays for a product right now —
// the sale_price if one is set and genuinely lower than the normal price,
// otherwise the normal price. Centralizing this so the shop page, cart,
// and order total all agree on what "the price" means.
// Parses a size label like "250 g", "500g", "1 kg", "1 litre", "250 ml"
// into what fraction of the given base unit (kg/gram/litre) it represents.
// Returns null if the label can't be understood or doesn't match that
// unit's family (e.g. a "piece"-style label). Mirrors the JS version used
// in the Add/Edit Vegetable pages so both produce identical results.
function starts_with($haystack, $needle) {
    return $needle === '' || strpos($haystack, $needle) === 0;
}

function size_fraction_of_base_unit($label, $baseUnit) {
    $baseUnit = strtolower(trim((string)$baseUnit));
    if ($baseUnit === 'grams') $baseUnit = 'gram';
    if ($baseUnit === 'kilograms' || $baseUnit === 'kgs' || $baseUnit === 'kilo') $baseUnit = 'kg';
    if ($baseUnit === 'liters' || $baseUnit === 'litres') $baseUnit = 'litre';
    if ($baseUnit === '100 g' || $baseUnit === '100gram' || $baseUnit === '100 gram') $baseUnit = '100g';
    if (!preg_match('/^([\d.]+)\s*(kilogram|kilograms|kgs|kg|gram|grams|gm|g|litre|litres|liter|liters|l|millilitre|millilitres|ml)\b/i', trim((string)$label), $m)) {
        return null;
    }
    $value = (float)$m[1];
    $unit = strtolower($m[2]);
    if ($unit === 'gm') $unit = 'g';

    $grams = null;
    $ml = null;
    if ($unit === 'kg' || starts_with($unit, 'kilogram')) {
        $grams = $value * 1000;
    } elseif ($unit === 'g' || starts_with($unit, 'gram')) {
        $grams = $value;
    } elseif ($unit === 'l' || starts_with($unit, 'litre') || starts_with($unit, 'liter')) {
        $ml = $value * 1000;
    } elseif ($unit === 'ml' || starts_with($unit, 'millilitre')) {
        $ml = $value;
    }

    if ($baseUnit === 'kg' && $grams !== null) return $grams / 1000;
    if ($baseUnit === 'gram' && $grams !== null) return $grams;
    if ($baseUnit === '100g' && $grams !== null) return $grams / 100;
    if ($baseUnit === 'litre' && $ml !== null) return $ml / 1000;
    return null;
}

// Rescales every size-option price for ONE product to match its current
// base price, e.g. if 1 kg is now ₹62, a "250 g" option becomes ₹15.50.
// Returns how many variants were updated vs. left alone (labels it
// couldn't parse, like "piece"-based sizes, are skipped untouched).
function recalculate_variant_prices($pdo, $vegId, $basePrice, $baseUnit) {
    if (!in_array($baseUnit, ['kg', 'gram', 'litre', '100g'], true) || $basePrice <= 0) {
        return ['updated' => 0, 'skipped' => 0];
    }

    try {
        $stmt = $pdo->prepare("SELECT id, label FROM vegetable_variants WHERE vegetable_id = ?");
        $stmt->execute([$vegId]);
        $variants = $stmt->fetchAll();
    } catch (Throwable $e) {
        return ['updated' => 0, 'skipped' => 0];
    }

    if (!$variants) return ['updated' => 0, 'skipped' => 0];

    try {
        $update = $pdo->prepare("UPDATE vegetable_variants SET price = ? WHERE id = ?");
        $updated = 0;
        $skipped = 0;
        foreach ($variants as $v) {
            $fraction = size_fraction_of_base_unit($v['label'], $baseUnit);
            if ($fraction === null) {
                $skipped++;
                continue;
            }
            $update->execute([round($basePrice * $fraction, 2), $v['id']]);
            $updated++;
        }
        return ['updated' => $updated, 'skipped' => $skipped];
    } catch (Throwable $e) {
        return ['updated' => 0, 'skipped' => 0];
    }
}

// Runs recalculate_variant_prices() across every product that currently
// has size options, using each product's own live price/unit. This is
// the "one click for all products" bulk action.
function recalculate_all_variant_prices($pdo) {
    $vegetables = $pdo->query("SELECT DISTINCT v.id, v.price, v.unit
        FROM vegetables v
        INNER JOIN vegetable_variants vv ON vv.vegetable_id = v.id")->fetchAll();

    $totalUpdated = 0;
    $totalSkipped = 0;
    $productsTouched = 0;
    foreach ($vegetables as $veg) {
        $result = recalculate_variant_prices($pdo, $veg['id'], (float)$veg['price'], $veg['unit']);
        $totalUpdated += $result['updated'];
        $totalSkipped += $result['skipped'];
        if ($result['updated'] > 0) $productsTouched++;
    }
    return ['products' => $productsTouched, 'updated' => $totalUpdated, 'skipped' => $totalSkipped];
}

// Handles a product photo upload from the Add/Edit Vegetable form so new
// products get a real image just by browsing a file on the admin's computer
// — no code change / filename-map edit required (that was the old way,
// via veg_thumb_html()'s hardcoded $photoMap). Returns:
//   ['path' => '<relative path to store in vegetables.image_path>', 'error' => null]
//   ['path' => null, 'error' => null]   -- no file was uploaded, leave as-is
//   ['path' => null, 'error' => '<message>'] -- upload attempted but invalid
require_once __DIR__ . '/lib/product_image_storage.php';

function handle_vegetable_image_upload($fileField) {
    if (empty($_FILES[$fileField]) || ($_FILES[$fileField]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }

    $file = $_FILES[$fileField];
    $uploadErrors = [
        UPLOAD_ERR_INI_SIZE => 'The image exceeds this server’s upload limit. Reduce the image size or ask your host to raise upload_max_filesize.',
        UPLOAD_ERR_FORM_SIZE => 'The image exceeds the form upload limit.',
        UPLOAD_ERR_PARTIAL => 'The image upload was interrupted. Please choose the image again.',
        UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary folder is unavailable. Contact your hosting provider.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded image. Check product-image storage folder permissions.',
        UPLOAD_ERR_EXTENSION => 'A server extension stopped the image upload. Contact your hosting provider.',
    ];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['path' => null, 'error' => $uploadErrors[$file['error']] ?? 'The image upload failed. Please choose the image again.'];
    }

    $maxBytes = 5 * 1024 * 1024; // 5 MB
    if ($file['size'] > $maxBytes) {
        return ['path' => null, 'error' => 'Image is too large — please upload a file under 5 MB.'];
    }

    $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if (!$finfo) {
        return ['path' => null, 'error' => 'Could not validate the uploaded image on this server.'];
    }
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!isset($allowedMimes[$mime])) {
        return ['path' => null, 'error' => 'Please upload a JPG, PNG, or WEBP image.'];
    }
    $imageInfo = @getimagesize($file['tmp_name']);
    if (!$imageInfo || ($imageInfo['mime'] ?? '') !== $mime) {
        return ['path' => null, 'error' => 'The uploaded file is not a valid JPG, PNG, or WEBP image.'];
    }

    if (!ensure_vegetable_image_storage_dir()) {
        return ['path' => null, 'error' => 'Could not create the persistent vegetable image directory.'];
    }
    $uploadDir = vegetable_image_storage_dir();

    $convertToWebp = in_array($mime, ['image/jpeg', 'image/png'], true)
        || ($mime === 'image/webp' && function_exists('imagecreatefromwebp') && function_exists('imagewebp'));
    $ext = $convertToWebp ? 'webp' : $allowedMimes[$mime];
    $filename = bin2hex(random_bytes(8)) . '.' . $ext;
    $destination = $uploadDir . '/' . $filename;

    if ($convertToWebp) {
        $conversionError = convert_vegetable_image_to_webp($file['tmp_name'], $destination, $mime);
        if ($conversionError !== null) {
            return ['path' => null, 'error' => $conversionError];
        }
    } elseif (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['path' => null, 'error' => 'Could not save the uploaded image. Please try again.'];
    }

    return ['path' => 'uploads/vegetables/' . $filename, 'error' => null];
}

function delete_vegetable_image_file($relativePath) {
    $relativePath = str_replace('\\', '/', ltrim((string)$relativePath, '/'));
    $uploadPrefix = 'uploads/vegetables/';
    if (strpos($relativePath, $uploadPrefix) !== 0) {
        return;
    }

    $filename = substr($relativePath, strlen($uploadPrefix));
    if ($filename === '' || basename($filename) !== $filename
        || !preg_match('/\A[a-f0-9]{16}\.(?:webp|jpg|png)\z/i', $filename)) {
        return;
    }

    $paths = [
        vegetable_image_storage_dir() . DIRECTORY_SEPARATOR . $filename,
        __DIR__ . '/' . $uploadPrefix . $filename,
    ];
    foreach ($paths as $fullPath) {
        if (is_file($fullPath) && !@unlink($fullPath)) {
            error_log('Could not remove replaced vegetable image: ' . $relativePath);
        }
    }
}

function vegetable_image_url($relativePath) {
    $relativePath = ltrim(str_replace('\\', '/', (string)$relativePath), '/');
    if (!in_array(strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return '';
    }

    $imageFile = resolve_vegetable_image_file($relativePath);
    if ($imageFile) {
        return BASE_URL . '/product_image.php?file=' . rawurlencode(basename($imageFile))
            . '&v=' . (int)filemtime($imageFile);
    }

    $localPath = __DIR__ . '/' . $relativePath;
    if ($relativePath !== '' && is_file($localPath)) {
        return BASE_URL . '/' . $relativePath . '?v=' . (int)filemtime($localPath);
    }
    return '';
}

function get_effective_price($veg) {
    if (!empty($veg['sale_price']) && (float)$veg['sale_price'] > 0 && (float)$veg['sale_price'] < (float)$veg['price']) {
        return (float)$veg['sale_price'];
    }
    return (float)$veg['price'];
}

// ---- B2B wholesale pricing (Hotel & Shop customers) ----
// Looks up the shared wholesale_prices override for one product; returns
// null if none is set, so callers can fall back to get_effective_price().
function get_wholesale_price($pdo, $vegId) {
    $stmt = $pdo->prepare("SELECT wholesale_price FROM wholesale_prices WHERE vegetable_id = ?");
    $stmt->execute([(int)$vegId]);
    $price = $stmt->fetchColumn();
    return $price !== false ? (float)$price : null;
}

// The single entry point for "what price does this customer pay" — used
// by both the storefront (customer self-service) and B2B manual billing,
// so the two can never drift apart. Falls back to the normal retail/
// effective price for retail customers or any product with no wholesale
// override set.
function get_price_for_customer($pdo, $veg, $customerType) {
    if (in_array($customerType, ['hotel', 'shop'], true)) {
        $wholesale = get_wholesale_price($pdo, $veg['id']);
        if ($wholesale !== null && $wholesale > 0) {
            return $wholesale;
        }
    }
    return get_effective_price($veg);
}

function get_price_for_variant_for_customer($pdo, $veg, $variant, $customerType) {
    if (in_array($customerType, ['hotel', 'shop'], true)) {
        $wholesale = get_wholesale_price($pdo, $veg['id']);
        $fraction = size_fraction_of_base_unit($variant['label'] ?? '', $veg['unit'] ?? '');
        if ($wholesale !== null && $wholesale > 0 && $fraction !== null && $fraction > 0) {
            return round($wholesale * $fraction, 2);
        }
    }
    return (float)$variant['price'];
}

function refresh_cart_prices($pdo) {
    if (empty($_SESSION['cart'])) return;

    $customerType = current_customer_type();
    $productStmt = $pdo->prepare("SELECT id, price, sale_price, unit FROM vegetables WHERE id = ? AND is_active = 1");
    $variantStmt = $pdo->prepare("SELECT id, label, price FROM vegetable_variants WHERE id = ? AND vegetable_id = ?");
    foreach ($_SESSION['cart'] as &$item) {
        $productStmt->execute([(int)$item['id']]);
        $product = $productStmt->fetch();
        if (!$product) continue;
        if (!empty($item['variant_id'])) {
            $variantStmt->execute([(int)$item['variant_id'], (int)$item['id']]);
            $variant = $variantStmt->fetch();
            if ($variant) {
                $item['price'] = get_price_for_variant_for_customer($pdo, $product, $variant, $customerType);
            }
        } else {
            $item['price'] = get_price_for_customer($pdo, $product, $customerType);
        }
    }
    unset($item);
}

// Current outstanding credit balance for a B2B customer: positive means
// they owe money (orders placed on credit minus payments received).
function get_customer_balance($pdo, $customerId) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM customer_ledger WHERE customer_id = ?");
    $stmt->execute([(int)$customerId]);
    return (float)$stmt->fetchColumn();
}

// Records one ledger entry (an order placed on credit, a payment
// received, or a manual adjustment). Never edited/deleted afterward —
// callers needing to "undo" should post an offsetting entry instead, so
// the statement always stays a true audit trail.
function record_ledger_entry($pdo, $customerId, $entryType, $amount, $orderId = null, $notes = null, $createdBy = null) {
    $pdo->prepare("INSERT INTO customer_ledger (customer_id, order_id, entry_type, amount, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([(int)$customerId, $orderId, $entryType, $amount, $notes, $createdBy]);
}

// Fetches size/weight variants (e.g. 250 g, 500 g, 1 kg) for a set of
// vegetable IDs in one query, grouped by vegetable_id. Products with no
// rows in vegetable_variants simply won't appear in the returned array —
// callers should fall back to the product's normal price/unit in that case.
function get_variants_by_vegetable($pdo, array $vegIds) {
    $vegIds = array_values(array_unique(array_filter($vegIds)));
    if (!$vegIds) return [];
    try {
        $placeholders = implode(',', array_fill(0, count($vegIds), '?'));
        $stmt = $pdo->prepare("SELECT * FROM vegetable_variants WHERE vegetable_id IN ($placeholders) ORDER BY sort_order ASC, price ASC");
        $stmt->execute($vegIds);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['vegetable_id']][] = $row;
        }
        return $out;
    } catch (PDOException $e) {
        // Table doesn't exist yet (migration_variants.sql not run) — degrade
        // to "no size options" instead of taking the whole page down.
        return [];
    }
}

function is_customer_order_variant_allowed(array $variant) {
    $fraction = size_fraction_of_base_unit($variant['label'] ?? '', 'kg');
    return $fraction === null || abs($fraction - 0.1) > 0.000001;
}

function get_customer_order_variants_by_vegetable($pdo, array $vegIds) {
    $variantsByVegetable = get_variants_by_vegetable($pdo, $vegIds);
    foreach ($variantsByVegetable as $vegetableId => $variants) {
        $variantsByVegetable[$vegetableId] = array_values(array_filter(
            $variants,
            'is_customer_order_variant_allowed'
        ));
        if (!$variantsByVegetable[$vegetableId]) {
            unset($variantsByVegetable[$vegetableId]);
        }
    }
    return $variantsByVegetable;
}

// Simple emoji lookup so the catalog looks lively without needing
// real product photos. Falls back to a generic veggie emoji.
function veg_emoji($name) {
    $map = [
        'tomato' => '🍅', 'potato' => '🥔', 'onion' => '🧅', 'carrot' => '🥕',
        'spinach' => '🥬', 'cauliflower' => '🥦', 'capsicum' => '🫑', 'brinjal' => '🍆',
        'cucumber' => '🥒', 'cabbage' => '🥬', 'green peas' => '🫛', 'ginger' => '🫚',
        'garlic' => '🧄', 'corn' => '🌽', 'sweet corn' => '🌽', 'chilli' => '🌶️',
        'green chilli' => '🌶️', 'pumpkin' => '🎃', 'beetroot' => '🍠', 'radish' => '🥕',
        'sweet potato' => '🍠', 'ladyfinger' => '🥒', 'bottle gourd' => '🥒',
        'bitter gourd' => '🥒', 'green beans' => '🫛', 'broccoli' => '🥦',
        // Fruits
        'apple' => '🍎', 'banana' => '🍌', 'mango' => '🥭', 'chikoo' => '🥭', 'chikku' => '🥭', 'sapota' => '🥭', 'orange' => '🍊',
        'grapes' => '🍇', 'papaya' => '🫐', 'watermelon' => '🍉', 'pomegranate' => '🍎',
        'guava' => '🍈', 'pineapple' => '🍍',
        // Flowers
        'rose' => '🌹', 'lotus' => '🪷', 'marigold' => '🌼', 'sunflower' => '🌻', 'hibiscus' => '🌺',
        'jasmine' => '🌼', 'periwinkle' => '💜', 'chrysanthemum' => '🌼', 'plumeria' => '🌼', 'frangipani' => '🌼',
        'tuberose' => '🌼', 'oleander' => '🌺', 'daisy' => '🌼', 'bougainvillea' => '🌺', 'crossandra' => '🌺',
        'datura' => '🌼', 'gulmohar' => '🌼', 'tulip' => '🌷', 'lily' => '🪷', 'dahlia' => '🌼',
        'orchid' => '🌸', 'balsam' => '🌼', 'lavender' => '🪻', 'passionflower' => '🌼', 'bluebell' => '🔵',
        // Dairy
        'milk' => '🥛',
        // Leafy greens
        'coriander' => '🌿', 'fenugreek' => '🌿', 'mint' => '🌿',
        'curry leaves' => '🌿', 'amaranth' => '🥬', 'lettuce' => '🥬',
    ];
    $key = strtolower($name);
    return $map[$key] ?? '🥗';
}

// Renders the product thumbnail: an admin-uploaded photo first (so new
// products never require a code change), then a local image from the
// /img directory when available, otherwise a curated fallback, then the
// emoji fallback.
function veg_thumb_html($veg, $showLoader = false, $loading = 'lazy', $fetchPriority = 'auto') {
    $loading = $loading === 'eager' ? 'eager' : 'lazy';
    $fetchPriority = in_array($fetchPriority, ['high', 'low'], true) ? $fetchPriority : 'auto';
    $renderImage = static function($src, $alt, $extraAttributes = '') use ($showLoader, $loading, $fetchPriority) {
        $loader = $showLoader
            ? '<span class="product-image-placeholder animate-pulse" aria-hidden="true"></span>'
            : '';
        $onload = $showLoader ? ' onload="this.previousElementSibling.classList.add(\'is-hidden\')"' : '';
        $onerror = $showLoader ? ' onerror="this.previousElementSibling.classList.add(\'is-hidden\')"' : '';
        return $loader . '<img src="' . h($src) . '" alt="' . h($alt) . '" loading="' . $loading . '" fetchpriority="' . $fetchPriority . '" decoding="async"'
            . $extraAttributes . $onload . $onerror
            . ' style="width:100%; height:100%; object-fit:contain; display:block; border-radius:10px; background:#fff; padding:6px; box-sizing:border-box;">';
    };
    if (!empty($veg['image_path'])) {
        $imagePath = ltrim($veg['image_path'], '/');
        $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            $webpPath = substr($imagePath, 0, -strlen($extension)) . 'webp';
            if (resolve_vegetable_image_file($webpPath)) {
                $imagePath = $webpPath;
            }
        }
        $imageUrl = vegetable_image_url($imagePath);
        if ($imageUrl !== '') {
            return $renderImage($imageUrl, $veg['name']);
        }
    }

    $slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $veg['name']));

    static $localAliasMap = [
        'greenpeas' => 'peas',
        'greenchilli' => 'chilli',
        'sweetcorn' => 'corn',
        'greenbeans' => 'greenbeans',
        'bottlegourd' => 'bottlegourd',
        'bittergourd' => 'bittergourd',
        'curryleaves' => 'curryleaves',
        'chikoo' => 'Chikoo',
        'chikku' => 'Chikoo',
        'sapota' => 'Chikoo',
    ];

    static $photoMap = [
        'tomato' => 'Tomato (1).jpg',
        'potato' => 'A Potato.jpg',
        'onion' => 'Onions 700x530.jpg',
        'carrot' => 'CARROT.jpg',
        'spinach' => 'Spinach.jpg',
        'cauliflower' => '19 - cauliflower.jpg',
        'capsicum' => 'Capsicum.jpg',
        'brinjal' => 'Brinjal eggplant.jpg',
        'cucumber' => 'Cucumber.jpg',
        'cabbage' => 'Cabbage.jpg',
        'greenpeas' => 'Green Pea.jpg',
        'ginger' => 'Ginger Root.jpg',
        'garlic' => 'Garlic image.jpg',
        'beetroot' => 'Beetroot fruit.jpg',
        'radish' => 'Radish.jpg',
        'sweetpotato' => 'A sweet potato.jpg',
        'ladyfinger' => 'Ladyfinger.jpg',
        'bottlegourd' => 'Bottle gourd.jpg',
        'bittergourd' => 'Bitter gourd.jpg',
        'greenbeans' => 'French-beans.jpg',
        'broccoli' => 'Broccoli.jpg',
        'greenchilli' => 'Green Chilli.jpg',
        'sweetcorn' => 'Sweet corn.jpg',
        'apple' => 'Apple Fruit.jpg',
        'banana' => 'Banana.jpg',
        'mango' => 'Mango.jpg',
        'orange' => 'Orange (1).jpg',
        'grapes' => 'Ripe grapes.jpg',
        'papaya' => 'Papaya.jpg',
        'watermelon' => 'Watermelon.jpg',
        'pomegranate' => 'Pomegranate photo.jpg',
        'guava' => 'Guava.jpg',
        'pineapple' => 'Pineapple.jpg',
        'chikoo' => 'Chikoo.jpg',
        'chikku' => 'Chikoo.jpg',
        'sapota' => 'Chikoo.jpg',
        'milk' => 'Milk (24299977096).jpg',
        'coriander' => 'Coriander leaves.jpg',
        'fenugreek' => 'Fenugreek.jpg',
        'mint' => 'Mint.jpg',
        'curryleaves' => 'Curry leaves.jpg',
        'amaranth' => 'Leaves of Amaranthus tricolor.jpg',
        'lettuce' => 'Raw lettuce.jpg',
    ];

    $candidates = array_values(array_unique(array_filter([
        $slug,
        $localAliasMap[$slug] ?? null,
        strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)$veg['name'])),
        strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)($localAliasMap[$slug] ?? $veg['name']))),
    ])));

    $matchLocalImage = function($directory) use ($candidates, $veg, $renderImage) {
        if (!is_dir($directory)) {
            return null;
        }

        foreach (scandir($directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }

            $normalized = strtolower(preg_replace('/[^a-z0-9]+/i', '', pathinfo($file, PATHINFO_FILENAME)));
            if (!in_array($normalized, $candidates, true)) {
                continue;
            }

            $webpFile = pathinfo($file, PATHINFO_FILENAME) . '.webp';
            if (is_file($directory . '/' . $webpFile)) {
                $file = $webpFile;
            }
            $relative = '/img/' . $file;
            return $renderImage(BASE_URL . $relative, $veg['name']);
        }

        return null;
    };

    $localMatch = $matchLocalImage(__DIR__ . '/img');
    if ($localMatch !== null) {
        return $localMatch;
    }

    foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
        foreach ($candidates as $fileName) {
            $relative = "/img/$fileName.$ext";
            if (file_exists(__DIR__ . $relative)) {
                return $renderImage(BASE_URL . $relative, $veg['name']);
            }
        }
    }

    foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
        $relative = "/assets/images/$slug.$ext";
        if (file_exists(__DIR__ . $relative)) {
            return $renderImage(BASE_URL . $relative, $veg['name']);
        }
    }

    if (isset($photoMap[$slug])) {
        $file = $photoMap[$slug];
        $remote = 'https://commons.wikimedia.org/wiki/Special:Redirect/file/' . rawurlencode($file);
        $fallback = veg_emoji($veg['name']);
        return ($showLoader ? '<span class="product-image-placeholder animate-pulse" aria-hidden="true"></span>' : '')
             . '<img src="' . h($remote) . '" alt="' . h($veg['name']) . '" loading="' . $loading . '" fetchpriority="' . $fetchPriority . '" decoding="async" referrerpolicy="no-referrer" '
             . ($showLoader ? 'onload="this.previousElementSibling.classList.add(\'is-hidden\')" ' : '')
             . 'onerror="this.style.display=\'none\';var p=this.previousElementSibling;if(p&&p.classList.contains(\'product-image-placeholder\'))p.classList.add(\'is-hidden\');this.nextElementSibling.style.display=\'flex\';" '
             . 'style="width:100%; height:100%; object-fit:contain; display:block; border-radius:10px; background:#fff; padding:6px; box-sizing:border-box;">'
             . '<span aria-hidden="true" style="display:none; width:100%; height:100%; align-items:center; justify-content:center; font-size:3.4rem; background:#fff; border-radius:10px;">'
             . $fallback . '</span>';
    }

    return '<span style="font-size:3.4rem;">' . veg_emoji($veg['name']) . '</span>';
}

function cart_item_image_html($pdo, $item) {
    static $productsById = [];
    $productId = (int)($item['id'] ?? 0);

    if ($productId > 0 && !array_key_exists($productId, $productsById)) {
        $stmt = $pdo->prepare('SELECT name, image_path FROM vegetables WHERE id = ? LIMIT 1');
        $stmt->execute([$productId]);
        $productsById[$productId] = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $product = $productId > 0 ? ($productsById[$productId] ?? null) : null;
    if (!$product) {
        $productName = trim((string)($item['product_name'] ?? $item['name'] ?? 'Fresh produce'));
        $productName = preg_replace('/\s+\([^()]*\)$/u', '', $productName) ?: $productName;
        $product = [
            'name' => $productName !== '' ? $productName : 'Fresh produce',
            'image_path' => $item['image_path'] ?? '',
        ];
    }

    return veg_thumb_html($product, false, 'lazy');
}
