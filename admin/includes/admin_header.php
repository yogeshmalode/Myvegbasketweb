<?php
$admin_username = $_SESSION['admin_username'] ?? 'Admin';
$admin_role_label = ucfirst($_SESSION['admin_role'] ?? 'admin');
$current_page = basename($_SERVER['PHP_SELF']);
$wideAdminPages = ['dark_stores.php', 'deliveries.php', 'riders.php', 'categories.php'];
$wideAdminClass = in_array($current_page, $wideAdminPages, true) ? ' admin-wide-page' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($page_title) ? h($page_title) . ' | ' : '' ?>MyVegBasket Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int)filemtime(__DIR__ . '/../../assets/css/style.css') ?>">
<link rel="stylesheet" href="admin.css?v=<?= (int)filemtime(__DIR__ . '/../admin.css') ?>">
</head>
<body class="admin-body<?= $current_page === 'orders.php' ? ' admin-orders-page' : '' ?><?= $wideAdminClass ?>">
<header class="admin-topbar">
  <div class="admin-topbar-left">
    <button type="button" class="admin-sidebar-toggle" id="adminSidebarToggle" aria-expanded="true" aria-controls="adminSidebar" title="Hide/Show menu">☰</button>
    <a href="dashboard.php" class="admin-brand"><img src="../assets/images/logo-icon.png" alt="MyVegBasket"> <span>MyVegBasket Admin</span></a>
  </div>
  <div class="admin-user-top">
    <span class="admin-user-avatar"><?= h(strtoupper(substr($admin_username,0,1))) ?></span>
    <span class="admin-user-copy"><strong><?= h($admin_username) ?></strong><small><?= h($admin_role_label) ?></small></span>
    <span class="admin-user-chevron">⌄</span>
    <a href="logout.php" aria-label="Log out" style="margin-left:12px; padding:8px 12px; border:1px solid rgba(255,255,255,.55); border-radius:8px; color:#fff; font-size:.85rem; font-weight:700; white-space:nowrap;">⇥ Logout</a>
  </div>
</header>

<aside class="admin-sidebar" id="adminSidebar">
  <div class="admin-profile-card">
    <span class="admin-profile-avatar"><?= h(strtoupper(substr($admin_username,0,1))) ?></span>
    <div><strong><?= h($admin_username) ?></strong><small><?= h($admin_role_label) ?></small></div>
    <span class="admin-profile-arrow">⌄</span>
  </div>
  <nav class="admin-sidebar-nav" aria-label="Admin navigation">
    <?php
    // Grouped into sections so the order-to-delivery workflow (Orders,
    // Fulfillment, Dark Stores, Riders, Deliveries) reads as one cohesive
    // block instead of 20 flat, unrelated-looking links.
    $navGroups = [
      'Overview' => [
        ['dashboard.php','⌂','Dashboard'],
        ['management_check.php','♢','System Check'],
      ],
      'Orders & Delivery' => [
        ['orders.php','▱','Orders'],
        ['deliveries.php','🚚','Deliveries'],
        ['dark_stores.php','🏬','Stores'],
        ['riders.php','🛵','Riders'],
        ['scan_delivery.php','📷','Scan Delivery'],
      ],
      'Catalog & Pricing' => [
        ['vegetables.php','♧','Vegetables'],
        ['categories.php','🏷','Categories'],
        ['catalog_pricing.php','⚡','Catalog & Live Pricing'],
        ['offers.php','🎁','Offers'],
        ['storefront_banners.php','🖼','Storefront Banners'],
        ['subscriptions.php','♻','Subscriptions'],
      ],
      'Operations' => [
        ['inventory.php','▣','Inventory'],
        ['billing.php','▤','Billing (POS)'],
        ['wastage.php','♜','Wastage'],
        ['procurement.php','🧾','Procurement'],
        ['farmer_portal.php','🌱','Farmer Portal'],
        ['farmer_app_requirements.php','🧺','Farmer App Demand'],
        ['admin_rates.php','📊','Local Mandi Rates'],
        ['daily_procurement_dashboard.php','📈','Daily Procurement'],
        ['stock_transfer.php','🚛','Stock Transfer'],
        ['store_procurement.php','🏪','Store Procurement'],
        ['reports.php','▥','Reports (P&L)'],
        ['attendance.php','🕒','Attendance & Hours'],
      ],
      'Hotel & Shop (B2B)' => [
        ['b2b_customers.php','🏨','B2B Customers'],
        ['b2b_billing.php','🧾','B2B Billing'],
        ['b2b_wholesale_prices.php','💰','Wholesale Prices'],
        ['b2b_ledger.php','📒','Ledger & Payments'],
      ],
      'Administration' => [
        ['users.php','♙','Users'],
        ['team_portal_access.php','🔑','Team Portal PIN'],
        ['customers.php','☺','Customers'],
        ['role_permissions.php','🔐','Role Permissions'],
        ['tenants.php','🏢','Tenants'],
      ],
    ];
    $roleAllowedPages = is_admin_role() ? null : get_role_allowed_pages($pdo, admin_role());
    foreach ($navGroups as $groupLabel => $items):
      $visibleItems = array_filter($items, function($item) use ($roleAllowedPages, $pdo) {
        // Store Procurement is a per-user grant (admins.can_procure + the
        // user's own store being Independent), not a role-wide permission —
        // it gets its own check instead of the role_page_permissions list.
        if ($item[0] === 'store_procurement.php') return can_access_store_procurement($pdo);
        if ($item[0] === 'tenants.php' && is_tenant_request()) return false;

        // Buying/distribution is a central, admin-only job under the
        // centralized-procurement model — never show these to staff/delivery
        // even if role_page_permissions were ever edited to include them.
        $adminOnlyPages = ['users.php', 'team_portal_access.php', 'customers.php', 'management_check.php', 'role_permissions.php', 'tenants.php', 'daily_procurement_dashboard.php', 'stock_transfer.php', 'b2b_customers.php', 'b2b_wholesale_prices.php', 'b2b_ledger.php', 'farmer_portal.php', 'farmer_app_requirements.php', 'admin_rates.php', 'storefront_banners.php'];
        if (in_array($item[0], $adminOnlyPages, true) && !is_admin_role()) return false;
        if ($roleAllowedPages !== null && !in_array($item[0], rbac_always_allowed_pages(), true) && !in_array($item[0], $roleAllowedPages, true)) return false;
        return true;
      });
      if (empty($visibleItems)) continue;
    ?>
      <div class="admin-side-group-label"><?= h($groupLabel) ?></div>
      <?php foreach ($visibleItems as $item):
        $active = $current_page === $item[0] || ($item[0]==='dashboard.php' && $current_page==='index.php');
      ?>
        <a class="admin-side-link <?= $active ? 'active' : '' ?>" href="<?= h($item[0]) ?>"<?= $item[0] === 'farmer_portal.php' ? ' target="_blank" rel="noopener"' : '' ?>><span class="admin-side-icon"><?= $item[1] ?></span><span class="admin-side-text"><?= h($item[2]) ?></span></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <a class="admin-side-link" href="<?= BASE_URL ?>/index.php" target="_blank"><span class="admin-side-icon">▣</span><span class="admin-side-text">View Store</span><span class="admin-external">↗</span></a>
    <a class="admin-side-link" href="change_password.php"><span class="admin-side-icon">🔒</span><span class="admin-side-text">Change Password</span></a>
    <a class="admin-side-link admin-logout" href="logout.php"><span class="admin-side-icon">⇥</span><span class="admin-side-text">Logout</span></a>
  </nav>
  <div class="admin-sidebar-footer">© <?= date('Y') ?> MyVegBasket<br><span>All rights reserved.</span></div>
</aside>
<div class="admin-sidebar-overlay" id="adminSidebarOverlay"></div>

<script>
(function(){
  const body=document.body, btn=document.getElementById('adminSidebarToggle'), sidebar=document.getElementById('adminSidebar'), overlay=document.getElementById('adminSidebarOverlay');
  const key='myvegbasket_admin_sidebar_collapsed';
  if(localStorage.getItem(key)==='1') body.classList.add('admin-sidebar-collapsed');
  function sync(){ const collapsed=body.classList.contains('admin-sidebar-collapsed'); btn.setAttribute('aria-expanded', String(!collapsed)); btn.title=collapsed?'Show menu':'Hide menu'; }
  btn.addEventListener('click',function(){
    if(window.innerWidth<=900){ body.classList.toggle('admin-sidebar-mobile-open'); }
    else { body.classList.toggle('admin-sidebar-collapsed'); localStorage.setItem(key, body.classList.contains('admin-sidebar-collapsed')?'1':'0'); }
    sync();
  });
  overlay.addEventListener('click',function(){body.classList.remove('admin-sidebar-mobile-open');});
  sync();
})();
</script>
<main class="admin-main"><div class="container admin-content">
