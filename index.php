<?php
require_once __DIR__ . '/config.php';
$is_homepage = true;
$page_title_full = 'Fresh Fruits & Vegetables Home Delivery in Hadapsar | MyVegBasket';
$meta_description = 'Fresh fruits and vegetables delivered in Hadapsar, Pune. Shop farm-fresh produce online with MyVegBasket for convenient home delivery and easy UPI payment.';

$search_q = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');
if (in_array(strtolower($category), ['exotic vegitable', 'exotic vegetable', 'exotic vegitables'], true)) {
    $category = 'Exotic Vegetables';
}

$sql = "SELECT v.* FROM vegetables v WHERE v.is_active = 1
    AND EXISTS (
        SELECT 1 FROM categories c
        WHERE LOWER(TRIM(c.name)) = LOWER(TRIM(v.category))
          AND c.is_active = 1
    )";
$params = [];
if ($search_q !== '') {
    $sql .= " AND v.name LIKE :q";
    $params[':q'] = "%$search_q%";
}
if ($category !== '' && $category !== 'All') {
    if ($category === 'Exotic Vegetables') {
        $sql .= " AND LOWER(TRIM(v.category)) IN (LOWER(TRIM(:cat)), 'exotic vegitable', 'exotic vegetable', 'exotic vegitables')";
    } else {
        $sql .= " AND LOWER(TRIM(v.category)) = LOWER(TRIM(:cat))";
    }
    $params[':cat'] = $category;
}
$sql .= " ORDER BY v.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$vegetables = $stmt->fetchAll();

// Patch displayed stock for per_store products to the TOTAL across every
// store (see get_storefront_display_stock() in config.php for why) — the
// shop doesn't know which store will fulfil this order until checkout.
foreach ($vegetables as &$vegRow) {
    if (($vegRow['stock_mode'] ?? 'shared') === 'per_store') {
        $vegRow['stock'] = get_storefront_display_stock($pdo, $vegRow['id'], $vegRow['stock_mode'], $vegRow['stock']);
    }
}
unset($vegRow);

$aisleRows = $pdo->query("SELECT name, image_path FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll();
$aisleIcons = [
    'dairy' => '🥛',
    'exotic vegetable' => '🧺',
    'exotic vegetables' => '🧺',
    'flower' => '🧺',
    'fruit' => '🍎',
    'fruit salad' => '🧺',
    'juice' => '🧺',
    'leafy' => '🥬',
    'leafy greens' => '🥬',
    'root' => '🥔',
    'vegetable' => '🥦',
    'vegetables' => '🥦',
];
$aisleCategories = [];
$seenAisles = [];
foreach ($aisleRows as $aisleRow) {
    $aisleName = trim((string)$aisleRow['name']);
    if ($aisleName === '') {
        continue;
    }
    $aisleKey = strtolower($aisleName);
    if (isset($seenAisles[$aisleKey])) {
        continue;
    }
    $seenAisles[$aisleKey] = true;
    $aisleCategories[] = [
        'name' => $aisleName,
        'icon' => $aisleIcons[$aisleKey] ?? '🧺',
        'image_url' => !empty($aisleRow['image_path']) ? vegetable_image_url($aisleRow['image_path']) : '',
    ];
}

$fruitCategory = null;
$vegetableCategory = null;
$fruitProduct = null;
$vegetableProduct = null;
$vegetableFallback = null;
foreach ($aisleCategories as $aisle) {
    $aisleName = strtolower($aisle['name']);
    if (in_array($aisleName, ['fruit', 'fruits', 'fresh fruits'], true)) {
        $fruitCategory = $aisle;
    }
    if ($fruitCategory === null && strpos($aisleName, 'fruit') !== false) {
        $fruitCategory = $aisle;
    }
    if (in_array($aisleName, ['vegetable', 'vegetables', 'fresh vegetables'], true)) {
        $vegetableCategory = $aisle;
    }
    if ($vegetableCategory === null && (
        strpos($aisleName, 'vegetable') !== false
        || strpos($aisleName, 'leafy') !== false
        || strpos($aisleName, 'root') !== false
    )) $vegetableCategory = $aisle;
}
foreach ($vegetables as $vegRow) {
    $productCategory = strtolower((string)$vegRow['category']);
    if ($fruitProduct === null && strpos($productCategory, 'fruit') !== false) {
        $fruitProduct = $vegRow;
    }
    if ($vegetableFallback === null && strpos($productCategory, 'fruit') === false) {
        $vegetableFallback = $vegRow;
    }
    if ($vegetableProduct === null && preg_match('/vegetable|leafy|root|greens?/', $productCategory)) {
        $vegetableProduct = $vegRow;
    }
}
$vegetableProduct = $vegetableProduct ?? $vegetableFallback ?? ($vegetables[0] ?? null);

$variantsByVeg = get_variants_by_vegetable($pdo, array_column($vegetables, 'id'));
$activeOffers = get_active_offers($pdo);

include __DIR__ . '/includes/header.php';

if ($vegetables): ?>
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "ItemList",
  "itemListElement": [
    <?php foreach ($vegetables as $i => $veg):
      $schemaImage = !empty($veg['image_path']) ? vegetable_image_url($veg['image_path']) : '';
      $schemaProductUrl = SITE_URL . '/index.php#product-' . (int)$veg['id'];
    ?>
    {
      "@type": "ListItem",
      "position": <?= $i + 1 ?>,
      "item": {
        "@type": "Product",
        "name": <?= json_encode($veg['name']) ?>,
        <?php if ($schemaImage !== ''): ?>"image": <?= json_encode(rtrim(SITE_URL, '/') . $schemaImage, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,<?php endif; ?>
        "description": <?= json_encode($veg['description'] ?: ($veg['name'] . ' available at ' . SITE_NAME)) ?>,
        "category": <?= json_encode($veg['category']) ?>,
        "offers": {
          "@type": "Offer",
          "priceCurrency": "INR",
          "price": <?= json_encode(number_format(get_effective_price($veg), 2, '.', '')) ?>,
          "availability": "<?= $veg['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock' ?>",
          "url": <?= json_encode($schemaProductUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
        }
      }
    }<?= $i < count($vegetables) - 1 ? ',' : '' ?>
    <?php endforeach; ?>
  ]
}
</script>
<?php endif; ?>

<?php
$renderProductCard = static function (array $veg, bool $compact = false, bool $eagerImage = false, bool $prioritizeImage = false) use ($pdo, $variantsByVeg): string {
    $variants = $variantsByVeg[$veg['id']] ?? [];
    $variantPrices = array_map(
        static fn(array $variant): float => get_price_for_variant_for_customer($pdo, $veg, $variant, current_customer_type()),
        $variants
    );
    $cartPrice = $variants
        ? $variantPrices[0]
        : get_price_for_customer($pdo, $veg, current_customer_type());
    $onSale = !$variants
        && !in_array(current_customer_type(), ['hotel', 'shop'], true)
        && get_effective_price($veg) < (float)$veg['price'];
    $salePercent = $onSale
        ? max(1, (int)round((1 - get_effective_price($veg) / (float)$veg['price']) * 100))
        : 0;
    ob_start();
    ?>
    <article <?= !$compact ? 'id="product-' . (int)$veg['id'] . '"' : '' ?> class="veg-card quick-product-card<?= $compact ? ' sponsored-product-card' : '' ?>" data-id="<?= (int)$veg['id'] ?>" data-product-id="<?= (int)$veg['id'] ?>" data-category="<?= h(strtolower((string)$veg['category'])) ?>">
      <div class="quick-product-image relative w-full aspect-square bg-gray-100 rounded-xl overflow-hidden">
        <?= veg_thumb_html($veg, true, $eagerImage ? 'eager' : 'lazy', $prioritizeImage ? 'high' : 'auto') ?>
        <?php if ($onSale): ?><span class="product-card-discount"><?= $salePercent ?>% OFF</span><?php elseif ($compact): ?><span class="product-promo-badge">Offer</span><?php endif; ?>
      </div>
      <div class="quick-product-copy">
        <h3><?= h($veg['name']) ?><?php if (!empty($veg['name_mr'])): ?> <span>/ <?= h($veg['name_mr']) ?></span><?php endif; ?></h3>
        <p class="veg-desc"><?= h($veg['description']) ?></p>
      </div>

      <?php if ($variants): ?>
        <label class="product-variant-label">
          <span class="visually-hidden">Choose pack size for <?= h($veg['name']) ?></span>
          <select class="variant-select">
            <?php foreach ($variants as $variantIndex => $variant): ?>
              <option value="<?= (int)$variant['id'] ?>" data-price="<?= h($variantPrices[$variantIndex]) ?>" data-label="<?= h($variant['label']) ?>">
                <?= h($variant['label']) ?> — <?= SITE_CURRENCY ?><?= number_format($variantPrices[$variantIndex], 2) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endif; ?>

      <div class="quick-product-price">
        <div class="price-tag<?= $onSale ? ' on-sale' : '' ?>">
          <?php if ($onSale): ?><span class="old-price"><?= SITE_CURRENCY ?><?= number_format((float)$veg['price'], 2) ?></span><?php endif; ?>
          <span class="amount"><?= SITE_CURRENCY ?><?= number_format($onSale ? get_effective_price($veg) : $cartPrice, 2) ?></span>
          <span class="unit"><?= $variants ? 'per pack' : 'per ' . h($veg['unit']) ?></span>
        </div>
        <?php if (!$onSale && in_array(current_customer_type(), ['hotel', 'shop'], true)): ?>
          <span class="wholesale-badge">Wholesale</span>
        <?php endif; ?>
      </div>

      <?php if ($veg['stock'] > 0 && $veg['stock'] <= 10): ?>
        <p class="stock-low">Only <?= (int)$veg['stock'] ?> left</p>
      <?php elseif ($veg['stock'] <= 0): ?>
        <p class="stock-low">Currently out of stock</p>
      <?php endif; ?>

      <div class="veg-footer">
        <?php if ($veg['stock'] > 0): ?>
          <div class="qty-box">
            <button type="button" class="qty-minus" aria-label="Decrease quantity">−</button>
            <input type="number" class="qty-input" value="1" min="1" max="<?= (int)$veg['stock'] ?>" aria-label="Quantity">
            <button type="button" class="qty-plus" aria-label="Increase quantity">+</button>
          </div>
          <button type="button" class="add-btn"
                  data-id="<?= (int)$veg['id'] ?>"
                  data-name="<?= h($veg['name']) ?>"
                  data-price="<?= h($cartPrice) ?>"
                  data-unit="<?= h($veg['unit']) ?>"
                  data-csrf="<?= h(csrf_token()) ?>"
                  data-logged-in="<?= is_customer_logged_in() ? '1' : '0' ?>"
                  <?= $cartPrice <= 0 ? 'disabled' : '' ?>>
            <?= $cartPrice <= 0 ? 'Price unavailable' : 'ADD' ?>
          </button>
        <?php else: ?>
          <button type="button" class="notify-btn"
                  data-id="<?= (int)$veg['id'] ?>"
                  data-csrf="<?= h(csrf_token()) ?>"
                  data-logged-in="<?= is_customer_logged_in() ? '1' : '0' ?>">
            Notify me
          </button>
        <?php endif; ?>
      </div>
    </article>
    <?php
    return (string)ob_get_clean();
};

$dealProducts = array_values(array_filter(
    $vegetables,
    static fn(array $veg): bool => get_effective_price($veg) < (float)$veg['price']
));
$dealTickerItems = [];
foreach (array_slice($activeOffers, 0, 6) as $offer) {
    $offerBadge = $offer['discount_type'] === 'percent'
        ? number_format((float)$offer['discount_value'], 0) . '% OFF'
        : ($offer['discount_type'] === 'flat'
            ? SITE_CURRENCY . number_format((float)$offer['discount_value'], 0) . ' OFF'
            : 'FREE DELIVERY');
    $dealTickerItems[] = [
        'label' => $offerBadge,
        'title' => (string)$offer['title'],
        'detail' => !empty($offer['coupon_code']) ? 'Use code ' . (string)$offer['coupon_code'] : 'Shop this offer',
        'href' => BASE_URL . '/offers.php#offer-' . (int)$offer['id'],
        'image' => BASE_URL . '/assets/images/' . (
            $offer['discount_type'] === 'free_delivery'
                ? 'free-delivery-weekend-banner.png'
                : 'welcome-offer-banner.png'
        ),
        'action' => 'GET DEAL',
    ];
}
if (!in_array(current_customer_type(), ['hotel', 'shop'], true)) {
    foreach (array_slice($dealProducts, 0, 6) as $dealProduct) {
        $regularPrice = (float)$dealProduct['price'];
        $salePrice = get_effective_price($dealProduct);
        $discountPercent = max(1, (int)round((1 - $salePrice / $regularPrice) * 100));
        $dealTickerItems[] = [
            'label' => $discountPercent . '% PRICE DROP',
            'title' => (string)$dealProduct['name'],
            'detail' => 'Now ' . SITE_CURRENCY . number_format($salePrice, 2) . ' / ' . (string)$dealProduct['unit'],
            'href' => BASE_URL . '/index.php#product-' . (int)$dealProduct['id'],
            'image_html' => veg_thumb_html($dealProduct, false, 'lazy'),
            'action' => 'SHOP NOW',
        ];
    }
}
$showStorefrontPromotions = $category === '' || $category === 'All';
?>

<main class="quick-storefront">
  <h1 class="visually-hidden">Fresh Fruits and Vegetables Home Delivery in Hadapsar</h1>
  <?php if ($showStorefrontPromotions): ?>
  <section class="quick-discovery container" aria-label="Fresh produce categories and offers">
    <div class="quick-promo-banner">
      <div class="quick-promo-copy">
        <span class="quick-promo-kicker">FRESHNESS AT YOUR DOORSTEP</span>
        <h2>Fresh produce<br><span>starting at ₹9</span></h2>
        <p>Picked for your kitchen. Delivered to your doorstep.</p>
        <a href="#shop" class="quick-promo-cta">Shop fresh picks <span aria-hidden="true">→</span></a>
      </div>
      <div class="quick-promo-perks" aria-label="Delivery benefits">
        <img class="quick-promo-perks-image" src="<?= BASE_URL ?>/assets/images/free-delivery-over-99.png" alt="Free delivery over ₹99. Shop fresh, save more." width="1152" height="768" loading="lazy" decoding="async">
      </div>
    </div>

    <div class="quick-category-cards" aria-label="Shop main categories">
      <a class="quick-category-card quick-category-fruit" href="<?= $fruitCategory ? BASE_URL . '/index.php?category=' . urlencode($fruitCategory['name']) . '#shop' : '#shop' ?>">
        <span class="quick-category-copy"><small>FRESH EVERY DAY</small><strong>Fresh Fruits</strong><span>Juicy picks for every moment <b aria-hidden="true">→</b></span></span>
        <span class="quick-category-art" aria-hidden="true">
          <?php if ($fruitProduct): ?><?= veg_thumb_html($fruitProduct, false, 'eager') ?><?php else: ?>🍊<?php endif; ?>
        </span>
      </a>
      <a class="quick-category-card quick-category-vegetable" href="<?= $vegetableCategory ? BASE_URL . '/index.php?category=' . urlencode($vegetableCategory['name']) . '#shop' : '#shop' ?>">
        <span class="quick-category-copy"><small>FARM-FRESH FAVOURITES</small><strong>Fresh Vegetables</strong><span>Goodness for your daily meals <b aria-hidden="true">→</b></span></span>
        <span class="quick-category-art" aria-hidden="true">
          <?php if ($vegetableProduct): ?><?= veg_thumb_html($vegetableProduct, false, 'eager') ?><?php else: ?>🥦<?php endif; ?>
        </span>
      </a>
    </div>

    <nav class="quick-subcategory-pills" aria-label="Browse produce collections">
      <a class="quick-subcategory-heading" href="#shop">Browse by need <span aria-hidden="true">↓</span></a>
      <button type="button" class="quick-filter-pill" data-product-filter="leafy" aria-pressed="false" style="color:#111827!important;">Leafy Greens <span>पालेभाज्या</span></button>
      <button type="button" class="quick-filter-pill" data-product-filter="daily" aria-pressed="false" style="color:#111827!important;">Daily Essentials <span>रोजच्या भाज्या</span></button>
      <button type="button" class="quick-filter-pill" data-product-filter="seasonal" aria-pressed="false" style="color:#111827!important;">Seasonal Fruits <span>हंगामी फळे</span></button>
      <button type="button" class="quick-filter-pill" data-product-filter="cut" aria-pressed="false" style="color:#111827!important;">Cut &amp; Peeled Veggies <span>कापलेल्या भाज्या</span></button>
      <button type="button" class="quick-filter-clear" data-product-filter="all" aria-pressed="true" style="color:#111827!important;">View all</button>
    </nav>
  </section>

  <section class="promo-hero" aria-label="Store promotions">
    <div class="container">
      <div class="promo-slider" id="promoSlider" aria-roledescription="carousel">
        <?php if ($activeOffers): ?>
          <?php foreach ($activeOffers as $index => $offer):
            $offerBadge = $offer['discount_type'] === 'percent'
                ? number_format((float)$offer['discount_value'], 0) . '% OFF'
                : ($offer['discount_type'] === 'flat'
                    ? SITE_CURRENCY . number_format((float)$offer['discount_value'], 0) . ' OFF'
                    : 'FREE DELIVERY');
            $isWelcomeImageOffer = strtoupper(trim((string)($offer['coupon_code'] ?? ''))) === 'WELCOME10'
                && $offer['discount_type'] === 'percent'
                && (float)$offer['discount_value'] === 10.0;
            $isFreeDeliveryImageOffer = strtoupper(trim((string)($offer['coupon_code'] ?? ''))) === 'FREESHIP'
                && $offer['discount_type'] === 'free_delivery';
            $hasCustomOfferImage = $isWelcomeImageOffer || $isFreeDeliveryImageOffer;
            $offerImagePath = $isFreeDeliveryImageOffer
                ? 'free-delivery-weekend-banner.png'
                : 'welcome-offer-banner.png';
            $offerImageAlt = $isFreeDeliveryImageOffer
                ? 'MyVegBasket Free Delivery Weekend: get free delivery with code FREESHIP'
                : 'MyVegBasket Welcome Offer: get 10% off with code WELCOME10';
          ?>
            <article class="promo-slide<?= $index === 0 ? ' is-active' : '' ?><?= $hasCustomOfferImage ? ' promo-slide-image' : '' ?>" <?= $index === 0 ? '' : 'hidden' ?>>
              <?php if ($hasCustomOfferImage): ?>
                <div class="promo-image-message">
                  <span class="promo-eyebrow"><?= $isFreeDeliveryImageOffer ? 'A FRESHER WEEKEND STARTS HERE' : 'A LITTLE EXTRA FOR YOUR BASKET' ?></span>
                  <h2><?= $isFreeDeliveryImageOffer ? 'Fresh picks. Delivered to your door.' : 'Bring home something fresh today.' ?></h2>
                  <p><?= $isFreeDeliveryImageOffer ? 'Choose your favourites and enjoy this limited-time delivery offer.' : 'Discover farm-fresh produce and enjoy a little extra on your first order.' ?></p>
                  <a href="<?= BASE_URL ?>/offers.php" class="promo-cta"><?= $isFreeDeliveryImageOffer ? 'Get free delivery' : 'Shop the welcome offer' ?> <span aria-hidden="true">→</span></a>
                </div>
                <a class="promo-image-link" href="<?= BASE_URL ?>/offers.php" aria-label="<?= h($isFreeDeliveryImageOffer ? 'Explore the Free Delivery Weekend offer with code FREESHIP' : 'Explore the Welcome Offer: 10% off with code WELCOME10') ?>">
                  <img src="<?= BASE_URL ?>/assets/images/<?= h($offerImagePath) ?>" alt="<?= h($offerImageAlt) ?>" fetchpriority="<?= $index === 0 ? 'high' : 'auto' ?>" loading="<?= $index === 0 ? 'eager' : 'lazy' ?>" decoding="async">
                </a>
              <?php else: ?>
                <div class="promo-copy">
                  <span class="promo-eyebrow">TODAY'S FRESH DEAL</span>
                  <h2><?= h($offer['title']) ?></h2>
                  <p><?= h($offerBadge) ?><?= !empty($offer['coupon_code']) ? ' · Use code ' . h($offer['coupon_code']) : '' ?></p>
                  <a href="<?= BASE_URL ?>/offers.php" class="promo-cta">Explore offer <span aria-hidden="true">→</span></a>
                </div>
                <?php if ($heroAdProduct): ?>
                  <div class="promo-art promo-art-photo">
                    <div class="promo-product-photo"><?= veg_thumb_html($heroAdProduct) ?></div>
                    <span class="promo-product-caption"><?= h($heroAdProduct['name']) ?></span>
                  </div>
                <?php else: ?>
                  <div class="promo-art" aria-hidden="true"><span>🥬</span><span>🥕</span><span>🍅</span></div>
                <?php endif; ?>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        <?php else: ?>
          <article class="promo-slide is-active">
            <div class="promo-copy">
              <span class="promo-eyebrow">FRESH FROM THE MARKET</span>
              <h2>Good food, picked for your day.</h2>
              <p>Everyday fruits and vegetables, ready for your basket.</p>
              <a href="#shop" class="promo-cta">Shop fresh picks <span aria-hidden="true">→</span></a>
            </div>
            <?php if ($heroAdProduct): ?>
              <div class="promo-art promo-art-photo">
                <div class="promo-product-photo"><?= veg_thumb_html($heroAdProduct) ?></div>
                <span class="promo-product-caption"><?= h($heroAdProduct['name']) ?></span>
              </div>
            <?php else: ?>
              <div class="promo-art" aria-hidden="true"><span>🥬</span><span>🥕</span><span>🍅</span></div>
            <?php endif; ?>
          </article>
        <?php endif; ?>
        <?php if (count($activeOffers) > 1): ?>
          <div class="promo-controls<?= array_filter($activeOffers, static fn(array $offer): bool =>
              (strtoupper(trim((string)($offer['coupon_code'] ?? ''))) === 'WELCOME10'
                  && $offer['discount_type'] === 'percent'
                  && (float)$offer['discount_value'] === 10.0)
              || (strtoupper(trim((string)($offer['coupon_code'] ?? ''))) === 'FREESHIP'
                  && $offer['discount_type'] === 'free_delivery')
          ) ? ' promo-controls-image' : '' ?>" aria-label="Promotion slides">
            <button type="button" id="promoPrevious" aria-label="Previous promotion">‹</button>
            <span id="promoSlideCount">1 / <?= count($activeOffers) ?></span>
            <button type="button" id="promoNext" aria-label="Next promotion">›</button>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($showStorefrontPromotions && $dealTickerItems): ?>
  <section class="deal-ticker-section container" aria-label="Current deals and price drops">
    <div class="deal-ticker-shell">
      <div class="deal-ticker-heading">
        <span><span class="deal-ticker-live-dot" aria-hidden="true"></span> TODAY'S DEALS</span>
        <span class="deal-ticker-heading-note">FRESH PICKS · BIG SAVINGS</span>
      </div>
      <div class="deal-ticker-window">
        <div class="deal-ticker-track" id="dealTickerTrack">
          <?php for ($copy = 0; $copy < 2; $copy++): ?>
            <div class="deal-ticker-group"<?= $copy === 1 ? ' aria-hidden="true"' : '' ?>>
              <?php foreach ($dealTickerItems as $tickerItem): ?>
                <a class="deal-ticker-item" href="<?= h($tickerItem['href']) ?>"<?= $copy === 1 ? ' tabindex="-1"' : '' ?>>
                  <span class="deal-ticker-image" aria-hidden="true"><?php if (isset($tickerItem['image_html'])): ?><?= $tickerItem['image_html'] ?><?php else: ?><img src="<?= h($tickerItem['image']) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?></span>
                  <span class="deal-ticker-copy">
                    <span class="deal-ticker-badge"><?= h($tickerItem['label']) ?></span>
                    <strong><?= h($tickerItem['title']) ?></strong>
                    <small><?= h($tickerItem['detail']) ?></small>
                  </span>
                  <span class="deal-ticker-cta"><?= h($tickerItem['action']) ?><b aria-hidden="true">→</b></span>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endfor; ?>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <div class="store-catalog-layout container">
    <aside class="catalog-sidebar" aria-labelledby="categoryHeading">
      <div class="catalog-sidebar-heading">
        <h2 id="categoryHeading">SHOP BY AISLE</h2>
        <p>What are you looking for?</p>
      </div>
      <nav class="catalog-sidebar-scroll" aria-label="Product categories">
        <div class="catalog-category-list">
          <?php foreach ($aisleCategories as $aisle): ?>
            <?php $isAisleActive = $category === $aisle['name']; ?>
            <a
              class="catalog-category-item<?= $isAisleActive ? ' is-active' : '' ?>"
              href="<?= BASE_URL ?>/index.php?category=<?= urlencode($aisle['name']) ?><?= $search_q !== '' ? '&q=' . urlencode($search_q) : '' ?>"
              <?= $isAisleActive ? 'aria-current="page"' : '' ?>>
              <span class="catalog-category-icon" aria-hidden="true"><?php if ($aisle['image_url']): ?><img src="<?= h($aisle['image_url']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"><?php else: ?><?= $aisle['icon'] ?><?php endif; ?></span>
              <span class="catalog-category-label"><?= h($aisle['name']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </nav>
    </aside>

    <div class="store-catalog-main">
      <?php if ($showStorefrontPromotions): ?>
      <section class="deal-section" aria-labelledby="dealHeading">
        <div class="quick-section-heading">
          <div><p class="section-kicker">LIMITED-TIME SAVINGS</p><h2 id="dealHeading">Today's Offers</h2></div>
          <a href="<?= BASE_URL ?>/offers.php" class="section-text-link">All offers <span aria-hidden="true">→</span></a>
        </div>
        <?php if ($dealProducts): ?>
          <div class="sponsored-row">
            <?php foreach (array_slice($dealProducts, 0, 10) as $dealIndex => $dealProduct): ?>
              <?= $renderProductCard($dealProduct, true, $dealIndex === 0, $dealIndex === 0) ?>
            <?php endforeach; ?>
          </div>
          <p class="ad-disclosure">Deal-priced products shown here. Paid sponsored placements will be labelled when available.</p>
        <?php else: ?>
          <a class="empty-ad-slot" href="<?= BASE_URL ?>/enquiry.php">
            <span class="empty-ad-icon" aria-hidden="true">✳</span>
            <span><strong>Brand promotion space</strong><small>Contact us to feature a verified campaign here.</small></span>
            <span class="empty-ad-action">Enquire →</span>
          </a>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <section class="product-section" id="shop" aria-labelledby="shopHeading">
        <div class="quick-section-heading product-heading">
          <div>
            <p class="section-kicker"><?= $category !== '' ? 'SHOP BY CATEGORY' : 'FRESH PICKS FOR YOU' ?></p>
            <h2 id="shopHeading"><?= $category !== '' ? h($category) : ($search_q !== '' ? 'Search results' : 'Fresh from the farm') ?></h2>
            <p class="section-description">Clear prices, fresh produce, and easy add-to-basket shopping.</p>
          </div>
          <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
            <a href="<?= BASE_URL ?>/budget_basket.php" class="section-text-link">💰 Shop within a budget</a>
            <?php if ($category !== '' || $search_q !== ''): ?>
              <a href="<?= BASE_URL ?>/index.php" class="section-text-link">Clear filters</a>
            <?php endif; ?>
          </div>
        </div>

        <?php if (empty($vegetables)): ?>
          <div class="empty-products">
            <span aria-hidden="true">🧺</span>
            <h3>No products found</h3>
            <p>Nothing matched “<?= h($search_q !== '' ? $search_q : $category) ?>”. Try another search or category.</p>
            <a href="<?= BASE_URL ?>/index.php" class="empty-products-link">Browse all products</a>
          </div>
        <?php else: ?>
          <div class="veg-grid">
            <?php foreach ($vegetables as $productIndex => $veg): ?>
              <?= $renderProductCard($veg, false, $productIndex < 4, $productIndex === 0) ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</main>

<div id="notifyMeOverlay" role="dialog" aria-modal="true" aria-labelledby="notifyMeTitle"
     style="display:none; position:fixed; inset:0; background:rgba(35,47,62,0.6); z-index:1100; align-items:center; justify-content:center; padding:20px;">
  <div style="position:relative; width:100%; max-width:390px; box-sizing:border-box; background:#fff; border-radius:16px; padding:28px; box-shadow:0 20px 50px rgba(0,0,0,0.3);">
    <button type="button" id="notifyMeClose" aria-label="Close"
            style="position:absolute; top:12px; right:14px; background:none; border:0; font-size:1.5rem; color:#66717F; cursor:pointer;">&times;</button>
    <div style="font-size:2rem;">📧</div>
    <h2 id="notifyMeTitle" style="margin:8px 0;">Get a back-in-stock email</h2>
    <p style="color:#66717F; margin:0 0 18px;">Enter your email and we’ll let you know when this product is available.</p>
    <form id="notifyMeForm" novalidate>
      <label for="notifyMeEmail" style="display:block; margin-bottom:6px; font-weight:600;">Email address</label>
      <input type="email" id="notifyMeEmail" name="email" required autocomplete="email"
             placeholder="you@example.com"
             style="width:100%; box-sizing:border-box; padding:11px 12px; border:1px solid #D5D9DE; border-radius:8px; margin-bottom:14px;">
      <button type="submit" id="notifyMeSubmit" class="btn btn-primary btn-block">Notify me</button>
    </form>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
