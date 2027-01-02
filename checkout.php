<?php
require_once __DIR__ . '/config.php';
$page_title = 'Checkout';
reconcile_cart_stock($pdo);
if (empty($_SESSION['cart'])) {
    redirect(BASE_URL . '/cart.php');
}

$subtotal = cart_total();
$cart = $_SESSION['cart'] ?? [];
$offerTotals = get_cart_offer_totals($pdo, $subtotal);
$automaticOfferSavings = $offerTotals['automatic_savings'];
$appliedCoupon = $offerTotals['coupon']['offer'] ?? null;
$discountAmount = $offerTotals['discount'];
$deliveryCharge = $offerTotals['delivery_charge'];
if (!empty($_SESSION['applied_coupon_code']) && !$offerTotals['coupon']) {
    unset($_SESSION['applied_coupon_code']);
}

$total = $subtotal - $discountAmount + $deliveryCharge;
$checkoutOffers = array_values(array_filter(get_active_offers($pdo), function ($offer) {
    return !empty($offer['coupon_code']);
}));
$checkoutOfferChecks = [];
foreach ($checkoutOffers as $offer) {
    $checkoutOfferChecks[strtoupper(trim($offer['coupon_code']))] = validate_coupon(
        $pdo,
        $offer['coupon_code'],
        $subtotal
    );
}
$customer = current_customer();
$customerType = $customer['customer_type'] ?? 'retail';
$creditAvailable = 0;
if ($customer && in_array($customerType, ['hotel', 'shop'], true) && (float)$customer['credit_limit'] > 0) {
    $creditAvailable = max(0, (float)$customer['credit_limit'] - get_customer_balance($pdo, $customer['id']));
}
include __DIR__ . '/includes/header.php';
?>

<style>
  #detailsStep{padding:0;border:0;background:transparent;box-shadow:none}
  #checkoutAlert:empty{display:none}
  .checkout-automatic-offer{display:grid;gap:4px;margin:10px 0;padding:10px 12px;border:1px solid #cfe3d2;border-radius:10px;background:#f3faf3;color:#1f4d36;font-size:.82rem}
  .checkout-automatic-offer>span{color:#526457}
  .checkout-page{max-width:1120px;padding-top:36px;padding-bottom:56px}
  .checkout-heading{margin:0 0 20px}
  .checkout-heading h2{margin-bottom:4px}
  .checkout-heading p{margin:0;color:#5B6656}
  .checkout-layout{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(300px,.8fr);gap:22px;align-items:start}
  .checkout-details,.checkout-summary{background:#fff;border:1px solid #E4E9DD;border-radius:16px;padding:24px;box-shadow:0 8px 26px rgba(31,77,54,.06)}
  .checkout-summary{position:sticky;top:18px}
  .checkout-title{display:flex;align-items:center;gap:10px;margin:0 0 18px;font-size:1.08rem}
  .checkout-step{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:#EAF3E6;color:#1F4D36;font-size:.85rem;font-weight:800}
  .checkout-contact,.checkout-schedule{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 14px}
  .checkout-page .form-group{margin-bottom:14px}
  .checkout-page .form-group label{margin-bottom:5px}
  .checkout-page .form-group input,.checkout-page .form-group textarea,.checkout-page .form-group select{min-height:44px}
  .checkout-page textarea{resize:vertical}
  .checkout-summary h3{margin:0 0 12px;font-size:1.12rem}
  .checkout-items{list-style:none;padding:0;margin:0 0 14px}
  .checkout-item{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid #EEF1EA;font-size:.9rem}
  .checkout-item-product{display:flex;align-items:center;gap:9px;min-width:0}
  .checkout-item-image{width:42px;height:42px;flex:0 0 42px;overflow:hidden;border:1px solid #E4E9DD;border-radius:9px;background:#fff}
  .checkout-item-image img{width:100%!important;height:100%!important;padding:4px!important;object-fit:contain!important}
  .checkout-item-name{font-weight:600}
  .checkout-item-meta{display:block;color:#697466;font-size:.78rem;margin-top:3px}
  .checkout-prices{padding-top:4px}
  .checkout-prices .cart-total-row{font-family:inherit;font-size:.9rem;font-weight:500;margin-bottom:10px}
  .checkout-total{padding-top:12px;border-top:1px solid #E4E9DD;font-size:1.05rem!important;font-weight:800!important}
  .checkout-disclosure{margin:12px 0;border-top:1px solid #EEF1EA;padding-top:12px}
  .checkout-disclosure summary{cursor:pointer;color:#285F3D;font-weight:700;font-size:.9rem}
  .checkout-disclosure[open] summary{margin-bottom:12px}
  .checkout-offers{margin:14px 0;padding:13px;border:1px solid #DCE8D5;border-radius:12px;background:#F7FAF4}
  .checkout-offers-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;font-weight:700;font-size:.9rem}
  .checkout-offer-list{display:grid;gap:8px;max-height:250px;overflow:auto}
  .checkout-offer{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px;background:#fff;border:1px solid #E4E9DD;border-radius:10px;transition:border-color .18s ease,background .18s ease,transform .18s ease}
  .checkout-offer.is-applied{border-color:#3F8B52;background:#EFF8EC;animation:couponAccepted .42s ease}
  .checkout-offer-copy{min-width:0}
  .checkout-offer-title{display:block;font-size:.84rem;font-weight:700;color:#26301F}
  .checkout-offer-detail{display:block;margin-top:2px;color:#697466;font-size:.75rem}
  .checkout-offer-action{flex:0 0 auto;padding:7px 10px;border:0;border-radius:8px;background:#3F8B52;color:#fff;font-size:.78rem;font-weight:700}
  .checkout-offer-action:disabled{background:#E8F0E2;color:#1F4D36;cursor:default}
  .checkout-offer-feedback{min-height:0;margin-top:7px;font-size:.8rem}
  .checkout-offer-feedback:empty{display:none}
  .checkout-coupon-applied{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:9px;padding:9px 10px;border-radius:9px;background:#EAF3E6;color:#1F4D36;font-size:.82rem;font-weight:700}
  .checkout-coupon-applied[hidden]{display:none}
  @keyframes couponAccepted{0%{transform:scale(.97)}55%{transform:scale(1.025)}100%{transform:scale(1)}}
  @media(prefers-reduced-motion:reduce){.checkout-offer{transition:none}.checkout-offer.is-applied{animation:none}}
  .checkout-payment-options{display:grid;gap:9px}
  .checkout-payment-option{display:flex!important;align-items:center;gap:9px;padding:11px;border:1px solid #E4E9DD;border-radius:10px;background:#FAFCF8}
  .checkout-payment-option.is-selected{border-color:#3F8B52;background:#EFF8EC;box-shadow:0 0 0 2px rgba(63,139,82,.12)}
  .checkout-payment-option-cod{border-color:#E9C46A;background:#FFF6DE;color:#755515;font-weight:800}
  .checkout-payment-option-cod.is-selected{border-color:#DFA332;background:#FFF0C2;box-shadow:0 0 0 2px rgba(223,163,50,.18)}
  .checkout-payment-option input{width:auto!important;min-height:auto!important;margin:0}
  #paymentMethodHelp{display:block;margin-top:8px;color:#5B6656;font-size:.82rem}
  .checkout-submit{min-height:50px;margin-top:10px;font-size:1rem}
  .checkout-submit.is-cod{background:#F2B84B!important;color:#3B2A00!important;box-shadow:0 5px 14px rgba(223,163,50,.24)}
  .checkout-submit.is-cod:hover{background:#DFA332!important}
  .checkout-qr-step{max-width:760px;margin:0 auto;padding:clamp(20px,4vw,36px);text-align:center}
  .checkout-qr-step h3{margin:0 0 8px;font-size:1.35rem}
  .checkout-qr-intro{margin:0 auto 20px;color:#5B6656;max-width:520px}
  .checkout-qr-layout{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(160px,.85fr);align-items:center;gap:16px;max-width:620px;margin:0 auto 22px;text-align:left}
  .checkout-qr-summary{min-width:0;padding:16px 18px;border:1px solid #DCE8D5;border-radius:14px;background:#F7FAF4}
  .checkout-qr-summary .cart-total-row{display:flex;justify-content:space-between;gap:8px;padding:7px 0;font-size:.84rem}
  .checkout-qr-summary .cart-total-row span:first-child{min-width:0}
  .checkout-qr-summary .cart-total-row span:last-child{flex:0 0 auto;white-space:nowrap;text-align:right}
  .checkout-qr-summary .checkout-qr-total{margin-top:5px;padding-top:12px;border-top:1px solid #DCE8D5;font-size:1rem;font-weight:800}
  .checkout-qr-code{min-width:0;text-align:center}
  .checkout-qr-image{display:block;width:min(190px,100%);height:auto;margin:0 auto 9px;padding:7px;border:1px solid #E4E9DD;border-radius:15px;background:#fff;box-shadow:0 8px 24px rgba(31,77,54,.08)}
  .checkout-qr-payee{margin:0;color:#5B6656;font-size:.82rem;overflow-wrap:anywhere}
  .checkout-payment-question{margin:0 0 12px;font-size:1rem;font-weight:800;color:#26301F}
  .checkout-qr-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;max-width:500px;margin:0 auto}
  .checkout-qr-actions .btn{min-height:50px;justify-content:center;padding:11px 16px}
  .checkout-paid-button{background:#237A45!important;color:#fff!important}
  .checkout-paid-button:hover{background:#1B6338!important}
  .checkout-not-paid{background:#F2B84B!important;border:1px solid #DFA332!important;color:#3B2A00!important}
  .checkout-not-paid:hover{background:#DFA332!important}
  .checkout-qr-note{max-width:520px;margin:16px auto 0;color:#5B6656;font-size:.82rem}
  .checkout-qr-step button:focus-visible,.checkout-submit:focus-visible{outline:3px solid rgba(31,77,54,.35);outline-offset:3px}
  @media(max-width:800px){.checkout-layout{grid-template-columns:1fr}.checkout-summary{position:static;order:2}.checkout-details{order:1}}
  @media(max-width:520px){.checkout-page{padding:24px 14px 40px}.checkout-details,.checkout-summary{padding:18px;border-radius:13px}.checkout-contact,.checkout-schedule{grid-template-columns:1fr;gap:0}.checkout-heading{margin-bottom:16px}.checkout-qr-layout{grid-template-columns:minmax(0,1fr) minmax(104px,.8fr);gap:9px}.checkout-qr-summary{padding:11px 9px}.checkout-qr-summary .cart-total-row{gap:4px;padding:6px 0;font-size:.72rem}.checkout-qr-summary .checkout-qr-total{font-size:.82rem}.checkout-qr-image{width:min(136px,100%);padding:4px}.checkout-qr-payee{font-size:.72rem}.checkout-qr-actions{grid-template-columns:1fr}}
</style>

<div class="container checkout-page">
  <div class="section-head checkout-heading">
    <h2>Checkout</h2>
    <p>Just the details we need to deliver your order.</p>
  </div>

  <?php if (!$customer): ?>
    <div class="alert alert-success" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <span>Have an account? Log in to save this order to your order history.</span>
      <a href="<?= BASE_URL ?>/login.php?redirect=checkout.php" style="color:#1F4D36; font-weight:700;">Log in</a>
    </div>
  <?php endif; ?>

  <div id="checkoutAlert"></div>

  <!-- STEP 1: delivery details -->
  <div class="form-card" id="detailsStep">
    <form id="checkoutForm" class="checkout-layout">
      <section class="checkout-details" aria-labelledby="deliveryDetailsTitle">
      <h3 class="checkout-title" id="deliveryDetailsTitle"><span class="checkout-step">1</span> Delivery details</h3>
      <div class="checkout-contact">
      <div class="form-group">
        <label for="name">Full name</label>
        <input type="text" id="name" name="name" autocomplete="name" placeholder="Your name" value="<?= h($customer['name'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="phone">Phone number</label>
        <input type="tel" id="phone" name="phone" pattern="[0-9]{10}" inputmode="numeric" autocomplete="tel" placeholder="10-digit mobile number" value="<?= h($customer['phone'] ?? '') ?>" required>
      </div>
      </div>
      <?php if (!$customer): ?>
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" autocomplete="email" placeholder="name@example.com" required>
      </div>
      <?php else: ?>
        <input type="hidden" id="email" name="email" value="<?= h($customer['email'] ?? '') ?>">
      <?php endif; ?>
      <div class="form-group">
        <label for="address">Delivery address</label>
        <textarea id="address" name="address" rows="2" autocomplete="street-address" placeholder="House no., building, street" aria-describedby="addressAreaHelp" required></textarea>
        <small id="addressAreaHelp" style="color:#5B6656;">Type a supported area or PIN to select it automatically, or choose your area below.</small>
      </div>
      <div class="form-group">
        <label for="delivery_area">Delivery area</label>
        <select id="delivery_area" name="delivery_area" aria-describedby="deliveryAreaHelp" required>
          <option value="">Choose your locality</option>
          <?php foreach (get_serviceable_delivery_areas() as $areaName => $areaPin): ?>
            <option value="<?= h($areaName) ?>" data-pincode="<?= h($areaPin) ?>"><?= h($areaName) ?> — <?= h($areaPin) ?></option>
          <?php endforeach; ?>
        </select>
        <small id="deliveryAreaHelp" role="status" aria-live="polite" style="color:#5B6656;">Choose your area. The matching PIN code will appear below.</small>
        <div class="form-group" id="pincodeDisplayWrap" style="display:none;margin-top:10px;">
          <label for="pincode">Delivery PIN code</label>
          <input type="text" id="pincode" name="pincode" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="postal-code" readonly required>
          <small style="color:#5B6656;">PIN code is filled from the selected locality.</small>
        </div>
      </div>
      <div class="checkout-schedule">
      <div class="form-group">
        <label for="delivery_date">Delivery date</label>
        <input type="date" id="delivery_date" name="delivery_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="form-group">
        <label for="delivery_slot">Delivery time</label>
        <select id="delivery_slot" name="delivery_slot" aria-describedby="deliverySlotHelp" required>
          <option value="">Choose your preferred time slot</option>
          <option value="8 AM - 10 AM">8 AM - 10 AM</option>
          <option value="10 AM - 12 PM">10 AM - 12 PM</option>
          <option value="12 PM - 2 PM">12 PM - 2 PM</option>
          <option value="2 PM - 5 PM">2 PM - 5 PM</option>
          <option value="5 PM - 7 PM">5 PM - 7 PM</option>
          <option value="7 PM - 9 PM">7 PM - 9 PM</option>
        </select>
        <small id="deliverySlotHelp" style="color:#5B6656;">Choose the delivery time slot that works best for you.</small>
      </div>
      </div>

      <div class="form-group">
        <label>Payment</label>
        <div class="checkout-payment-options" id="checkoutPaymentOptions">
          <label class="checkout-payment-option"><input type="radio" name="payment_method" value="upi_qr" checked> Pay by UPI</label>
          <label class="checkout-payment-option checkout-payment-option-cod"><input type="radio" name="payment_method" value="cod"> Cash on Delivery (COD)</label>
          <?php if ($creditAvailable > 0): ?>
          <label class="checkout-payment-option"><input type="radio" name="payment_method" value="credit"> Bill me later</label>
          <?php endif; ?>
        </div>
        <small id="paymentMethodHelp" role="status" aria-live="polite">Pay by UPI after placing your order.</small>
        <?php if ($creditAvailable > 0): ?>
          <small style="color:#5B6656;">Available credit: <?= SITE_CURRENCY ?><?= number_format($creditAvailable, 2) ?></small>
        <?php endif; ?>
      </div>

      <details class="checkout-disclosure">
        <summary>Add delivery instructions (optional)</summary>
        <div class="form-group" style="margin:0;">
          <label for="customer_note">Delivery note</label>
          <textarea id="customer_note" name="customer_note" rows="2" maxlength="500" placeholder="Anything the delivery person should know?"></textarea>
        </div>
      </details>
      </section>

      <aside class="checkout-summary" aria-labelledby="checkoutSummaryTitle">
        <h3 id="checkoutSummaryTitle">Your order <span style="color:#697466;font-size:.84rem;font-weight:500;">(<?= count($cart) ?> items)</span></h3>
        <ul class="checkout-items">
          <?php foreach ($cart as $item): ?>
            <li class="checkout-item">
              <span class="checkout-item-product">
                <span class="checkout-item-image"><?= cart_item_image_html($pdo, $item) ?></span>
                <span><span class="checkout-item-name"><?= h($item['name']) ?></span><span class="checkout-item-meta"><?= (int)$item['qty'] ?> <?= h($item['unit']) ?> × <?= SITE_CURRENCY ?><?= number_format($item['price'], 2) ?></span></span>
              </span>
              <strong><?= SITE_CURRENCY ?><?= number_format($item['price'] * $item['qty'], 2) ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>

        <div class="checkout-offers" aria-label="Available offers">
          <div class="checkout-offers-heading">
            <span>🏷️ Offers for your order</span>
            <a href="<?= BASE_URL ?>/offers.php" style="font-size:.8rem;color:#3F8B52;font-weight:600;">All offers</a>
          </div>
          <?php if ($automaticOfferSavings['discount_offer'] || $automaticOfferSavings['free_delivery_offer']): ?>
            <div class="checkout-automatic-offer" id="automaticOffersNote">
              <strong>Automatic savings available</strong>
              <span>
                <?php if ($automaticOfferSavings['discount_offer']): ?>
                  <?= h($automaticOfferSavings['discount_offer']['title']) ?> — <?= $automaticOfferSavings['discount_offer']['discount_type'] === 'percent' ? number_format((float)$automaticOfferSavings['discount_offer']['discount_value'], 0) . '% off' : SITE_CURRENCY . number_format((float)$automaticOfferSavings['discount_offer']['discount_value'], 2) . ' off' ?>
                <?php endif; ?>
                <?php if ($automaticOfferSavings['free_delivery_offer']): ?>
                  <?= $automaticOfferSavings['discount_offer'] ? ' · ' : '' ?><?= h($automaticOfferSavings['free_delivery_offer']['title']) ?> — free delivery
                <?php endif; ?>
              </span>
              <span id="automaticOfferState"><?= $appliedCoupon ? 'Your coupon replaces the automatic order discount; eligible free delivery remains.' : 'Applied to this order.' ?></span>
            </div>
          <?php endif; ?>
          <?php if ($checkoutOffers): ?>
          <div class="checkout-offer-list" id="checkoutOfferList">
            <?php foreach ($checkoutOffers as $offer): ?>
              <?php
                $offerCode = strtoupper(trim($offer['coupon_code']));
                $offerCheck = $checkoutOfferChecks[$offerCode];
                $offerIsApplied = $appliedCoupon && strtoupper($appliedCoupon['coupon_code']) === $offerCode;
                $offerBadge = $offer['discount_type'] === 'percent'
                    ? number_format($offer['discount_value'], 0) . '% off'
                    : ($offer['discount_type'] === 'flat'
                        ? SITE_CURRENCY . number_format($offer['discount_value'], 0) . ' off'
                        : 'Free delivery');
              ?>
              <div class="checkout-offer<?= $offerIsApplied ? ' is-applied' : '' ?>" data-offer-card="<?= h($offerCode) ?>">
                <span class="checkout-offer-copy">
                  <span class="checkout-offer-title"><?= h($offer['title']) ?> · <?= h($offerBadge) ?></span>
                  <span class="checkout-offer-detail" data-offer-detail="<?= h($offerCode) ?>">
                    <?php if ($offerIsApplied): ?>
                      Applied<?= $discountAmount > 0 ? ' · Saved ' . SITE_CURRENCY . number_format($discountAmount, 2) : '' ?>
                    <?php elseif ($offerCheck['valid']): ?>
                      Ready to use
                    <?php else: ?>
                      <?= h($offerCheck['message']) ?>
                    <?php endif; ?>
                  </span>
                </span>
                <button type="button" class="checkout-offer-action" data-apply-coupon="<?= h($offerCode) ?>"
                  data-eligible="<?= $offerCheck['valid'] ? '1' : '0' ?>"
                  data-ineligible-message="<?= h($offerCheck['message'] ?? '') ?>"
                  <?= (!$offerCheck['valid'] || $offerIsApplied) ? 'disabled' : '' ?>>
                  <?= $offerIsApplied ? '✓ Applied' : ($offerCheck['valid'] ? 'Apply' : 'Not eligible') ?>
                </button>
              </div>
            <?php endforeach; ?>
          </div>
          <?php else: ?>
            <p style="margin:0;color:#697466;font-size:.82rem;">No coupon offers are available right now.</p>
          <?php endif; ?>
          <div id="couponFeedback" class="checkout-offer-feedback" role="status" aria-live="polite"></div>
          <div id="checkoutCouponApplied" class="checkout-coupon-applied" <?= $appliedCoupon ? '' : 'hidden' ?>>
            <span id="checkoutCouponAppliedText"><?= $appliedCoupon ? '✓ ' . h($appliedCoupon['coupon_code']) . ' applied' . ($discountAmount > 0 ? ' · Saved ' . SITE_CURRENCY . number_format($discountAmount, 2) : '') : '' ?></span>
            <?php if ($appliedCoupon): ?>
              <button type="button" id="removeCouponBtn" class="btn" style="padding:5px 9px;background:#fff;color:#9A2E24;border:1px solid #F1B6AF;">Remove</button>
            <?php else: ?>
              <button type="button" id="removeCouponBtn" class="btn" style="display:none;padding:5px 9px;background:#fff;color:#9A2E24;border:1px solid #F1B6AF;">Remove</button>
            <?php endif; ?>
          </div>
        </div>
        <div class="checkout-prices">
          <div class="cart-total-row"><span>Subtotal</span><span id="rowSubtotal"><?= SITE_CURRENCY ?><?= number_format($subtotal,2) ?></span></div>
          <div class="cart-total-row" id="discountRow" style="<?= $discountAmount > 0 ? '' : 'display:none;' ?>color:#1F4D36;"><span>Discount</span><span id="rowDiscount"><?= $discountAmount > 0 ? '−' . SITE_CURRENCY . number_format($discountAmount,2) : '' ?></span></div>
          <div class="cart-total-row"><span>Delivery</span><span id="rowDelivery"><?= $deliveryCharge > 0 ? SITE_CURRENCY . number_format($deliveryCharge,2) : 'FREE' ?></span></div>
          <div class="cart-total-row checkout-total"><span>Total</span><span id="rowTotal"><?= SITE_CURRENCY ?><?= number_format($total,2) ?></span></div>
        </div>
        <button type="submit" class="btn btn-primary btn-block checkout-submit" id="payBtn">
          Place order · <span id="payBtnAmount"><?= SITE_CURRENCY ?><?= number_format($total,2) ?></span>
        </button>
        <small id="checkoutSubmitHelp" style="display:block;text-align:center;margin-top:10px;color:#697466;">Payment instructions appear after order placement.</small>
      </aside>
    </form>
  </div>

  <!-- STEP 2: UPI QR code (shown after step 1 is submitted) -->
  <div class="form-card checkout-qr-step" id="qrStep" style="display:none;">
    <h3>Scan &amp; pay with any UPI app</h3>
    <p class="checkout-qr-intro">Use GPay, PhonePe, Paytm, or another UPI app to scan the QR code and pay the exact amount shown below.</p>
    <div id="paymentCouponApplied" class="alert alert-success" style="display:<?= $appliedCoupon ? 'inline-block' : 'none' ?>;margin:0 auto 16px;">
      <span id="paymentCouponAppliedText"><?= $appliedCoupon ? '✓ Coupon ' . h($appliedCoupon['coupon_code']) . ' applied' . ($discountAmount > 0 ? ' — you saved ' . SITE_CURRENCY . number_format($discountAmount, 2) : '') : '' ?></span>
    </div>

    <div class="checkout-qr-layout">
      <div class="checkout-qr-summary">
        <div class="cart-total-row">
          <span>Subtotal</span>
          <span id="paymentSubtotal"><?= SITE_CURRENCY ?><?= number_format($subtotal,2) ?></span>
        </div>
        <div class="cart-total-row" id="paymentDiscountRow" style="<?= $discountAmount > 0 ? '' : 'display:none;' ?>">
          <span id="paymentDiscountLabel"><?= $appliedCoupon ? 'Discount (' . h($appliedCoupon['coupon_code']) . ')' : ($automaticOfferSavings['discount'] > 0 ? 'Automatic discount' : 'Discount') ?></span>
          <span id="paymentDiscount"><?= $discountAmount > 0 ? '−' . SITE_CURRENCY . number_format($discountAmount,2) : '' ?></span>
        </div>
        <div class="cart-total-row">
          <span>Delivery charge</span>
          <span id="paymentDelivery"><?= $deliveryCharge > 0 ? SITE_CURRENCY . number_format($deliveryCharge,2) : 'FREE' ?></span>
        </div>
        <div class="cart-total-row checkout-qr-total">
          <span>Amount to pay</span>
          <span id="paymentTotal"><?= SITE_CURRENCY ?><?= number_format($total,2) ?></span>
        </div>
      </div>
      <div class="checkout-qr-code">
        <img class="checkout-qr-image" src="<?= BASE_URL . PAYMENT_QR_IMAGE ?>" alt="UPI QR code">
        <p class="checkout-qr-payee">Pay to: <strong><?= h(PAYMENT_QR_NAME) ?></strong></p>
      </div>
    </div>

    <p class="checkout-payment-question">Have you completed the payment?</p>
    <div class="checkout-qr-actions">
      <button type="button" class="btn checkout-paid-button" id="confirmPaidBtn">Yes, I've paid</button>
      <button type="button" class="btn checkout-not-paid" id="notPaidBtn">Not yet — switch to COD</button>
    </div>
    <p class="checkout-qr-note">
      Your order (#<span id="qrOrderId"></span>) is saved. We’ll verify your UPI payment before confirming it. If you haven’t paid online, switch to COD and pay cash on delivery.
    </p>
  </div>
</div>

<script>
const checkoutForm = document.getElementById('checkoutForm');
const detailsStep  = document.getElementById('detailsStep');
const qrStep       = document.getElementById('qrStep');
const alertBox     = document.getElementById('checkoutAlert');
const payBtn       = document.getElementById('payBtn');
const confirmBtn   = document.getElementById('confirmPaidBtn');
const notPaidBtn   = document.getElementById('notPaidBtn');
let currentOrderId = null;
const paymentMethodHelp = document.getElementById('paymentMethodHelp');
const checkoutSubmitHelp = document.getElementById('checkoutSubmitHelp');
const paymentOptions = document.querySelectorAll('input[name="payment_method"]');
function updatePaymentSelection() {
  let selectedMethod = 'upi_qr';
  paymentOptions.forEach(function (input) {
    const option = input.closest('.checkout-payment-option');
    const selected = input.checked;
    if (option) option.classList.toggle('is-selected', selected);
    if (selected) selectedMethod = input.value;
  });
  payBtn.classList.toggle('is-cod', selectedMethod === 'cod');
  payBtn.innerHTML = (selectedMethod === 'cod' ? 'Place COD order · ' : 'Place order · ')
    + '<span id="payBtnAmount">' + formatCheckoutMoney(currentCheckoutTotal) + '</span>';
  checkoutSubmitHelp.textContent = selectedMethod === 'cod'
    ? 'Pay cash when your order is delivered.'
    : (selectedMethod === 'credit' ? 'This order will be added to your available credit balance.' : 'Payment instructions appear after order placement.');
}
paymentOptions.forEach(function (input) {
  input.addEventListener('change', function () {
    const messages = {
      upi_qr: 'Pay by UPI after placing your order.',
      cod: 'COD selected. Pay cash when your order is delivered.',
      credit: 'Your order will be added to your available credit balance.'
    };
    paymentMethodHelp.textContent = messages[this.value] || '';
    updatePaymentSelection();
  });
});

const deliveryAreaSelect = document.getElementById('delivery_area');
const pincodeInput = document.getElementById('pincode');
const pincodeDisplayWrap = document.getElementById('pincodeDisplayWrap');
const deliveryAddressInput = document.getElementById('address');
const couponFeedback = document.getElementById('couponFeedback');
const checkoutCouponApplied = document.getElementById('checkoutCouponApplied');
const checkoutCouponAppliedText = document.getElementById('checkoutCouponAppliedText');
const removeCouponBtn = document.getElementById('removeCouponBtn');
const checkoutCurrency = <?= json_encode(SITE_CURRENCY) ?>;
let currentCheckoutTotal = <?= json_encode((float)$total) ?>;
let couponRequestPending = false;
let currentAppliedCoupon = <?= json_encode($appliedCoupon['coupon_code'] ?? '') ?>;
let currentAppliedDiscount = <?= json_encode((float)$discountAmount) ?>;
const deliveryAreaAliases = <?= json_encode(get_serviceable_delivery_area_aliases(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
function formatCheckoutMoney(amount) {
  return checkoutCurrency + Number(amount || 0).toLocaleString('en-IN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

function updateCheckoutTotals(result) {
  currentCheckoutTotal = Number(result.total);
  document.getElementById('rowSubtotal').textContent = formatCheckoutMoney(result.subtotal);
  document.getElementById('rowDiscount').textContent = Number(result.discount) > 0
    ? '−' + formatCheckoutMoney(result.discount)
    : '';
  document.getElementById('discountRow').style.display = Number(result.discount) > 0 ? 'flex' : 'none';
  document.getElementById('rowDelivery').textContent = Number(result.delivery_charge) > 0
    ? formatCheckoutMoney(result.delivery_charge)
    : 'FREE';
  document.getElementById('rowTotal').textContent = formatCheckoutMoney(result.total);
  document.getElementById('payBtnAmount').textContent = formatCheckoutMoney(result.total);

  document.getElementById('paymentSubtotal').textContent = formatCheckoutMoney(result.subtotal);
  document.getElementById('paymentDiscount').textContent = Number(result.discount) > 0
    ? '−' + formatCheckoutMoney(result.discount)
    : '';
  document.getElementById('paymentDiscountRow').style.display = Number(result.discount) > 0 ? 'flex' : 'none';
  document.getElementById('paymentDelivery').textContent = Number(result.delivery_charge) > 0
    ? formatCheckoutMoney(result.delivery_charge)
    : 'FREE';
  document.getElementById('paymentTotal').textContent = formatCheckoutMoney(result.total);
}

function setCouponAppliedState(applied, code, discount) {
  checkoutCouponApplied.hidden = !applied;
  removeCouponBtn.style.display = applied ? '' : 'none';
  checkoutCouponAppliedText.textContent = applied
    ? '✓ ' + code + ' applied' + (Number(discount) > 0 ? ' · Saved ' + formatCheckoutMoney(discount) : '')
    : '';
  const paymentCouponApplied = document.getElementById('paymentCouponApplied');
  paymentCouponApplied.style.display = applied ? 'inline-block' : 'none';
  document.getElementById('paymentCouponAppliedText').textContent = applied
    ? '✓ Coupon ' + code + ' applied' + (Number(discount) > 0 ? ' — you saved ' + formatCheckoutMoney(discount) : '')
    : '';
  document.getElementById('paymentDiscountLabel').textContent = applied && Number(discount) > 0
    ? 'Discount (' + code + ')'
    : (Number(currentAppliedDiscount) > 0 ? 'Automatic discount' : 'Discount');
  const automaticOfferState = document.getElementById('automaticOfferState');
  if (automaticOfferState) {
    automaticOfferState.textContent = applied
      ? 'Your coupon replaces the automatic order discount; eligible free delivery remains.'
      : 'Applied to this order.';
  }
}

function updateOfferCards(code, discount) {
  removeCouponBtn.disabled = couponRequestPending || !code;
  document.querySelectorAll('[data-apply-coupon]').forEach(function (button) {
    const offerCode = button.dataset.applyCoupon;
    const isApplied = Boolean(code) && offerCode === code;
    const isEligible = button.dataset.eligible === '1';
    const card = button.closest('[data-offer-card]');
    const detail = card ? card.querySelector('[data-offer-detail]') : null;
    if (card) {
      card.classList.remove('is-applied');
      if (isApplied) {
        requestAnimationFrame(function () { card.classList.add('is-applied'); });
      }
    }
    button.disabled = couponRequestPending || isApplied || !isEligible;
    button.textContent = isApplied ? '✓ Applied' : (isEligible ? 'Apply' : 'Not eligible');
    if (detail) {
      detail.textContent = isApplied
        ? 'Applied' + (Number(discount) > 0 ? ' · Saved ' + formatCheckoutMoney(discount) : '')
        : (isEligible ? 'Ready to use' : button.dataset.ineligibleMessage);
    }
  });
}

function setCouponFeedback(message, success) {
  couponFeedback.textContent = message;
  couponFeedback.style.color = success ? '#1F4D36' : '#9A2E24';
}

function restorePlaceOrderButton() {
  updatePaymentSelection();
}

const selectDeliveryArea = function (areaName, message) {
  deliveryAreaSelect.value = areaName;
  const option = deliveryAreaSelect.options[deliveryAreaSelect.selectedIndex];
  pincodeInput.value = option && option.value ? option.dataset.pincode || '' : '';
  pincodeInput.disabled = !pincodeInput.value;
  pincodeDisplayWrap.style.display = pincodeInput.value ? 'block' : 'none';
  document.getElementById('deliveryAreaHelp').textContent = message || '';
};
deliveryAreaSelect.addEventListener('change', function () {
  const option = deliveryAreaSelect.options[deliveryAreaSelect.selectedIndex];
  pincodeInput.value = option.dataset.pincode || '';
  pincodeInput.disabled = !pincodeInput.value;
  pincodeDisplayWrap.style.display = pincodeInput.value ? 'block' : 'none';
  document.getElementById('deliveryAreaHelp').textContent = option.value
    ? 'Delivery available for ' + option.value + ' (' + pincodeInput.value + ').'
    : 'Select your delivery area; its PIN code will be shown below. An area or PIN typed in the address may be detected automatically.';
});
pincodeInput.disabled = !deliveryAreaSelect.value;

deliveryAddressInput.addEventListener('input', function () {
  const address = deliveryAddressInput.value.toLocaleLowerCase();
  const matchedAreas = Object.entries(deliveryAreaAliases)
    .filter(function (entry) {
      return entry[1].some(function (alias) { return address.includes(alias.toLocaleLowerCase()); });
    })
    .map(function (entry) { return entry[0]; });
  const pinMatches = address.match(/(?:^|\D)(\d{6})(?!\d)/g) || [];
  const enteredPin = pinMatches.length ? pinMatches[pinMatches.length - 1].replace(/\D/g, '') : '';
  let candidateAreas = matchedAreas;
  if (enteredPin) {
    const areasForPin = Array.from(deliveryAreaSelect.options).filter(function (option) {
      return option.dataset.pincode === enteredPin;
    }).map(function (option) { return option.value; });
    if (!areasForPin.length) {
      selectDeliveryArea('', 'Sorry, we do not deliver to this PIN code yet.');
      return;
    }
    candidateAreas = matchedAreas.length
      ? matchedAreas.filter(function (areaName) { return areasForPin.includes(areaName); })
      : areasForPin;
    if (!candidateAreas.length) {
      selectDeliveryArea('', 'The locality and PIN code do not match. Please check the address or choose the correct area.');
      return;
    }
  }

  candidateAreas = Array.from(new Set(candidateAreas));
  if (!enteredPin && candidateAreas.length === 0) {
    const selectedArea = deliveryAreaSelect.value;
    if (selectedArea) {
      const option = deliveryAreaSelect.options[deliveryAreaSelect.selectedIndex];
      document.getElementById('deliveryAreaHelp').textContent = 'Delivery available for '
        + selectedArea + ' (' + (option.dataset.pincode || '') + ').';
    } else {
      document.getElementById('deliveryAreaHelp').textContent = address.trim()
        ? 'Area not detected. Select your delivery area from the list.'
        : 'Select your delivery area; its PIN code will be shown below. An area or PIN typed in the address may be detected automatically.';
    }
    return;
  }

  if (candidateAreas.length === 1) {
    selectDeliveryArea(candidateAreas[0], 'Detected ' + candidateAreas[0] + '. PIN code filled automatically.');
  } else if (candidateAreas.length > 1) {
    if (candidateAreas.includes(deliveryAreaSelect.value)) {
      const selectedArea = deliveryAreaSelect.value;
      const option = deliveryAreaSelect.options[deliveryAreaSelect.selectedIndex];
      selectDeliveryArea(selectedArea, 'Selected ' + selectedArea + ' matches PIN '
        + (option.dataset.pincode || '') + '.');
    } else {
      selectDeliveryArea('', 'Multiple delivery areas match. Please choose your exact area above.');
    }
  } else {
    selectDeliveryArea('', address.trim() ? 'Add your locality name to the address, or select your area from the list.' : '');
  }
});

checkoutForm.addEventListener('submit', function (e) {
  e.preventDefault();
  alertBox.innerHTML = '';
  payBtn.disabled = true;
  payBtn.textContent = 'Saving your order...';

  const formData = new FormData(this);

  fetch(window.__VEGBASKET_BASE__ + '/ajax/place_order.php', {
    method: 'POST',
    body: formData
  })
    .then(r => r.json())
    .then(res => {
      payBtn.disabled = false;
      restorePlaceOrderButton();

      if (!res.success) {
        alertBox.innerHTML = '<div class="alert alert-error">' + (res.message || 'Could not save order.') + '</div>';
        return;
      }

      currentOrderId = res.order_id;

      if (res.credit) {
        // Credit orders don't need UPI scan/confirm — they're already
        // placed and added to the customer's running ledger balance.
        window.location.href = window.__VEGBASKET_BASE__ + '/order_success.php?order_id=' + res.order_id;
        return;
      }

      if (res.cod) {
        window.location.href = window.__VEGBASKET_BASE__ + '/order_success.php?order_id=' + res.order_id;
        return;
      }

      document.getElementById('qrOrderId').textContent = res.order_id;
      detailsStep.style.display = 'none';
      qrStep.style.display = 'block';
      qrStep.scrollIntoView({ behavior: 'smooth' });
    })
    .catch(() => {
      payBtn.disabled = false;
      restorePlaceOrderButton();
      alertBox.innerHTML = '<div class="alert alert-error">Something went wrong. Please try again.</div>';
    });
});

notPaidBtn.addEventListener('click', function () {
  if (!currentOrderId) return;
  notPaidBtn.disabled = true;
  notPaidBtn.textContent = 'Switching to COD...';
  const data = new FormData();
  data.append('order_id', currentOrderId);
  data.append('action', 'cod');

  fetch(window.__VEGBASKET_BASE__ + '/ajax/confirm_payment.php', {
    method: 'POST',
    body: data
  })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        window.location.href = window.__VEGBASKET_BASE__ + '/order_success.php?order_id=' + res.order_id;
      } else {
        notPaidBtn.disabled = false;
        notPaidBtn.textContent = 'Not yet — switch to COD';
        alertBox.innerHTML = '<div class="alert alert-error">' + (res.message || 'Could not change this order to COD.') + '</div>';
        alertBox.scrollIntoView({ behavior: 'smooth' });
      }
    })
    .catch(() => {
      notPaidBtn.disabled = false;
      notPaidBtn.textContent = 'Not yet — switch to COD';
      alertBox.innerHTML = '<div class="alert alert-error">Could not change this order to COD. Please try again.</div>';
      alertBox.scrollIntoView({ behavior: 'smooth' });
    });
});

confirmBtn.addEventListener('click', function () {
  if (!currentOrderId) return;
  confirmBtn.disabled = true;
  confirmBtn.textContent = 'Confirming...';

  const data = new FormData();
  data.append('order_id', currentOrderId);

  fetch(window.__VEGBASKET_BASE__ + '/ajax/confirm_payment.php', {
    method: 'POST',
    body: data
  })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        window.location.href = window.__VEGBASKET_BASE__ + '/order_success.php?order_id=' + res.order_id;
      } else {
        confirmBtn.disabled = false;
        confirmBtn.textContent = "Yes, I've paid";
        alertBox.innerHTML = '<div class="alert alert-error">' + (res.message || 'Could not confirm payment.') + '</div>';
      }
    })
    .catch(() => {
      confirmBtn.disabled = false;
      confirmBtn.textContent = "Yes, I've paid";
      alertBox.innerHTML = '<div class="alert alert-error">Something went wrong. Please try again.</div>';
    });
});

// Coupon offers are checked against the current cart on the server.
document.querySelectorAll('[data-apply-coupon]').forEach(function (button) {
  button.addEventListener('click', function () {
    if (couponRequestPending || this.disabled) return;
    const clickedButton = this;
    const code = clickedButton.dataset.applyCoupon;
    couponRequestPending = true;
    updateOfferCards(currentAppliedCoupon, currentAppliedDiscount);
    clickedButton.textContent = 'Checking…';
    setCouponFeedback('Checking whether this offer applies to your order…', true);

    fetch(window.__VEGBASKET_BASE__ + '/ajax/apply_coupon.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'code=' + encodeURIComponent(code)
    }).then(function (response) {
      return response.json().then(function (result) {
        if (!response.ok) throw new Error(result.message || 'Could not check this offer.');
        return result;
      });
    }).then(function (result) {
      if (!result.success) {
        setCouponFeedback(result.message || 'This offer is not applicable to your order.', false);
        return;
      }

      currentAppliedCoupon = result.coupon_code;
      currentAppliedDiscount = Number(result.discount);
      updateCheckoutTotals(result);
      setCouponAppliedState(true, result.coupon_code, result.discount);
      setCouponFeedback(
        result.free_delivery
          ? 'Offer applied! Free delivery has been added to your order.'
          : 'Offer applied! You saved ' + formatCheckoutMoney(result.discount) + '.',
        true
      );
    }).catch(function (error) {
      setCouponFeedback(error.message || 'We could not check this offer. Please try again.', false);
    }).finally(function () {
      couponRequestPending = false;
      updateOfferCards(currentAppliedCoupon, currentAppliedDiscount);
    });
  });
});

removeCouponBtn.addEventListener('click', function () {
  if (couponRequestPending || !currentAppliedCoupon) return;
  couponRequestPending = true;
  this.disabled = true;
  setCouponFeedback('Removing the offer…', true);

  fetch(window.__VEGBASKET_BASE__ + '/ajax/apply_coupon.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'remove=1'
  }).then(function (response) {
    return response.json().then(function (result) {
      if (!response.ok || !result.success) throw new Error(result.message || 'Could not remove this offer.');
      return result;
    });
  }).then(function (result) {
    currentAppliedCoupon = '';
    currentAppliedDiscount = Number(result.discount);
    updateCheckoutTotals(result);
    setCouponAppliedState(false, '', result.discount);
    setCouponFeedback('Offer removed. Choose an eligible offer to apply it again.', true);
  }).catch(function (error) {
    setCouponFeedback(error.message || 'We could not remove this offer. Please try again.', false);
  }).finally(function () {
    couponRequestPending = false;
    updateOfferCards(currentAppliedCoupon, currentAppliedDiscount);
  });
});

updateOfferCards(currentAppliedCoupon, currentAppliedDiscount);
updatePaymentSelection();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
