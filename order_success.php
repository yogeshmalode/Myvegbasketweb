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

<style>
  .order-success-page{max-width:680px;padding:clamp(28px,6vw,60px) 18px;text-align:center}
  .order-success-card{padding:clamp(22px,5vw,36px);border:1px solid #E1EBDD;border-radius:20px;overflow:hidden}
  .order-success-badge{position:relative;display:flex;width:146px;height:146px;flex-direction:column;align-items:center;justify-content:center;gap:3px;margin:0 auto 22px;border-radius:50%;background:radial-gradient(circle at 34% 25%,#72C982 0%,#2F9950 48%,#1F6D3C 100%);color:#fff;box-shadow:0 12px 28px rgba(31,109,60,.22);animation:orderSuccessPop .65s cubic-bezier(.2,.8,.2,1) both}
  .order-success-badge::before{position:absolute;inset:-9px;border:2px solid rgba(47,153,80,.28);border-radius:50%;content:"";animation:orderSuccessRing .8s ease-out both}
  .order-success-check{width:48px;height:48px;overflow:visible}
  .order-success-check path{fill:none;stroke:#fff;stroke-width:5;stroke-linecap:round;stroke-linejoin:round;stroke-dasharray:48;stroke-dashoffset:48;animation:orderSuccessCheck .45s .38s ease-out forwards}
  .order-success-label{font-size:.78rem;font-weight:900;letter-spacing:.16em;line-height:1;animation:orderSuccessLabel .35s .45s ease-out both}
  .order-success-reference{display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;margin:20px auto 0;padding:13px 16px;border:1px solid #DCE8D5;border-radius:14px;background:#F7FAF4}
  .order-success-reference-label{color:#697466;font-size:.7rem;font-weight:800;letter-spacing:.09em;text-transform:uppercase}
  .order-success-number{padding:5px 11px;border-radius:9px;background:#1F4D36;color:#fff;font-size:1.1rem;font-weight:900;letter-spacing:.04em}
  .order-success-placed{color:#237A45;font-size:.76rem;font-weight:800}
  .order-success-actions{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:10px;margin-top:20px}
  .order-success-actions .btn{min-height:50px;justify-content:center;padding:11px 15px;border-radius:12px;font-weight:800;text-decoration:none}
  .order-success-track{background:#237A45!important;color:#fff!important;box-shadow:0 6px 16px rgba(35,122,69,.18)}
  .order-success-track:hover{background:#1B6338!important}
  .order-success-continue{border:1px solid #78B82F;background:#78B82F!important;color:#1F4D36!important;box-shadow:0 6px 16px rgba(120,184,47,.2)}
  .order-success-continue:hover{background:#69A829!important}
  @media(max-width:520px){.order-success-actions{grid-template-columns:1fr}}
  @keyframes orderSuccessPop{0%{opacity:0;transform:scale(.35) rotate(-12deg)}68%{opacity:1;transform:scale(1.08) rotate(3deg)}100%{transform:scale(1) rotate(0)}}
  @keyframes orderSuccessRing{0%{opacity:0;transform:scale(.72)}55%{opacity:1}100%{opacity:.55;transform:scale(1)}}
  @keyframes orderSuccessCheck{to{stroke-dashoffset:0}}
  @keyframes orderSuccessLabel{from{opacity:0;transform:translateY(5px)}to{opacity:1;transform:translateY(0)}}
  @media(prefers-reduced-motion:reduce){.order-success-badge,.order-success-badge::before,.order-success-check path,.order-success-label{animation:none}.order-success-check path{stroke-dashoffset:0}}
</style>

<div class="container order-success-page">
  <div class="form-card order-success-card">
    <div class="order-success-badge" role="img" aria-label="Order placed">
      <svg class="order-success-check" viewBox="0 0 48 48" aria-hidden="true">
        <path d="M10 25.5 20 35 38 14"></path>
      </svg>
      <span class="order-success-label">PLACED</span>
    </div>
    <?php if ($order['payment_method'] === 'credit'): ?>
      <h2 style="margin:16px 0 8px;">Order placed on credit!</h2>
      <p style="color:#5B6656;">Thank you, <?= h($order['customer_name']) ?>. This order has been added to your account's running balance — no payment is due right now.</p>
    <?php elseif ($order['payment_method'] === 'cod'): ?>
      <h2 style="margin:16px 0 8px;">Order placed with Cash on Delivery!</h2>
      <p style="color:#5B6656;">Thank you, <?= h($order['customer_name']) ?>. Please pay <?= SITE_CURRENCY ?><?= number_format($order['total_amount'],2) ?> in cash when your order is delivered.</p>
    <?php elseif ($order['payment_status'] === 'awaiting_verification'): ?>
      <h2 style="margin:16px 0 8px;">Order received!</h2>
      <p style="color:#5B6656;">Thank you, <?= h($order['customer_name']) ?>. We're verifying your UPI payment and will confirm your order shortly.</p>
    <?php else: ?>
      <h2 style="margin:16px 0 8px;">Order confirmed!</h2>
      <p style="color:#5B6656;">Thank you, <?= h($order['customer_name']) ?>. Your fresh vegetables are on the way.</p>
    <?php endif; ?>

    <div class="order-success-reference" aria-label="Order number">
      <span class="order-success-reference-label">Order number</span>
      <strong class="order-success-number">#<?= (int)$order['id'] ?></strong>
      <span class="order-success-placed">✓ Placed</span>
    </div>

    <div class="order-success-actions">
      <a href="<?= BASE_URL ?>/track_order.php?order_id=<?= (int)$order['id'] ?>" class="btn order-success-track" aria-label="Track order #<?= (int)$order['id'] ?>">📍 Track order #<?= (int)$order['id'] ?></a>
      <a href="<?= BASE_URL ?>/index.php" class="btn order-success-continue">Continue shopping</a>
    </div>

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
      <span><?= $order['payment_method'] === 'credit' ? 'Total billed:' : ($order['payment_method'] === 'cod' ? 'Total due on delivery:' : 'Total paid:') ?></span>
      <span><?= SITE_CURRENCY ?><?= number_format($order['total_amount'],2) ?></span>
    </div>
    <p style="color:#5B6656; font-size:0.85rem; margin-top:6px;">
      <?php if (!empty($order['razorpay_payment_id'])): ?>
        &middot; Payment ID: <?= h($order['razorpay_payment_id']) ?>
      <?php endif; ?>
      &middot; Status:
      <?php if ($order['payment_method'] === 'credit'): ?>
        Billed on credit
      <?php elseif ($order['payment_method'] === 'cod'): ?>
        Cash due on delivery
      <?php elseif ($order['payment_status'] === 'awaiting_verification'): ?>
        Payment pending verification
      <?php else: ?>
        <?= h(ucfirst($order['payment_status'])) ?>
      <?php endif; ?>
    </p>

  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
