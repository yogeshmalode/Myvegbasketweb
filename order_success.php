<?php
require_once __DIR__ . '/config.php';
$page_title = 'Order Confirmed';

$orderId = (int)($_GET['order_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    redirect(BASE_URL . '/index.php');
}

$itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll();

$guestOrderAccess = $_SESSION['guest_order_access'] ?? [];
$customerCanTrackOrder = (
    is_customer_logged_in()
    && !empty($order['customer_id'])
    && (int)$order['customer_id'] === (int)$_SESSION['customer_id']
) || (
    is_array($guestOrderAccess)
    && in_array($orderId, array_map('intval', $guestOrderAccess), true)
);
if ($customerCanTrackOrder) {
    $orderLiveRefreshScope = 'single';
    $orderLiveRefreshVersion = get_order_refresh_version([$order]);
    $orderLiveRefreshOrderId = $orderId;
}

include __DIR__ . '/includes/header.php';
?>

<div class="container" style="padding:60px 24px; max-width:640px; text-align:center;">
  <div class="form-card">
    <?php if ($order['payment_method'] === 'credit'): ?>
      <div style="font-size:3rem;">🧾</div>
      <h2 style="margin:16px 0 8px;">Order placed on credit!</h2>
      <p style="color:#5B6656;">Thank you, <?= h($order['customer_name']) ?>. This order has been added to your account's running balance — no payment is due right now.</p>
    <?php elseif ($order['payment_status'] === 'awaiting_verification'): ?>
      <div style="font-size:3rem;">🕒</div>
      <h2 style="margin:16px 0 8px;">Order received!</h2>
      <p style="color:#5B6656;">Thank you, <?= h($order['customer_name']) ?>. We're verifying your UPI payment and will confirm your order shortly.</p>
    <?php else: ?>
      <div style="font-size:3rem;">✅</div>
      <h2 style="margin:16px 0 8px;">Order confirmed!</h2>
      <p style="color:#5B6656;">Thank you, <?= h($order['customer_name']) ?>. Your fresh vegetables are on the way.</p>
    <?php endif; ?>

    <div class="table-wrap" style="margin:24px 0; text-align:left;">
      <table>
        <thead><tr><th>Item</th><th>Qty</th><th>Subtotal</th></tr></thead>
        <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td><span class="order-product-image"><?= cart_item_image_html($pdo, ['id' => $item['vegetable_id'] ?? 0, 'name' => $item['name']]) ?></span><?= h($item['name']) ?></td>
              <td><?= (int)$item['quantity'] ?></td>
              <td><?= SITE_CURRENCY ?><?= number_format($item['subtotal'],2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="cart-total-row" style="justify-content:center; gap:10px;">
      <span><?= $order['payment_method'] === 'credit' ? 'Total billed:' : 'Total paid:' ?></span>
      <span><?= SITE_CURRENCY ?><?= number_format($order['total_amount'],2) ?></span>
    </div>
    <p style="color:#5B6656; font-size:0.85rem; margin-top:6px;">
      Order #<?= $order['id'] ?>
      <?php if (!empty($order['razorpay_payment_id'])): ?>
        &middot; Payment ID: <?= h($order['razorpay_payment_id']) ?>
      <?php endif; ?>
      &middot; Status:
      <?php if ($order['payment_method'] === 'credit'): ?>
        Billed on credit
      <?php elseif ($order['payment_status'] === 'awaiting_verification'): ?>
        Payment pending verification
      <?php else: ?>
        <?= h(ucfirst($order['payment_status'])) ?>
      <?php endif; ?>
    </p>

    <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap; margin-top:20px;">
      <a href="<?= BASE_URL ?>/track_order.php?order_id=<?= $order['id'] ?>" class="btn" style="background:#fff; border:1px solid #E4E9DD;">📍 Track your order</a>
      <a href="<?= BASE_URL ?>/index.php" class="btn btn-primary">Continue shopping</a>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
