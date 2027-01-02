<?php
if (!isset($pdo)) { require_once __DIR__ . '/../config.php'; }

// Force a customer with a pending admin-reset or completed-reset password
// to set their own new password before using any other page.
if (is_customer_logged_in()) {
    $__script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (!in_array($__script, ['change_password.php', 'logout.php'], true) && !empty(current_customer()['must_change_password'])) {
        redirect(BASE_URL . '/change_password.php');
    }
}

$search_q = trim($_GET['q'] ?? '');
$__headerCartSubtotal = (float)cart_total();
$__headerOfferTotals = get_cart_offer_totals($pdo, $__headerCartSubtotal);
$__headerDeliveryCharge = $__headerOfferTotals['delivery_charge'];

$__meta_desc = $meta_description ?? SITE_DESCRIPTION;
$__page_title_full = isset($page_title_full)
    ? h($page_title_full)
    : (isset($page_title) ? h($page_title) . ' | ' : '') . SITE_NAME;
$__canonical = SITE_URL . strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
if (!empty($is_homepage)) {
    $__canonical = rtrim(SITE_URL, '/') . '/index.php';
    if (isset($category) && trim((string)$category) !== '' && strcasecmp(trim((string)$category), 'All') !== 0) {
        $__canonical .= '?category=' . urlencode(trim((string)$category));
    }
}
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $__page_title_full ?></title>
<meta name="description" content="<?= h($__meta_desc) ?>">
<link rel="canonical" href="<?= h($__canonical) ?>">

<!-- Open Graph / social sharing -->
<meta property="og:site_name" content="<?= h(SITE_NAME) ?>">
<meta property="og:title" content="<?= $__page_title_full ?>">
<meta property="og:description" content="<?= h($__meta_desc) ?>">
<meta property="og:type" content="website">
<meta property="og:url" content="<?= h($__canonical) ?>">
<meta property="og:image" content="<?= h(SITE_URL) ?>/assets/images/og-image.png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= $__page_title_full ?>">
<meta name="twitter:description" content="<?= h($__meta_desc) ?>">
<meta name="twitter:image" content="<?= h(SITE_URL) ?>/assets/images/og-image.png">

<link rel="icon" type="image/png" href="<?= BASE_URL ?>/assets/images/icon-192.png">

<!-- Installable app (Android/iOS "Add to Home Screen") -->
<link rel="manifest" href="<?= BASE_URL ?>/manifest.json">
<meta name="theme-color" content="#166534">
<link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/images/icon-192.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?= h(SITE_NAME) ?>">
<script>
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('<?= BASE_URL ?>/sw.js').catch(() => {});
    });
  }
</script>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<script>
  window.__VEGBASKET_BASE__ = "<?= BASE_URL ?>";
  window.__VEGBASKET_CURRENCY__ = <?= json_encode(SITE_CURRENCY) ?>;
  window.__VEGBASKET_DELIVERY_THRESHOLD__ = <?= json_encode((float)DELIVERY_FREE_THRESHOLD) ?>;
  window.__VEGBASKET_DELIVERY_CHARGE__ = <?= json_encode((float)DELIVERY_CHARGE) ?>;
</script>

<?php if (!empty($is_homepage)): ?>
<script type="application/ld+json">
<?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'LocalBusiness',
    'name' => SITE_NAME,
    'description' => SITE_DESCRIPTION,
    'url' => SITE_URL,
    'telephone' => '+91 79723 81861',
    'email' => 'myvegbasketcare@gmail.com',
    'image' => SITE_URL . '/assets/images/og-image.png',
    'priceRange' => '₹₹',
    'areaServed' => array_keys(get_serviceable_delivery_areas()),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
</script>
<?php endif; ?>
</head>
<body<?= !empty($is_homepage) ? ' class="home-page"' : '' ?>>

<style>
  /* Mobile menu: hidden on desktop, shown only on narrow screens where the
     horizontal nav links get hidden by the existing responsive CSS. This
     guarantees Login/My Orders/Track Order/Admin stay reachable on phones. */
  #mobileMenuToggle{ display:none; }
  @media (max-width: 560px){
    #mobileMenuToggle{
      display:flex; align-items:center; justify-content:center;
      width:38px; height:38px; background:rgba(255,255,255,0.12);
      border:1px solid rgba(255,255,255,0.3); border-radius:8px;
      color:#fff; font-size:1.2rem; cursor:pointer;
    }
  }
</style>

<header class="site-header">
  <div class="delivery-location-row">
    <button type="button" class="delivery-location-picker" id="deliveryLocationBtn" aria-label="Set delivery area" aria-haspopup="dialog" aria-controls="deliveryLocationModal" aria-expanded="false">
      <span class="location-pin" aria-hidden="true">⌖</span>
      <span class="location-copy">
        <span class="location-kicker">DELIVERY AREA</span>
        <span class="location-value" id="deliveryLocationValue">Choose your area</span>
      </span>
      <span class="location-chevron" aria-hidden="true">⌄</span>
    </button>
    <span class="quick-delivery-promise">
      <span aria-hidden="true">⚡</span>
      <span class="quick-delivery-copy">
        <strong>Freshness, delivered fast</strong>
      </span>
    </span>
  </div>
  <div class="header-inner">
    <a href="<?= BASE_URL ?>/index.php" class="logo">
      <img src="<?= BASE_URL ?>/assets/images/logo-icon.png" alt="" style="height:38px; width:38px; display:block;">
      <span><?= h(SITE_NAME) ?></span>
    </a>

    <form class="search-form" action="<?= BASE_URL ?>/index.php" method="get" role="search" autocomplete="off">
      <input type="search" name="q" placeholder="Search fruits, vegetables..." value="<?= h($search_q) ?>" aria-label="Search fruits and vegetables" aria-controls="searchSuggestions" aria-expanded="false">
      <button type="button" class="search-mic" id="searchMicBtn" aria-label="Search by voice" title="Search by voice">🎙</button>
      <button type="submit" aria-label="Search">⌕</button>
      <div class="search-suggestions" id="searchSuggestions" hidden></div>
    </form>

    <div class="nav-actions">
      <?php $__cust = is_customer_logged_in() ? current_customer() : null; ?>
      <div class="header-menu">
        <button type="button" class="header-action-button" id="loginMenuBtn" aria-expanded="false" aria-controls="loginDropdown">
          <?= $__cust ? 'Hi, ' . h(explode(' ', trim($__cust['name'] ?? 'Account'))[0]) : 'Login' ?><span aria-hidden="true">⌄</span>
        </button>
        <div class="header-dropdown" id="loginDropdown" hidden>
          <?php if (!$__cust): ?>
            <div class="header-dropdown-intro"><strong>Welcome to MyVegBasket</strong><span>Fresh picks are just a few clicks away.</span></div>
            <a href="<?= BASE_URL ?>/login.php">Login to your account</a>
            <a href="<?= BASE_URL ?>/register.php">New customer? <strong>Sign up</strong></a>
            <a href="<?= BASE_URL ?>/farmer/login.php">🌱 Farmer Login</a>
            <a href="<?= BASE_URL ?>/my_account.php">My Profile &amp; Orders</a>
            <span class="header-dropdown-unavailable">Wishlist <small>Coming soon</small></span>
            <a href="<?= BASE_URL ?>/offers.php">Rewards &amp; offers</a>
            <span class="header-dropdown-unavailable">Gift Cards <small>Coming soon</small></span>
          <?php else: ?>
            <div class="header-dropdown-intro"><strong><?= h($__cust['name'] ?? 'My account') ?></strong><span><?= h($__cust['email'] ?? '') ?></span></div>
            <a href="<?= BASE_URL ?>/my_account.php">My Profile</a>
            <a href="<?= BASE_URL ?>/my_account.php">Orders</a>
            <a href="<?= BASE_URL ?>/farmer/login.php">🌱 Farmer Login</a>
            <span class="header-dropdown-unavailable">Wishlist <small>Coming soon</small></span>
            <a href="<?= BASE_URL ?>/offers.php">Rewards &amp; offers</a>
            <span class="header-dropdown-unavailable">Gift Cards <small>Coming soon</small></span>
            <a class="header-dropdown-danger" href="<?= BASE_URL ?>/logout.php">Log out</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="header-menu">
        <button type="button" class="header-action-button" id="moreMenuBtn" aria-expanded="false" aria-controls="moreDropdown">More <span aria-hidden="true">⌄</span></button>
        <div class="header-dropdown more-dropdown" id="moreDropdown" hidden>
          <span class="header-dropdown-unavailable">Notification preferences <small>Coming soon</small></span>
          <a href="<?= BASE_URL ?>/faq.php">24x7 Customer Care</a>
          <a href="<?= BASE_URL ?>/enquiry.php">Advertise with us</a>
          <button type="button" id="installAppBtn" class="header-dropdown-install">⬇ Download the app</button>
        </div>
      </div>
      <button class="cart-btn" id="openCartBtn" type="button" aria-label="Open cart">
        <span aria-hidden="true">🧺</span> Cart
        <span class="cart-count" id="cartCount"><?= cart_count() ?></span>
      </button>
      <button type="button" id="mobileMenuToggle" aria-label="Menu">☰</button>
    </div>
  </div>

  <!-- Mobile menu panel: only ever visible on narrow screens (the toggle
       button itself is hidden on desktop), so this never affects desktop -->
  <div id="mobileMenuPanel" style="display:none; background:#232F3E; border-top:1px solid rgba(255,255,255,0.15); padding:8px 20px 16px;">
    <button type="button" id="installAppBtnMobile" style="display:none; width:100%; align-items:center; gap:8px; background:#78B82F; color:#232F3E; border:none; padding:12px 4px; border-radius:8px; font-weight:700; font-size:0.95rem; cursor:pointer; font-family:inherit; margin-bottom:8px; text-align:left; justify-content:flex-start; padding-left:12px;">⬇ Install App</button>
    <a href="<?= BASE_URL ?>/index.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">🛒 Shop</a>
    <a href="<?= BASE_URL ?>/budget_basket.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">💰 Build a budget basket</a>
    <a href="<?= BASE_URL ?>/offers.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">🎉 Offers</a>
    <a href="<?= BASE_URL ?>/track_order.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">📍 Track Order</a>
    <a href="<?= BASE_URL ?>/enquiry.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">💬 Enquire Now</a>
    <?php if (is_customer_logged_in()): ?>
      <a href="<?= BASE_URL ?>/my_account.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">🧾 My Orders</a>
      <a href="<?= BASE_URL ?>/logout.php" style="display:block; padding:12px 4px; color:#FFB4A8; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">🚪 Log out</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/login.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">👤 Login / Sign up</a>
      <a href="<?= BASE_URL ?>/b2b_login.php" style="display:block; padding:12px 4px; color:#fff; text-decoration:none; font-weight:600; border-bottom:1px solid rgba(255,255,255,0.1);">🏨 Hotel/Shop Partner Login</a>
    <?php endif; ?>
  </div>
</header>

<div class="location-modal" id="deliveryLocationModal" role="dialog" aria-modal="true" aria-labelledby="deliveryLocationTitle" hidden>
  <div class="location-modal-card">
    <button type="button" class="location-modal-close" id="deliveryLocationClose" aria-label="Close location dialog">×</button>
    <p class="section-kicker">DELIVERY AREA</p>
    <h2 id="deliveryLocationTitle">Where should we deliver?</h2>
    <p>Your delivery address is confirmed securely at checkout.</p>
    <form id="deliveryLocationForm">
      <label for="deliveryAreaInput">Area or neighbourhood</label>
      <input id="deliveryAreaInput" name="area" type="text" maxlength="80" placeholder="e.g. Hadapsar, Pune" autocomplete="address-level2" required>
      <button type="submit">Save area</button>
    </form>
  </div>
</div>

<script>
  (function () {
    const toggle = document.getElementById('mobileMenuToggle');
    const panel = document.getElementById('mobileMenuPanel');
    toggle?.addEventListener('click', (e) => {
      e.stopPropagation();
      panel.style.display = panel.style.display === 'block' ? 'none' : 'block';
    });
    document.addEventListener('click', (e) => {
      if (panel && panel.style.display === 'block' && !panel.contains(e.target) && e.target !== toggle) {
        panel.style.display = 'none';
      }
    });
  })();
</script>

<!-- "Add to Home Screen" instructions fallback — shown when the browser
     either has no native install prompt (iOS Safari, some Android browsers)
     or hasn't fired beforeinstallprompt yet (Chrome has its own engagement
     heuristics and may delay/skip it entirely). -->
<div id="iosInstallOverlay" style="display:none; position:fixed; inset:0; background:rgba(35,47,62,0.55); z-index:999; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:18px; padding:26px 24px; max-width:320px; width:90%; box-shadow:0 20px 50px rgba(0,0,0,0.3); text-align:center;">
    <h3 style="margin:0 0 14px;">Install MyVegBasket</h3>
    <p id="installInstructionsText" style="color:#232F3E; margin:0 0 20px;">Tap the <strong>Share</strong> button <span style="font-size:1.1rem;">⬆️</span> in Safari's toolbar, then choose <strong>"Add to Home Screen."</strong></p>
    <a href="#" id="iosInstallClose" style="color:#5D8F24; font-weight:700; text-decoration:none;">Got it</a>
  </div>
</div>

<script>
  (function () {
    const installBtn = document.getElementById('installAppBtn');
    const installBtnMobile = document.getElementById('installAppBtnMobile');
    const allInstallBtns = [installBtn, installBtnMobile].filter(Boolean);
    const iosOverlay  = document.getElementById('iosInstallOverlay');
    const instructionsText = document.getElementById('installInstructionsText');
    let deferredPrompt = null;

    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const isIOS = /iphone|ipad|ipod/i.test(window.navigator.userAgent);

    if (isStandalone) {
      // Already installed and running as an app — nothing to show.
      return;
    }

    function showInstallButtons() {
      allInstallBtns.forEach(btn => { btn.style.display = 'flex'; });
    }
    function hideInstallButtons() {
      allInstallBtns.forEach(btn => { btn.style.display = 'none'; });
    }

    async function handleInstallClick() {
      if (deferredPrompt) {
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        hideInstallButtons();
        return;
      }
      // No native prompt available (iOS, or Chrome hasn't offered one yet) —
      // fall back to manual "Add to Home Screen" instructions so the option
      // is never a dead end for the user.
      if (!isIOS) {
        instructionsText.innerHTML = 'Open your browser menu <strong>(⋮ or ⋯)</strong> and tap <strong>"Install app"</strong> or <strong>"Add to Home screen."</strong>';
      }
      iosOverlay.style.display = 'flex';
    }

    allInstallBtns.forEach(btn => btn.addEventListener('click', handleInstallClick));

    document.getElementById('iosInstallClose')?.addEventListener('click', (e) => {
      e.preventDefault();
      iosOverlay.style.display = 'none';
    });
    iosOverlay.addEventListener('click', (e) => {
      if (e.target === iosOverlay) iosOverlay.style.display = 'none';
    });

    // Chrome/Edge/Android: capture the real install prompt whenever it fires
    // so the click handler above can use it instead of the manual fallback.
    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      deferredPrompt = e;
      showInstallButtons();
    });

    window.addEventListener('appinstalled', hideInstallButtons);

    // Always show the Install App option — on iOS immediately (Safari never
    // fires beforeinstallprompt), and everywhere else after a short delay so
    // the button isn't permanently invisible for users/browsers where the
    // native prompt event never arrives (it'll just open the manual
    // instructions overlay for those cases instead of doing nothing).
    if (isIOS) {
      showInstallButtons();
    } else {
      setTimeout(showInstallButtons, 1200);
    }
  })();
</script>

<!-- Cart Drawer (interactive, loaded on every page) -->
<div class="cart-overlay" id="cartOverlay"></div>
<aside class="cart-drawer" id="cartDrawer" aria-label="Shopping cart">
  <div class="cart-drawer-head">
    <strong>Your basket</strong>
    <button class="cart-close" id="closeCartBtn" aria-label="Close cart">✕</button>
  </div>
  <div class="cart-drawer-body" id="cartDrawerBody">
    <p style="color:#66717F;">Loading your basket...</p>
  </div>
  <div class="cart-drawer-foot">
    <div class="cart-delivery-summary">
      <span class="cart-delivery-icon" aria-hidden="true">⌖</span>
      <span><small>Delivery area · confirm address at checkout</small><strong id="cartDeliveryArea">Choose your area</strong></span>
      <button type="button" id="cartEditAreaBtn">Edit</button>
    </div>
    <div class="cart-bill-summary">
      <div class="cart-total-row">
        <span>Subtotal</span>
        <span id="cartDrawerTotal"><?= SITE_CURRENCY ?><?= number_format($__headerCartSubtotal, 2) ?></span>
      </div>
      <div class="cart-total-row" id="cartDrawerDiscountRow" style="<?= $__headerOfferTotals['discount'] > 0 ? '' : 'display:none;' ?>color:#1f4d36;">
        <span id="cartDrawerDiscountLabel"><?= $__headerOfferTotals['coupon'] ? 'Coupon discount' : 'Automatic discount' ?></span>
        <span id="cartDrawerDiscount">−<?= $__headerOfferTotals['discount'] > 0 ? SITE_CURRENCY . number_format($__headerOfferTotals['discount'], 2) : '' ?></span>
      </div>
      <div class="cart-total-row cart-delivery-row">
        <span>Delivery</span>
        <span id="cartDrawerDelivery"><?= $__headerCartSubtotal > 0 ? ($__headerDeliveryCharge > 0 ? SITE_CURRENCY . number_format($__headerDeliveryCharge, 2) : 'FREE') : '—' ?></span>
      </div>
      <div class="cart-total-row cart-grand-row">
        <span>Estimated total</span>
        <strong id="cartDrawerGrandTotal"><?= SITE_CURRENCY ?><?= number_format($__headerCartSubtotal > 0 ? $__headerOfferTotals['total'] : 0, 2) ?></strong>
      </div>
    </div>
    <p class="cart-payment-note">UPI QR at checkout<?= $__cust && in_array($__cust['customer_type'] ?? '', ['hotel', 'shop'], true) ? ' · business credit may be available' : '' ?></p>
    <a href="<?= BASE_URL ?>/checkout.php" class="btn btn-primary btn-block">Continue to checkout <span aria-hidden="true">→</span></a>
  </div>
</aside>

<div class="toast" id="toast"></div>
