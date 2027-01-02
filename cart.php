<?php
require_once __DIR__ . '/config.php';
$page_title = 'My Cart';
reconcile_cart_stock($pdo);
$subtotal = cart_total();
$cart = $_SESSION['cart'] ?? [];
$recentOrders = [];
if (is_customer_logged_in()) {
    $recentOrdersStmt = $pdo->prepare(
        "SELECT id, total_amount, discount_amount, coupon_code, payment_method, payment_status,
                order_status, created_at, address, delivery_area, delivery_pincode,
                delivery_date, delivery_slot
         FROM orders WHERE customer_id = ? ORDER BY created_at DESC LIMIT 10"
    );
    $recentOrdersStmt->execute([(int)$_SESSION['customer_id']]);
    $recentOrders = $recentOrdersStmt->fetchAll();
} else {
    $guestOrderIds = $_SESSION['guest_order_access'] ?? [];
    if (is_array($guestOrderIds)) {
        $guestOrderIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $guestOrderIds)))), -20);
        if ($guestOrderIds) {
            $placeholders = implode(',', array_fill(0, count($guestOrderIds), '?'));
            $guestOrdersStmt = $pdo->prepare(
                "SELECT id, total_amount, discount_amount, coupon_code, payment_method, payment_status,
                        order_status, created_at, address, delivery_area, delivery_pincode,
                        delivery_date, delivery_slot
                 FROM orders WHERE id IN ($placeholders) ORDER BY created_at DESC"
            );
            $guestOrdersStmt->execute($guestOrderIds);
            $recentOrders = $guestOrdersStmt->fetchAll();
        }
    }
}
$orderItemsByOrder = get_order_items_by_order_ids(
    $pdo,
    array_column($recentOrders, 'id')
);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$offerTotals = get_cart_offer_totals($pdo, $subtotal);
$deliveryCharge = $offerTotals['delivery_charge'];
$grandTotal = $offerTotals['total'];
$freeDeliveryRemaining = $deliveryCharge === 0 ? 0 : max(0, DELIVERY_FREE_THRESHOLD - $subtotal);

include __DIR__ . '/includes/header.php';
?>

<style>
  .cart-page{max-width:1120px;padding-top:34px;padding-bottom:60px}
  .cart-page-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:20px}
  .cart-page-heading h1{margin:0;color:#173f2d;font-size:clamp(1.7rem,4vw,2.25rem)}
  .cart-page-heading p{margin:5px 0 0;color:#68756b}
  .cart-continue-link{color:#2c7040;font-weight:750;text-decoration:none}
  .cart-continue-link:hover{text-decoration:underline}
  .cart-layout{display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:22px;align-items:start}
  .cart-lines{display:grid;gap:11px}
  .cart-line{display:grid;grid-template-columns:52px minmax(0,1fr) auto;gap:14px;align-items:center;padding:16px;border:1px solid #e3ebe1;border-radius:16px;background:#fff;box-shadow:0 6px 20px rgba(31,77,54,.045);transition:transform .18s ease,border-color .18s ease}
  .cart-line:hover{transform:translateY(-1px);border-color:#c5d9bf}
  .cart-line-image{display:grid;place-items:center;width:52px;height:52px;overflow:hidden;border:1px solid #e3ebe1;border-radius:14px;background:#fff}
  .cart-line-image img{width:100%!important;height:100%!important;padding:4px!important;object-fit:contain!important}
  .cart-line-name{display:block;color:#23352a;font-weight:800}
  .cart-line-meta{display:block;margin-top:4px;color:#6b766e;font-size:.82rem}
  .cart-line-controls{display:flex;align-items:center;gap:9px;margin-top:10px}
  .cart-qty-control{display:flex;align-items:center;gap:4px;padding:3px;border:1px solid #e0e8dc;border-radius:10px;background:#fafcf9}
  .cart-qty-step{width:30px;height:30px;border:0;border-radius:7px;background:#edf5e9;color:#245a39;font-size:1rem;font-weight:800;cursor:pointer}
  .cart-qty-step:hover{background:#dcebd6}
  .cart-qty-input{width:38px;border:0;background:transparent;text-align:center;font:inherit;font-weight:750;appearance:textfield}
  .cart-qty-input::-webkit-inner-spin-button,.cart-qty-input::-webkit-outer-spin-button{appearance:none;margin:0}
  .cart-remove{border:0;background:transparent;color:#a33e36;font:inherit;font-size:.8rem;font-weight:700;cursor:pointer}
  .cart-remove:hover{text-decoration:underline}
  .cart-line-total{text-align:right}
  .cart-line-total strong{display:block;color:#1f4d36;font-size:1rem;font-variant-numeric:tabular-nums}
  .cart-summary{position:sticky;top:125px;padding:22px;border:1px solid #dfe9da;border-radius:18px;background:linear-gradient(155deg,#fff,#f8fcf6);box-shadow:0 12px 30px rgba(31,77,54,.09)}
  .cart-summary h2{margin:0 0 17px;color:#1f4d36;font-size:1.15rem}
  .cart-summary-row{display:flex;justify-content:space-between;gap:12px;margin:12px 0;color:#58665b;font-size:.91rem}
  .cart-summary-row strong{color:#293a2d}
  .cart-delivery-progress{height:8px;overflow:hidden;margin:13px 0 6px;border-radius:999px;background:#e8efe5}
  .cart-delivery-progress span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#61ab66,#93c67b)}
  .cart-free-delivery-note{margin:0;color:#52705a;font-size:.78rem;line-height:1.45}
  .cart-summary-total{padding-top:14px;margin-top:14px;border-top:1px solid #e1e9de;font-size:1.02rem}
  .cart-summary-total strong{color:#1f4d36;font-size:1.3rem}
  .cart-summary .btn{min-height:47px;border-radius:11px}
  .cart-login-note{margin:13px 0 0;padding:11px;border-radius:11px;background:#eff6ec;color:#506553;font-size:.8rem;line-height:1.45;text-align:center}
  .cart-login-note a{color:#24623a;font-weight:750}
  .cart-flash{display:flex;align-items:center;gap:12px;margin-bottom:17px;padding:15px 17px;border:1px solid #cde2c4;border-radius:14px;background:#f2faee;color:#285b37}
  .cart-flash-icon{display:grid;place-items:center;flex:0 0 36px;height:36px;border-radius:50%;background:#dff0d8;font-size:1.15rem}
  .cart-update-message{margin:0 0 12px}
  .cart-empty{padding:42px 20px;border:1px dashed #c9dbc2;border-radius:20px;background:#fbfdf9;text-align:center}
  .cart-empty-icon{font-size:3rem}
  .cart-recent-orders{margin-top:24px;padding:20px;border:1px solid #dfe9da;border-radius:18px;background:#fff;box-shadow:0 8px 24px rgba(31,77,54,.05)}
  .cart-recent-orders h2{margin:0;color:#1f4d36;font-size:1.12rem}
  .cart-recent-orders-intro{margin:5px 0 14px;color:#68756b;font-size:.84rem}
  .cart-recent-order-list{display:grid;gap:9px}
  .cart-recent-order{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px;border:1px solid #e3ebe1;border-radius:13px;background:#fbfdf9}
  .cart-recent-order-info{display:grid;gap:5px;min-width:0}
  .cart-recent-order-id{color:#1f4d36;font-size:.95rem;font-weight:900}
  .cart-recent-order-meta{color:#657267;font-size:.8rem}
  .cart-recent-order-status{color:#405a47;font-size:.78rem;font-weight:700}
  .cart-recent-order-items{display:grid;gap:6px;margin-top:8px;padding:10px;border-radius:10px;background:#fff}
  .cart-recent-order-item{display:flex;justify-content:space-between;gap:12px;color:#405047;font-size:.8rem}
  .cart-recent-order-item>span{min-width:0}
  .cart-recent-order-item small{color:#697466}
  .cart-recent-order-bill{display:grid;gap:5px;margin-top:8px;font-size:.78rem}
  .cart-recent-order-bill>div{display:flex;justify-content:space-between;gap:12px;color:#657267}
  .cart-recent-order-bill .cart-recent-order-total{padding-top:7px;border-top:1px solid #e3ebe1;color:#1f4d36;font-size:.9rem;font-weight:900}
  .cart-recent-order-delivery{margin:8px 0 0;color:#68756b;font-size:.78rem;line-height:1.45}
  .cart-recent-order-actions{display:flex;flex:0 0 auto;gap:8px;flex-wrap:wrap}
  .cart-recent-order-actions a{display:inline-flex;min-height:42px;align-items:center;justify-content:center;padding:9px 13px;border:1px solid #237a45;border-radius:10px;background:#237a45;color:#fff;text-decoration:none;font-size:.82rem;font-weight:800}
  .cart-recent-order-actions a:hover{background:#1b6338}
  .cart-recent-order-actions .cart-reorder-link{border-color:#dce8d5;background:#fff;color:#1f4d36}
  .cart-recent-order-actions .cart-reorder-link:hover{background:#f2f8ef}
  @media(max-width:520px){.cart-recent-orders{padding:15px}.cart-recent-order{align-items:flex-start;flex-direction:column}.cart-recent-order-actions{width:100%}.cart-recent-order-actions a{flex:1}}
  @media(max-width:820px){.cart-layout{grid-template-columns:1fr}.cart-summary{position:static}.cart-summary{order:-1}}
  @media(max-width:520px){.cart-page{padding-top:22px;padding-bottom:35px}.cart-line{grid-template-columns:44px minmax(0,1fr);gap:10px;padding:12px}.cart-line-image{width:44px;height:44px}.cart-line-total{grid-column:2;display:flex;align-items:center;justify-content:space-between;text-align:left}.cart-line-total:before{content:'Item total';color:#6b766e;font-size:.78rem}.cart-line-controls{gap:7px}.cart-summary{padding:17px}.cart-summary{order:initial}}
  @media(prefers-reduced-motion:reduce){.cart-line{transition:none}}
</style>

<main class="container cart-page">
  <div class="cart-page-heading">
    <div>
      <h1>Your basket <span aria-hidden="true">🧺</span></h1>
      <p><?= count($cart) ?> product<?= count($cart) === 1 ? '' : 's' ?> ready for you</p>
    </div>
    <a class="cart-continue-link" href="<?= BASE_URL ?>/index.php">← Continue shopping</a>
  </div>

  <?php if ($flash): ?>
    <div class="cart-flash" role="status">
      <span class="cart-flash-icon" aria-hidden="true"><?= ($flash['type'] ?? '') === 'success' ? '✓' : '!' ?></span>
      <strong><?= h($flash['message']) ?></strong>
    </div>
  <?php endif; ?>

  <?php if (empty($cart)): ?>
    <div class="cart-empty">
      <div class="cart-empty-icon" aria-hidden="true">🥕</div>
      <h2>Your basket is waiting for something fresh</h2>
      <p style="color:#68756b;margin:0 0 20px;">Browse today’s vegetables and add your favourites.</p>
      <a href="<?= BASE_URL ?>/index.php" class="btn btn-primary">Explore vegetables <span aria-hidden="true">→</span></a>
    </div>
  <?php else: ?>
    <p class="cart-update-message alert alert-error" id="cartUpdateMessage" role="alert" hidden></p>
    <div class="cart-layout">
      <div class="cart-lines" id="cartPageBody">
        <?php foreach ($cart as $item): ?>
          <?php $key = $item['key'] ?? $item['id']; ?>
          <article class="cart-line" data-id="<?= h($key) ?>">
            <span class="cart-line-image"><?= cart_item_image_html($pdo, $item) ?></span>
            <div class="cart-line-info">
              <strong class="cart-line-name"><?= h($item['name']) ?></strong>
              <span class="cart-line-meta"><?= SITE_CURRENCY ?><?= number_format($item['price'], 2) ?> / <?= h($item['unit']) ?></span>
              <div class="cart-line-controls">
                <span class="cart-qty-control" aria-label="Quantity of <?= h($item['name']) ?>">
                  <button type="button" class="cart-qty-step" data-qty-step="-1" aria-label="Decrease quantity">−</button>
                  <input type="number" class="cart-qty-input page-qty-input" data-id="<?= h($key) ?>" value="<?= (int)$item['qty'] ?>" min="1" aria-label="Quantity">
                  <button type="button" class="cart-qty-step" data-qty-step="1" aria-label="Increase quantity">+</button>
                </span>
                <button type="button" class="cart-remove page-remove-link" data-id="<?= h($key) ?>">Remove</button>
              </div>
            </div>
            <div class="cart-line-total">
              <strong><?= SITE_CURRENCY ?><?= number_format($item['price'] * $item['qty'], 2) ?></strong>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <aside class="cart-summary" aria-label="Order summary">
        <h2>Order summary</h2>
        <div class="cart-summary-row"><span>Product subtotal</span><strong><?= SITE_CURRENCY ?><?= number_format($subtotal, 2) ?></strong></div>
        <?php if ($offerTotals['discount'] > 0): ?>
          <div class="cart-summary-row" style="color:#1f4d36;">
            <span><?= $offerTotals['coupon'] ? 'Coupon discount' : 'Automatic discount' ?></span>
            <strong>−<?= SITE_CURRENCY ?><?= number_format($offerTotals['discount'], 2) ?></strong>
          </div>
        <?php endif; ?>
        <div class="cart-summary-row">
          <span>Delivery <a href="#" id="deliveryInfoLink" aria-label="More about delivery charges" style="color:#3f8b52;text-decoration:none;">ⓘ</a></span>
          <strong><?= $deliveryCharge > 0 ? SITE_CURRENCY . number_format($deliveryCharge, 2) : 'FREE' ?></strong>
        </div>
        <div class="cart-delivery-progress" aria-hidden="true"><span style="width:<?= min(100, DELIVERY_FREE_THRESHOLD > 0 ? ($subtotal / DELIVERY_FREE_THRESHOLD) * 100 : 100) ?>%"></span></div>
        <p class="cart-free-delivery-note"><?= $freeDeliveryRemaining > 0 ? SITE_CURRENCY . number_format($freeDeliveryRemaining, 2) . ' अजून add करा, delivery free! / Add ' . SITE_CURRENCY . number_format($freeDeliveryRemaining, 2) . ' more for free delivery.' : 'तुमची delivery free झाली! / You’ve unlocked free delivery!' ?></p>
        <div class="cart-summary-row cart-summary-total"><span>Total</span><strong><?= SITE_CURRENCY ?><?= number_format($grandTotal, 2) ?></strong></div>
        <a href="<?= BASE_URL ?>/checkout.php" class="btn btn-primary btn-block">Continue to checkout <span aria-hidden="true">→</span></a>
        <a href="<?= h(cart_whatsapp_url()) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-block" style="margin-top:9px;background:#25D366;color:#fff;">Order via WhatsApp</a>
        <?php if (!is_customer_logged_in()): ?>
          <p class="cart-login-note">Want to track orders and reorder easily? <a href="<?= BASE_URL ?>/login_email_otp.php?redirect=cart.php">Sign in</a> or continue as guest at checkout.</p>
        <?php endif; ?>
      </aside>
    </div>

    <!-- Delivery charge info popup -->
    <div id="deliveryModalOverlay" style="display:none; position:fixed; inset:0; background:rgba(20,30,20,0.55); z-index:999; align-items:center; justify-content:center;">
      <div style="background:#fff; border-radius:18px; padding:26px 28px; max-width:340px; width:90%; box-shadow:0 20px 50px rgba(0,0,0,0.3);">
        <h3 style="margin:0 0 14px;">Delivery charge</h3>
        <p style="margin:0 0 10px; color:#26301F;"><?= SITE_CURRENCY ?><?= number_format(DELIVERY_CHARGE,2) ?> for orders below <?= SITE_CURRENCY ?><?= number_format(DELIVERY_FREE_THRESHOLD,2) ?></p>
        <p style="margin:0 0 16px; color:#26301F;"><?= SITE_CURRENCY ?>0 for orders <?= SITE_CURRENCY ?><?= number_format(DELIVERY_FREE_THRESHOLD,2) ?> and above</p>
        <div style="border-top:1px solid #E4E9DD; padding-top:14px; text-align:center;">
          <a href="#" id="deliveryModalClose" style="color:#3F8B52; font-weight:700; text-decoration:none;">Sounds good</a>
        </div>
      </div>
    </div>
  <?php endif; ?>
  <?php if ($recentOrders): ?>
    <section class="cart-recent-orders" aria-labelledby="recentOrdersTitle">
      <h2 id="recentOrdersTitle">Your recent orders</h2>
      <p class="cart-recent-orders-intro"><?= is_customer_logged_in() ? 'Track or reorder from your recent purchases.' : 'Track guest orders placed on this browser without signing in.' ?></p>
      <div class="cart-recent-order-list">
        <?php foreach ($recentOrders as $recentOrder): ?>
          <article class="cart-recent-order">
            <div class="cart-recent-order-info">
              <strong class="cart-recent-order-id">Order #<?= (int)$recentOrder['id'] ?></strong>
              <span class="cart-recent-order-meta">Placed <?= h(format_ist($recentOrder['created_at'], 'd M Y, h:i A')) ?> · <?= h($recentOrder['payment_method'] === 'upi_qr' ? 'UPI' : ($recentOrder['payment_method'] === 'cod' ? 'Cash on delivery' : ucfirst($recentOrder['payment_method']))) ?></span>
              <span class="cart-recent-order-status"><?= h(ucfirst(str_replace('_', ' ', normalize_order_status($recentOrder['order_status'])))) ?> · Payment <?= h(ucfirst(str_replace('_', ' ', $recentOrder['payment_status']))) ?></span>
            </div>
            <?php $orderItems = $orderItemsByOrder[(int)$recentOrder['id']] ?? []; ?>
            <?php if ($orderItems): ?>
              <div class="cart-recent-order-items" aria-label="Items in order">
                <?php foreach ($orderItems as $orderItem): ?>
                  <?php
                    $quantity = rtrim(rtrim(number_format((float)$orderItem['quantity'], 3, '.', ''), '0'), '.');
                    $itemUnit = $orderItem['variant_label'] ?: ($orderItem['unit'] ?? '');
                  ?>
                  <div class="cart-recent-order-item">
                    <span><?= h($orderItem['name']) ?> <small>× <?= h($quantity) ?><?= $itemUnit !== '' ? ' ' . h($itemUnit) : '' ?></small></span>
                    <strong><?= SITE_CURRENCY ?><?= number_format((float)$orderItem['subtotal'], 2) ?></strong>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <p class="cart-recent-order-meta">Item details are not available for this order.</p>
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
            <div class="cart-recent-order-bill">
              <?php if ($recentOrder['coupon_code']): ?>
                <div><span>Coupon · <?= h($recentOrder['coupon_code']) ?></span><strong>−<?= SITE_CURRENCY ?><?= number_format($discountAmount, 2) ?></strong></div>
              <?php elseif ($discountAmount > 0): ?>
                <div><span>Discount</span><strong>−<?= SITE_CURRENCY ?><?= number_format($discountAmount, 2) ?></strong></div>
              <?php endif; ?>
              <?php if ($deliveryAmount !== null): ?>
                <div><span>Delivery</span><strong><?= $deliveryAmount > 0 ? SITE_CURRENCY . number_format($deliveryAmount, 2) : 'FREE' ?></strong></div>
              <?php endif; ?>
              <div class="cart-recent-order-total">
                <span><?= $recentOrder['payment_method'] === 'cod' ? 'Due on delivery' : ($recentOrder['payment_method'] === 'credit' ? 'Total billed' : ($recentOrder['payment_status'] === 'paid' ? 'Total paid' : 'Total to pay')) ?></span>
                <strong><?= SITE_CURRENCY ?><?= number_format((float)$recentOrder['total_amount'], 2) ?></strong>
              </div>
            </div>
            <?php if (!empty($recentOrder['delivery_area']) || !empty($recentOrder['delivery_date']) || !empty($recentOrder['address'])): ?>
              <p class="cart-recent-order-delivery">
                <?php if (!empty($recentOrder['address'])): ?><?= h($recentOrder['address']) ?><?php endif; ?>
                <?php if (!empty($recentOrder['delivery_area'])): ?><?= !empty($recentOrder['address']) ? ' · ' : '' ?><?= h($recentOrder['delivery_area']) ?><?php endif; ?>
                <?php if (!empty($recentOrder['delivery_pincode'])): ?>, <?= h($recentOrder['delivery_pincode']) ?><?php endif; ?>
                <?php if (!empty($recentOrder['delivery_date'])): ?> · <?= h(date('d M Y', strtotime($recentOrder['delivery_date']))) ?><?php endif; ?>
                <?php if (!empty($recentOrder['delivery_slot'])): ?> · <?= h($recentOrder['delivery_slot']) ?><?php endif; ?>
              </p>
            <?php endif; ?>
            <div class="cart-recent-order-actions">
              <a href="<?= BASE_URL ?>/track_order.php?order_id=<?= (int)$recentOrder['id'] ?>">📍 Track</a>
              <?php if (is_customer_logged_in()): ?>
                <a class="cart-reorder-link" href="<?= BASE_URL ?>/reorder.php?order_id=<?= (int)$recentOrder['id'] ?>">Order again</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</main>

<script>
const cartPageBody = document.getElementById('cartPageBody');
const cartUpdateMessage = document.getElementById('cartUpdateMessage');

function updateCartItem(url, values) {
  const body = new URLSearchParams(values);
  fetch(window.__VEGBASKET_BASE__ + url, {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: body.toString()
  })
    .then(function (response) {
      if (!response.ok) throw new Error('Cart update failed. Please try again.');
      return response.json();
    })
    .then(function (result) {
      if (!result.success) throw new Error(result.message || 'Cart update failed. Please try again.');
      location.reload();
    })
    .catch(function (error) {
      cartUpdateMessage.textContent = error.message;
      cartUpdateMessage.hidden = false;
    });
}

cartPageBody?.addEventListener('change', function (event) {
  if (event.target.matches('.page-qty-input')) {
    const quantity = Math.max(1, parseInt(event.target.value, 10) || 1);
    event.target.value = quantity;
    updateCartItem('/ajax/update_cart.php', {id: event.target.dataset.id, qty: quantity});
  }
});

cartPageBody?.addEventListener('click', function (event) {
  const removeButton = event.target.closest('.page-remove-link');
  if (removeButton) {
    updateCartItem('/ajax/remove_from_cart.php', {id: removeButton.dataset.id});
    return;
  }

  const stepButton = event.target.closest('.cart-qty-step');
  if (stepButton) {
    const quantityInput = stepButton.closest('.cart-qty-control').querySelector('.page-qty-input');
    quantityInput.value = Math.max(1, (parseInt(quantityInput.value, 10) || 1) + Number(stepButton.dataset.qtyStep));
    updateCartItem('/ajax/update_cart.php', {id: quantityInput.dataset.id, qty: quantityInput.value});
  }
});

const deliveryOverlay = document.getElementById('deliveryModalOverlay');
if (deliveryOverlay) {
  const closeModal = function () { deliveryOverlay.style.display = 'none'; };
  document.getElementById('deliveryInfoLink')?.addEventListener('click', function (event) {
    event.preventDefault();
    deliveryOverlay.style.display = 'flex';
  });
  document.getElementById('deliveryModalClose')?.addEventListener('click', function (event) {
    event.preventDefault();
    closeModal();
  });
  deliveryOverlay.addEventListener('click', function (event) {
    if (event.target === deliveryOverlay) closeModal();
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') closeModal();
  });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
