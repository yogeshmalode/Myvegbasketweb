<footer class="site-footer">
  <div class="container footer-inner">
    <div>
      <img src="<?= BASE_URL ?>/assets/images/logo-horizontal-white.png" alt="MyVegBasket" style="height:34px; width:auto; margin-bottom:10px;">
      <p style="color:#F0FDF4; max-width:320px;">Fresh vegetables sourced from local farms, delivered to your doorstep the same day.</p>
    </div>
    <div>
      <h4 style="color:#fff; font-size:1rem;">Shop</h4>
      <p><a href="<?= BASE_URL ?>/index.php" style="color:#F0FDF4;">All vegetables</a></p>
      <p><a href="<?= BASE_URL ?>/cart.php" style="color:#F0FDF4;">My cart</a></p>
    </div>
    <div>
      <h4 style="color:#fff; font-size:1rem;">Information</h4>
      <p><a href="<?= BASE_URL ?>/about.php" style="color:#F0FDF4;">About Us</a></p>
      <p><a href="<?= BASE_URL ?>/faq.php" style="color:#F0FDF4;">FAQ</a></p>
      <p><a href="<?= BASE_URL ?>/privacy-policy.php" style="color:#F0FDF4;">Privacy Policy</a></p>
      <p><a href="<?= BASE_URL ?>/terms.php" style="color:#F0FDF4;">Terms</a></p>
      <p><a href="<?= BASE_URL ?>/refund-return-policy.php" style="color:#F0FDF4;">Refund &amp; Return</a></p>
    </div>
    <div>
      <h4 style="color:#fff; font-size:1rem;">Contact</h4>
      <p style="color:#F0FDF4;"><a href="mailto:myvegbasketcare@gmail.com" style="color:#F0FDF4;">myvegbasketcare@gmail.com</a></p>
      <p style="color:#F0FDF4;"><a href="tel:+917972381861" style="color:#F0FDF4;">+91 79723 81861</a></p>
    </div>
  </div>
  <div class="footer-bottom">
    <small>&copy; <?= date('Y') ?> MyVegBasket.</small>
    <a href="<?= BASE_URL ?>/employee_login.php" class="footer-team-portal" aria-label="Team Portal" title="Team Portal">
      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <path d="M12 3 19 6v5c0 4.7-2.9 8.3-7 10-4.1-1.7-7-5.3-7-10V6l7-3Z"></path>
        <path d="M9.5 11V9.5a2.5 2.5 0 0 1 5 0V11"></path>
        <rect x="8.5" y="11" width="7" height="5" rx="1"></rect>
      </svg>
      <span class="visually-hidden">Team Portal</span>
    </a>
  </div>
</footer>

<?php include __DIR__ . '/../ai-widget.php'; ?>

<a href="https://wa.me/<?= WHATSAPP_NUMBER ?>?text=<?= rawurlencode('Hello, I need help with my order.') ?>"
   target="_blank" rel="noopener noreferrer" title="Chat with us on WhatsApp"
   style="position:fixed; width:56px; height:56px; bottom:22px; right:22px; background-color:#78B82F; color:#232F3E; border-radius:50%; display:flex; align-items:center; justify-content:center; box-shadow:2px 2px 10px rgba(35,47,62,0.3); z-index:1000; text-decoration:none; font-size:28px;">
  💬
</a>

<?php if (isset($orderLiveRefreshScope, $orderLiveRefreshVersion)): ?>
<div id="orderLiveRefresh" hidden
     data-scope="<?= h($orderLiveRefreshScope) ?>"
     data-version="<?= h($orderLiveRefreshVersion) ?>"
     <?= isset($orderLiveRefreshPage) ? 'data-page="' . h($orderLiveRefreshPage) . '"' : '' ?>
     <?= isset($orderLiveRefreshOrderId) ? 'data-order-id="' . (int)$orderLiveRefreshOrderId . '"' : '' ?>></div>
<script src="<?= BASE_URL ?>/assets/js/order-live-refresh.js?v=<?= (int)filemtime(__DIR__ . '/../assets/js/order-live-refresh.js') ?>"></script>
<?php endif; ?>
<script src="<?= BASE_URL ?>/assets/js/script.js?v=<?= (int)filemtime(__DIR__ . '/../assets/js/script.js') ?>"></script>
</body>
</html>
