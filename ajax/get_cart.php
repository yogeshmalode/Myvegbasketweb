<?php
require_once __DIR__ . '/../config.php';

reconcile_cart_stock($pdo);
$cart = $_SESSION['cart'] ?? [];
$recentOrders = [];
$sessionOrderIds = $_SESSION['guest_order_access'] ?? [];
if (!is_array($sessionOrderIds)) {
    $sessionOrderIds = [];
}
$sessionOrderIds = array_slice(
    array_values(array_unique(array_filter(array_map('intval', $sessionOrderIds)))),
    -10
);

if (is_customer_logged_in()) {
    $customerId = (int)$_SESSION['customer_id'];
    if ($sessionOrderIds) {
        $placeholders = implode(',', array_fill(0, count($sessionOrderIds), '?'));
        $ordersStmt = $pdo->prepare(
            "SELECT id, total_amount, payment_method, payment_status, order_status, created_at
             FROM orders WHERE customer_id = ? OR id IN ($placeholders)
             ORDER BY created_at DESC LIMIT 5"
        );
        $ordersStmt->execute(array_merge([$customerId], $sessionOrderIds));
    } else {
        $ordersStmt = $pdo->prepare(
            "SELECT id, total_amount, payment_method, payment_status, order_status, created_at
             FROM orders WHERE customer_id = ? ORDER BY created_at DESC LIMIT 5"
        );
        $ordersStmt->execute([$customerId]);
    }
    $recentOrders = $ordersStmt->fetchAll();
} elseif ($sessionOrderIds) {
    $placeholders = implode(',', array_fill(0, count($sessionOrderIds), '?'));
    $ordersStmt = $pdo->prepare(
        "SELECT id, total_amount, payment_method, payment_status, order_status, created_at
         FROM orders WHERE id IN ($placeholders) ORDER BY created_at DESC LIMIT 5"
    );
    $ordersStmt->execute($sessionOrderIds);
    $recentOrders = $ordersStmt->fetchAll();
}
?>
<?php if ($recentOrders): ?>
  <section class="cart-drawer-orders" aria-labelledby="cartDrawerOrdersTitle">
    <h3 id="cartDrawerOrdersTitle">Recent orders</h3>
    <p class="cart-drawer-orders-note"><?= is_customer_logged_in() ? 'Track your latest purchases.' : 'Guest orders on this browser are saved here for tracking.' ?></p>
    <?php foreach ($recentOrders as $recentOrder): ?>
      <article class="cart-drawer-order">
        <div class="cart-drawer-order-heading">
          <strong>Order #<?= (int)$recentOrder['id'] ?></strong>
          <span><?= h(ucfirst(str_replace('_', ' ', normalize_order_status($recentOrder['order_status'])))) ?></span>
        </div>
        <p><?= h(date('d M Y', strtotime($recentOrder['created_at']))) ?> · <?= SITE_CURRENCY ?><?= number_format((float)$recentOrder['total_amount'], 2) ?> · <?= h(strtoupper($recentOrder['payment_method'] === 'upi_qr' ? 'UPI' : $recentOrder['payment_method'])) ?></p>
        <a href="<?= BASE_URL ?>/track_order.php?order_id=<?= (int)$recentOrder['id'] ?>">📍 Track order</a>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php if (empty($cart)): ?>
  <p style="color:#5B6656; text-align:center; padding:30px 0;">Your basket is empty.<br>Add some fresh vegetables! 🥬</p>
<?php else: ?>
  <?php foreach ($cart as $item): ?>
    <div class="cart-item" data-id="<?= h($item['key'] ?? $item['id']) ?>"
         data-product-id="<?= (int)$item['id'] ?>"
         data-variant-id="<?= (int)($item['variant_id'] ?? 0) ?>">
      <div class="cart-item-image"><?= cart_item_image_html($pdo, $item) ?></div>
      <div class="cart-item-info">
        <div class="cart-item-name"><?= h($item['name']) ?></div>
        <div class="cart-item-meta">
          <?= SITE_CURRENCY ?><?= number_format($item['price'],2) ?> x
          <input type="number" class="cart-qty-input" data-id="<?= h($item['key'] ?? $item['id']) ?>" value="<?= (int)$item['qty'] ?>" min="1" style="width:44px; border:1px solid #D9E0CD; border-radius:4px;">
          <?= h($item['unit']) ?>
        </div>
      </div>
      <a href="#" class="remove-link" data-id="<?= h($item['key'] ?? $item['id']) ?>">Remove</a>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
