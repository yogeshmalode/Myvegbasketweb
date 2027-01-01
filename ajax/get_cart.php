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
            "SELECT id, total_amount, discount_amount, coupon_code, payment_method, payment_status,
                    order_status, created_at, address, delivery_area, delivery_pincode,
                    delivery_date, delivery_slot
             FROM orders WHERE customer_id = ? OR id IN ($placeholders)
             ORDER BY created_at DESC LIMIT 5"
        );
        $ordersStmt->execute(array_merge([$customerId], $sessionOrderIds));
    } else {
        $ordersStmt = $pdo->prepare(
            "SELECT id, total_amount, discount_amount, coupon_code, payment_method, payment_status,
                    order_status, created_at, address, delivery_area, delivery_pincode,
                    delivery_date, delivery_slot
             FROM orders WHERE customer_id = ? ORDER BY created_at DESC LIMIT 5"
        );
        $ordersStmt->execute([$customerId]);
    }
    $recentOrders = $ordersStmt->fetchAll();
} elseif ($sessionOrderIds) {
    $placeholders = implode(',', array_fill(0, count($sessionOrderIds), '?'));
    $ordersStmt = $pdo->prepare(
        "SELECT id, total_amount, discount_amount, coupon_code, payment_method, payment_status,
                order_status, created_at, address, delivery_area, delivery_pincode,
                delivery_date, delivery_slot
         FROM orders WHERE id IN ($placeholders) ORDER BY created_at DESC LIMIT 5"
    );
    $ordersStmt->execute($sessionOrderIds);
    $recentOrders = $ordersStmt->fetchAll();
}
$orderItemsByOrder = get_order_items_by_order_ids(
    $pdo,
    array_column($recentOrders, 'id')
);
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
        <p class="cart-drawer-order-meta">
          Placed <?= h(format_ist($recentOrder['created_at'], 'd M Y, h:i A')) ?>
          · <?= h($recentOrder['payment_method'] === 'upi_qr' ? 'UPI' : ($recentOrder['payment_method'] === 'cod' ? 'Cash on delivery' : ucfirst($recentOrder['payment_method']))) ?>
          · Payment <?= h(ucfirst(str_replace('_', ' ', $recentOrder['payment_status']))) ?>
        </p>
        <?php $orderItems = $orderItemsByOrder[(int)$recentOrder['id']] ?? []; ?>
        <?php if ($orderItems): ?>
          <div class="cart-drawer-order-items" aria-label="Items in order">
            <?php foreach ($orderItems as $orderItem): ?>
              <?php
                $quantity = rtrim(rtrim(number_format((float)$orderItem['quantity'], 3, '.', ''), '0'), '.');
                $itemUnit = $orderItem['variant_label'] ?: ($orderItem['unit'] ?? '');
              ?>
              <div class="cart-drawer-order-item">
                <span><?= h($orderItem['name']) ?> <small>× <?= h($quantity) ?><?= $itemUnit !== '' ? ' ' . h($itemUnit) : '' ?></small></span>
                <strong><?= SITE_CURRENCY ?><?= number_format((float)$orderItem['subtotal'], 2) ?></strong>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p class="cart-drawer-order-meta">Item details are not available for this order.</p>
        <?php endif; ?>
        <?php
          $itemsTotal = array_sum(array_map(
              static fn(array $item): float => (float)$item['subtotal'],
              $orderItems
          ));
          $discountAmount = (float)($recentOrder['discount_amount'] ?? 0);
          $deliveryAmount = $orderItems
              ? max(0, (float)$recentOrder['total_amount'] - $itemsTotal + $discountAmount)
              : null;
        ?>
        <div class="cart-drawer-order-bill">
          <?php if ($recentOrder['coupon_code']): ?>
            <div><span>Coupon · <?= h($recentOrder['coupon_code']) ?></span><strong>−<?= SITE_CURRENCY ?><?= number_format($discountAmount, 2) ?></strong></div>
          <?php elseif ($discountAmount > 0): ?>
            <div><span>Discount</span><strong>−<?= SITE_CURRENCY ?><?= number_format($discountAmount, 2) ?></strong></div>
          <?php endif; ?>
          <?php if ($deliveryAmount !== null): ?>
            <div><span>Delivery</span><strong><?= $deliveryAmount > 0 ? SITE_CURRENCY . number_format($deliveryAmount, 2) : 'FREE' ?></strong></div>
          <?php endif; ?>
          <div class="cart-drawer-order-total">
            <span><?= $recentOrder['payment_method'] === 'cod' ? 'Due on delivery' : ($recentOrder['payment_method'] === 'credit' ? 'Total billed' : ($recentOrder['payment_status'] === 'paid' ? 'Total paid' : 'Total to pay')) ?></span>
            <strong><?= SITE_CURRENCY ?><?= number_format((float)$recentOrder['total_amount'], 2) ?></strong>
          </div>
        </div>
        <?php if (!empty($recentOrder['delivery_area']) || !empty($recentOrder['delivery_date']) || !empty($recentOrder['address'])): ?>
          <p class="cart-drawer-order-delivery">
            <?php if (!empty($recentOrder['address'])): ?><?= h($recentOrder['address']) ?><?php endif; ?>
            <?php if (!empty($recentOrder['delivery_area'])): ?><?= !empty($recentOrder['address']) ? ' · ' : '' ?><?= h($recentOrder['delivery_area']) ?><?php endif; ?>
            <?php if (!empty($recentOrder['delivery_pincode'])): ?>, <?= h($recentOrder['delivery_pincode']) ?><?php endif; ?>
            <?php if (!empty($recentOrder['delivery_date'])): ?> · <?= h(date('d M Y', strtotime($recentOrder['delivery_date']))) ?><?php endif; ?>
            <?php if (!empty($recentOrder['delivery_slot'])): ?> · <?= h($recentOrder['delivery_slot']) ?><?php endif; ?>
          </p>
        <?php endif; ?>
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
