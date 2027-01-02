// =========================================================
// VegBasket front-end interactivity
// =========================================================
function apiUrl(path) {
  // works whether the site lives at root or in a sub-folder
  const base = window.__VEGBASKET_BASE__ || '';
  return base + path;
}

function showNotifyMeButton(card, productId, csrfToken, loggedIn) {
  const footer = card.querySelector('.veg-footer');
  if (!footer || footer.querySelector('.notify-btn')) return;

  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'notify-btn';
  button.dataset.id = productId;
  button.dataset.csrf = csrfToken;
  button.dataset.loggedIn = loggedIn ? '1' : '0';
  button.textContent = 'Notify me';
  button.style.cssText = 'width:100%; border:0; border-radius:8px; padding:10px 14px; background:#1F4D36; color:#fff; font-weight:700; cursor:pointer;';
  footer.replaceChildren(button);
}

function showToast(message, duration = 2200) {
  const toast = document.getElementById('toast');
  if (!toast) return;
  toast.textContent = message;
  toast.classList.add('show');
  clearTimeout(showToast._t);
  showToast._t = setTimeout(() => toast.classList.remove('show'), duration);
}

function updateCartBadges(count, total, discount, deliveryCharge, grandTotal, couponCode) {
  document.querySelectorAll('#cartCount').forEach(el => el.textContent = count);
  const currency = window.__VEGBASKET_CURRENCY__ || '₹';
  document.querySelectorAll('#cartDrawerTotal').forEach(el => el.textContent = currency + total);
  const subtotal = Number(String(total).replace(/,/g, ''));
  if (!Number.isFinite(subtotal)) return;
  const deliveryElement = document.getElementById('cartDrawerDelivery');
  const grandTotalElement = document.getElementById('cartDrawerGrandTotal');
  const discountRow = document.getElementById('cartDrawerDiscountRow');
  const discountElement = document.getElementById('cartDrawerDiscount');
  const discountLabel = document.getElementById('cartDrawerDiscountLabel');
  if (discountRow && discountElement) {
    const discountAmount = Number(discount || 0);
    discountRow.style.display = discountAmount > 0 ? 'flex' : 'none';
    discountElement.textContent = discountAmount > 0
      ? '−' + currency + discountAmount.toFixed(2)
      : '';
    if (discountLabel) discountLabel.textContent = couponCode ? 'Coupon discount' : 'Automatic discount';
  }
  if (subtotal <= 0) {
    if (deliveryElement) deliveryElement.textContent = '—';
    if (grandTotalElement) grandTotalElement.textContent = currency + '0.00';
    return;
  }
  const delivery = Number.isFinite(Number(deliveryCharge))
    ? Number(deliveryCharge)
    : (subtotal >= Number(window.__VEGBASKET_DELIVERY_THRESHOLD__)
      ? 0
      : Number(window.__VEGBASKET_DELIVERY_CHARGE__));
  if (deliveryElement) deliveryElement.textContent = delivery > 0
    ? currency + delivery.toFixed(2)
    : 'FREE';
  if (grandTotalElement) {
    const totalAmount = Number.isFinite(Number(grandTotal)) ? Number(grandTotal) : subtotal - Number(discount || 0) + delivery;
    grandTotalElement.textContent = currency + totalAmount.toFixed(2);
  }
}

const categoryNavigationStorageKey = 'myvegbasket_category_navigation';
let pendingCategoryNavigation = null;

try {
  const savedNavigation = sessionStorage.getItem(categoryNavigationStorageKey);
  if (savedNavigation) {
    const currentUrl = new URL(window.location.href);
    currentUrl.hash = '';
    const navigation = JSON.parse(savedNavigation);
    const navigationAge = Date.now() - navigation?.savedAt;

    if (
      navigation
      && navigation.target === currentUrl.href
      && currentUrl.searchParams.has('category')
      && Number.isFinite(navigation.sidebarTop)
      && Number.isFinite(navigation.savedAt)
      && navigationAge >= 0
      && navigationAge < 120000
    ) {
      pendingCategoryNavigation = navigation;
      if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    }
    sessionStorage.removeItem(categoryNavigationStorageKey);
  }
} catch (error) {
  console.warn('Could not restore the category navigation position.', error);
}

function restoreCategoryNavigationPosition() {
  if (!pendingCategoryNavigation) return;

  const products = document.querySelector('#shop');
  const sidebar = document.querySelector('.catalog-sidebar-scroll');
  if (!products || !sidebar) return;

  const navigation = pendingCategoryNavigation;
  pendingCategoryNavigation = null;

  requestAnimationFrame(() => {
    const header = document.querySelector('.site-header');
    const headerBottom = header?.getBoundingClientRect().bottom ?? 0;
    const productsDocumentTop = window.scrollY + products.getBoundingClientRect().top;
    const previousScrollBehavior = document.documentElement.style.scrollBehavior;
    document.documentElement.style.scrollBehavior = 'auto';
    window.scrollTo(0, Math.max(0, productsDocumentTop - headerBottom - 12));
    sidebar.scrollTop = navigation.sidebarTop;
    requestAnimationFrame(() => {
      document.documentElement.style.scrollBehavior = previousScrollBehavior;
    });
  });
}

function showLinkedProduct() {
  const match = window.location.hash.match(/^#product-(\d+)$/);
  if (!match) return;

  const product = document.getElementById(`product-${match[1]}`);
  if (!product || !product.classList.contains('quick-product-card')) return;

  product.scrollIntoView({
    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    block: 'center'
  });
  product.classList.remove('deal-target-highlight');
  requestAnimationFrame(() => product.classList.add('deal-target-highlight'));
  window.setTimeout(() => product.classList.remove('deal-target-highlight'), 2500);
}

if (window.location.hash.startsWith('#product-')) {
  window.addEventListener('load', () => window.setTimeout(showLinkedProduct, 100));
}

function refreshCartDrawer() {
  return fetch(apiUrl('/ajax/get_cart.php'))
    .then(r => r.text())
    .then(html => {
      const body = document.getElementById('cartDrawerBody');
      if (body) {
        body.innerHTML = html;
        syncProductCardQuantities();
      }
      return html;
    })
    .catch(error => {
      console.error('Could not refresh the basket.', error);
      showToast('Your basket could not be refreshed. Please try again.');
      return null;
    });
}

function getProductCartKey(card) {
  const productId = card.dataset.productId;
  const variantId = card.querySelector('.variant-select')?.value;
  return variantId ? `${productId}-${variantId}` : productId;
}

function setProductCardQuantity(card, quantity) {
  const footer = card.querySelector('.veg-footer');
  if (!footer) return;

  const qtyBox = footer.querySelector('.qty-box');
  const addButton = footer.querySelector('.add-btn');
  let stepper = footer.querySelector('.product-quantity-stepper');
  if (quantity > 0 && !stepper) {
    stepper = document.createElement('div');
    stepper.className = 'product-quantity-stepper';
    const minus = document.createElement('button');
    minus.type = 'button';
    minus.dataset.quantityChange = '-1';
    minus.setAttribute('aria-label', 'Decrease quantity');
    minus.textContent = '−';
    const output = document.createElement('output');
    const plus = document.createElement('button');
    plus.type = 'button';
    plus.dataset.quantityChange = '1';
    plus.setAttribute('aria-label', 'Increase quantity');
    plus.textContent = '+';
    stepper.append(minus, output, plus);
    footer.append(stepper);
  }

  if (stepper) {
    stepper.hidden = quantity <= 0;
    stepper.dataset.quantity = String(quantity);
    stepper.dataset.cartKey = getProductCartKey(card);
    const output = stepper.querySelector('output');
    if (output) output.value = String(quantity);
  }
  if (qtyBox) qtyBox.hidden = quantity > 0;
  if (addButton) addButton.hidden = quantity > 0;
}

function syncProductCardQuantities() {
  const body = document.getElementById('cartDrawerBody');
  if (!body) return;
  const cartItems = Array.from(body.querySelectorAll('.cart-item'));

  document.querySelectorAll('.quick-product-card[data-product-id]').forEach(card => {
    const selectedVariantId = card.querySelector('.variant-select')?.value || '0';
    const match = cartItems.find(item =>
      item.dataset.productId === card.dataset.productId
      && (item.dataset.variantId || '0') === selectedVariantId
    );
    setProductCardQuantity(card, match ? Number(match.querySelector('.cart-qty-input')?.value || 0) : 0);
  });
}

async function changeProductCardQuantity(card, change) {
  const stepper = card.querySelector('.product-quantity-stepper');
  if (!stepper) return;
  const currentQuantity = Number(stepper.dataset.quantity || 0);
  const nextQuantity = Math.max(0, currentQuantity + change);
  const productId = card.dataset.productId;
  const variantId = card.querySelector('.variant-select')?.value || '';
  const endpoint = change > 0 ? '/ajax/add_to_cart.php' : '/ajax/update_cart.php';
  const body = change > 0
    ? `id=${encodeURIComponent(productId)}&qty=1&variant_id=${encodeURIComponent(variantId)}`
    : `id=${encodeURIComponent(stepper.dataset.cartKey)}&qty=${encodeURIComponent(nextQuantity)}`;

  stepper.querySelectorAll('button').forEach(button => { button.disabled = true; });
  try {
    const response = await fetch(apiUrl(endpoint), {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body
    });
    const data = await response.json();
    if (!response.ok || !data.success) {
      showToast(data.message || 'Could not update this item.');
      return;
    }
    updateCartBadges(data.cart_count, data.cart_total, data.cart_discount, data.delivery_charge, data.cart_grand_total, data.coupon_code);
    await refreshCartDrawer();
  } catch (error) {
    console.error('Could not update basket quantity.', error);
    showToast('Network error. Please try again.');
  } finally {
    stepper.querySelectorAll('button').forEach(button => { button.disabled = false; });
  }
}

function openCart() {
  document.getElementById('cartDrawer')?.classList.add('open');
  document.getElementById('cartOverlay')?.classList.add('open');
  refreshCartDrawer();
}
function closeCart() {
  document.getElementById('cartDrawer')?.classList.remove('open');
  document.getElementById('cartOverlay')?.classList.remove('open');
}

document.addEventListener('DOMContentLoaded', () => {
  restoreCategoryNavigationPosition();
  window.addEventListener('hashchange', showLinkedProduct);

  document.querySelectorAll('.header-menu').forEach(menu => {
    const button = menu.querySelector('.header-action-button');
    const dropdown = menu.querySelector('.header-dropdown');
    if (!button || !dropdown) return;
    button.addEventListener('click', event => {
      event.stopPropagation();
      const shouldOpen = dropdown.hidden;
      document.querySelectorAll('.header-dropdown').forEach(otherDropdown => {
        otherDropdown.hidden = true;
        otherDropdown.parentElement?.querySelector('.header-action-button')?.setAttribute('aria-expanded', 'false');
      });
      dropdown.hidden = !shouldOpen;
      button.setAttribute('aria-expanded', String(shouldOpen));
    });
  });
  document.addEventListener('click', event => {
    if (event.target instanceof Element && event.target.closest('.header-menu')) return;
    document.querySelectorAll('.header-dropdown').forEach(dropdown => {
      dropdown.hidden = true;
      dropdown.parentElement?.querySelector('.header-action-button')?.setAttribute('aria-expanded', 'false');
    });
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.header-dropdown:not([hidden])').forEach(dropdown => {
      dropdown.hidden = true;
      const button = dropdown.parentElement?.querySelector('.header-action-button');
      button?.setAttribute('aria-expanded', 'false');
      button?.focus();
    });
  });

  document.addEventListener('click', event => {
    const categoryLink = event.target instanceof Element
      ? event.target.closest('.catalog-category-item')
      : null;
    if (
      !categoryLink
      || event.defaultPrevented
      || event.button !== 0
      || event.metaKey
      || event.ctrlKey
      || event.shiftKey
      || event.altKey
      || (categoryLink.target && categoryLink.target !== '_self')
    ) {
      return;
    }

    const targetUrl = new URL(categoryLink.href, window.location.href);
    if (
      targetUrl.origin !== window.location.origin
      || targetUrl.pathname !== window.location.pathname
      || !targetUrl.searchParams.has('category')
    ) {
      return;
    }

    const sidebar = document.querySelector('.catalog-sidebar-scroll');
    if (!sidebar) return;

    try {
      sessionStorage.setItem(categoryNavigationStorageKey, JSON.stringify({
        target: targetUrl.href,
        sidebarTop: sidebar.scrollTop,
        savedAt: Date.now()
      }));
    } catch (error) {
      console.warn('Could not save the category navigation position.', error);
    }
  }, true);

  document.getElementById('openCartBtn')?.addEventListener('click', openCart);
  document.getElementById('closeCartBtn')?.addEventListener('click', closeCart);
  document.getElementById('cartOverlay')?.addEventListener('click', closeCart);

  const locationModal = document.getElementById('deliveryLocationModal');
  const locationInput = document.getElementById('deliveryAreaInput');
  const locationValue = document.getElementById('deliveryLocationValue');
  const locationForm = document.getElementById('deliveryLocationForm');
  const locationButton = document.getElementById('deliveryLocationBtn');
  const cartDeliveryArea = document.getElementById('cartDeliveryArea');
  const storedAreaKey = 'myvegbasket_delivery_area';
  let locationTrigger = null;
  const setLocationModalOpen = isOpen => {
    if (!locationModal) return;
    locationModal.hidden = !isOpen;
    locationButton?.setAttribute('aria-expanded', String(isOpen));
    if (isOpen) {
      locationTrigger = document.activeElement;
      if (locationInput && locationValue?.textContent !== 'Choose your area') {
        locationInput.value = locationValue.textContent;
      }
      locationInput?.focus();
    } else {
      locationTrigger?.focus();
    }
  };

  if (locationValue) {
    try {
      locationValue.textContent = localStorage.getItem(storedAreaKey) || 'Choose your area';
      if (cartDeliveryArea) cartDeliveryArea.textContent = locationValue.textContent;
    } catch (error) {
      console.warn('Delivery area preference storage is unavailable.', error);
    }
  }

  locationButton?.addEventListener('click', () => setLocationModalOpen(true));
  document.getElementById('cartEditAreaBtn')?.addEventListener('click', () => setLocationModalOpen(true));
  document.getElementById('deliveryLocationClose')?.addEventListener('click', () => setLocationModalOpen(false));
  locationModal?.addEventListener('click', event => {
    if (event.target === locationModal) setLocationModalOpen(false);
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && locationModal && !locationModal.hidden) setLocationModalOpen(false);
  });
  locationForm?.addEventListener('submit', event => {
    event.preventDefault();
    const area = locationInput?.value.trim();
    if (!area || !locationValue) return;
    try {
      localStorage.setItem(storedAreaKey, area);
      locationValue.textContent = area;
      if (cartDeliveryArea) cartDeliveryArea.textContent = area;
      setLocationModalOpen(false);
    } catch (error) {
      console.error('Could not save the delivery area preference.', error);
      showToast('Could not save this area on your device. Please try again.');
    }
  });

  const searchForm = document.querySelector('.search-form');
  const searchInput = searchForm?.querySelector('input[name="q"]');
  const searchSuggestions = document.getElementById('searchSuggestions');
  const closeSearchSuggestions = () => {
    if (searchSuggestions) searchSuggestions.hidden = true;
    searchInput?.setAttribute('aria-expanded', 'false');
  };
  const updateSearchSuggestions = () => {
    if (!searchInput || !searchSuggestions) return;
    const query = searchInput.value.trim().toLocaleLowerCase();
    searchSuggestions.replaceChildren();
    if (!query) {
      closeSearchSuggestions();
      return;
    }

    const matches = Array.from(document.querySelectorAll('.quick-product-card:not(.sponsored-product-card)'))
      .filter(card => (card.querySelector('.quick-product-copy h3')?.textContent || '').toLocaleLowerCase().includes(query))
      .slice(0, 6);

    if (!matches.length) {
      const empty = document.createElement('div');
      empty.className = 'search-suggestion-empty';
      empty.textContent = 'No matching produce here. Press Enter to search the full catalog.';
      searchSuggestions.append(empty);
    } else {
      matches.forEach(card => {
        const link = document.createElement('a');
        link.className = 'search-suggestion';
        link.href = apiUrl(`/index.php#product-${card.dataset.productId}`);
        const productImage = card.querySelector('.quick-product-image img');
        if (productImage) {
          const image = document.createElement('img');
          image.src = productImage.currentSrc || productImage.src;
          image.alt = '';
          image.loading = 'lazy';
          link.append(image);
        }
        const copy = document.createElement('span');
        copy.className = 'search-suggestion-copy';
        const title = document.createElement('strong');
        title.textContent = card.querySelector('.quick-product-copy h3')?.textContent.trim() || 'Fresh produce';
        const meta = document.createElement('small');
        const variant = card.querySelector('.variant-select')?.selectedOptions[0]?.dataset.label;
        meta.textContent = variant || card.querySelector('.quick-product-price .unit')?.textContent.trim() || 'Fresh today';
        copy.append(title, meta);
        const price = document.createElement('span');
        price.className = 'search-suggestion-price';
        price.textContent = card.querySelector('.quick-product-price .amount')?.textContent.trim() || '';
        link.append(copy, price);
        searchSuggestions.append(link);
      });
    }
    searchSuggestions.hidden = false;
    searchInput.setAttribute('aria-expanded', 'true');
  };
  searchInput?.addEventListener('input', updateSearchSuggestions);
  searchInput?.addEventListener('focus', updateSearchSuggestions);
  searchInput?.addEventListener('keydown', event => {
    if (event.key === 'Escape') closeSearchSuggestions();
    if (event.key === 'ArrowDown' && searchSuggestions && !searchSuggestions.hidden) {
      event.preventDefault();
      searchSuggestions.querySelector('a')?.focus();
    }
  });
  searchForm?.addEventListener('submit', closeSearchSuggestions);
  document.addEventListener('click', event => {
    if (event.target instanceof Element && !event.target.closest('.search-form')) closeSearchSuggestions();
  });

  const filterPatterns = {
    leafy: /\b(leaf|leafy|greens?|spinach|palak|methi|fenugreek|amaranth|coriander|mint)\b/i,
    daily: /\b(daily|essential|onion|potato|tomato|carrot|cabbage|beans?|garlic|ginger|cucumber)\b/i,
    seasonal: /\b(seasonal|fruit|mango|apple|banana|orange|grape|papaya|guava)\b/i,
    cut: /\b(cut|peeled|chopped|ready.to.cook|pre.cut)\b/i
  };
  const filterButtons = Array.from(document.querySelectorAll('.quick-filter-pill, .quick-filter-clear'));
  filterButtons.forEach(button => {
    button.addEventListener('click', () => {
      const activeFilter = button.dataset.productFilter;
      const productGrid = document.querySelector('.store-catalog-main .veg-grid');
      filterButtons.forEach(filterButton => {
        filterButton.setAttribute('aria-pressed', String(filterButton === button));
      });
      if (!productGrid) return;

      let emptyMessage = productGrid.querySelector('.quick-filter-empty');
      if (!emptyMessage) {
        emptyMessage = document.createElement('p');
        emptyMessage.className = 'quick-filter-empty';
        emptyMessage.textContent = 'No items in this collection are available in the current results.';
        productGrid.append(emptyMessage);
      }
      let visibleCount = 0;
      productGrid.querySelectorAll('.quick-product-card').forEach(card => {
        const searchableText = `${card.dataset.category || ''} ${card.querySelector('.quick-product-copy h3')?.textContent || ''} ${card.querySelector('.veg-desc')?.textContent || ''}`;
        const matches = activeFilter === 'all' || Boolean(filterPatterns[activeFilter]?.test(searchableText));
        card.hidden = !matches;
        if (matches) visibleCount++;
      });
      emptyMessage.hidden = visibleCount > 0;
      document.getElementById('shop')?.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        block: 'start'
      });
    });
  });

  document.getElementById('searchMicBtn')?.addEventListener('click', () => {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition || !searchForm || !searchInput) {
      showToast('Voice search is not supported by this browser.');
      return;
    }
    const recognition = new SpeechRecognition();
    recognition.lang = 'en-IN';
    recognition.interimResults = false;
    recognition.maxAlternatives = 1;
    recognition.addEventListener('result', event => {
      const transcript = event.results?.[0]?.[0]?.transcript?.trim();
      if (transcript) {
        searchInput.value = transcript;
        searchForm.requestSubmit();
      }
    });
    recognition.addEventListener('error', event => {
      if (event.error !== 'no-speech' && event.error !== 'aborted') {
        showToast('Voice search could not start. Please use the search field.');
      }
    });
    try {
      recognition.start();
    } catch (error) {
      console.error('Voice search could not start.', error);
      showToast('Voice search could not start. Please use the search field.');
    }
  });

  const promoSlider = document.getElementById('promoSlider');
  if (promoSlider) {
    const slides = Array.from(promoSlider.querySelectorAll('.promo-slide'));
    const counter = document.getElementById('promoSlideCount');
    let activeSlide = Math.max(0, slides.findIndex(slide => slide.classList.contains('is-active')));
    const showSlide = index => {
      activeSlide = (index + slides.length) % slides.length;
      slides.forEach((slide, slideIndex) => {
        const active = slideIndex === activeSlide;
        slide.hidden = !active;
        slide.classList.toggle('is-active', active);
      });
      if (counter) counter.textContent = `${activeSlide + 1} / ${slides.length}`;
    };
    document.getElementById('promoPrevious')?.addEventListener('click', () => showSlide(activeSlide - 1));
    document.getElementById('promoNext')?.addEventListener('click', () => showSlide(activeSlide + 1));
    if (slides.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      window.setInterval(() => showSlide(activeSlide + 1), 6500);
    }
  }

  let pendingNotify = null;
  const notifyOverlay = document.getElementById('notifyMeOverlay');
  const notifyForm = document.getElementById('notifyMeForm');
  const notifyEmail = document.getElementById('notifyMeEmail');
  const notifySubmit = document.getElementById('notifyMeSubmit');

  function closeNotifyDialog() {
    if (notifyOverlay) notifyOverlay.style.display = 'none';
    pendingNotify = null;
  }

  function sendNotifyRequest(productId, csrfToken, email = '') {
    return fetch(apiUrl('/ajax/notify_api.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        product_id: productId,
        csrf_token: csrfToken,
        email
      })
    }).then(async response => {
      let data;
      try {
        data = await response.json();
      } catch (error) {
        throw new Error('The server returned an invalid response. Please try again.');
      }
      if (!response.ok && !data.message) {
        throw new Error('Could not save your notification. Please try again.');
      }
      return { response, data };
    });
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('.notify-btn');
    if (!button) return;
    const productId = button.dataset.id;
    const csrfToken = button.dataset.csrf;
    if (button.dataset.loggedIn === '1') {
      button.disabled = true;
      sendNotifyRequest(productId, csrfToken)
        .then(({data}) => {
          if (data.success) {
            showToast(data.confirmation_sent === false
              ? 'You are subscribed, but the confirmation email could not be sent. We will still retry your restock alert.'
              : 'Thank you! We will notify you via email when this product is back in stock.', 4500);
          } else {
            showToast(data.message || 'Could not save your notification.');
          }
        })
        .catch(error => showToast(error.message || 'Network error. Please try again.'))
        .finally(() => { button.disabled = false; });
      return;
    }

    if (!notifyOverlay || !notifyEmail) {
      showToast('The email signup form is unavailable. Please refresh and try again.');
      return;
    }
    pendingNotify = { productId, csrfToken };
    notifyOverlay.style.display = 'flex';
    notifyEmail.focus();
  });

  document.getElementById('notifyMeClose')?.addEventListener('click', closeNotifyDialog);
  notifyOverlay?.addEventListener('click', event => {
    if (event.target === notifyOverlay) closeNotifyDialog();
  });

  notifyForm?.addEventListener('submit', event => {
    event.preventDefault();
    const email = notifyEmail.value.trim();
    if (!notifyEmail.checkValidity() || !email) {
      showToast('Please enter a valid email address.');
      notifyEmail.focus();
      return;
    }
    if (!pendingNotify) return;

    notifySubmit.disabled = true;
    notifySubmit.textContent = 'Saving...';
    sendNotifyRequest(pendingNotify.productId, pendingNotify.csrfToken, email)
      .then(({data}) => {
        if (data.success) {
          closeNotifyDialog();
          showToast(data.confirmation_sent === false
            ? 'You are subscribed, but the confirmation email could not be sent. We will still retry your restock alert.'
            : 'Thank you! We will notify you via email when this product is back in stock.', 4500);
        } else {
          showToast(data.message || 'Could not save your notification.');
        }
      })
      .catch(error => showToast(error.message || 'Network error. Please try again.'))
      .finally(() => {
        notifySubmit.disabled = false;
        notifySubmit.textContent = 'Notify me';
      });
  });

  // Quantity steppers on product cards
  document.querySelectorAll('.veg-card').forEach(card => {
    const input = card.querySelector('.qty-input');
    card.querySelector('.qty-plus')?.addEventListener('click', () => {
      input.value = Math.max(1, (parseInt(input.value) || 1) + 1);
    });
    card.querySelector('.qty-minus')?.addEventListener('click', () => {
      input.value = Math.max(1, (parseInt(input.value) || 1) - 1);
    });
  });

  // Size/weight variant picker (250 g, 500 g, 1 kg, etc.) — update the
  // displayed price on the card whenever the shopper picks a different size.
  document.querySelectorAll('.variant-select').forEach(select => {
    select.addEventListener('change', () => {
      const card = select.closest('.veg-card');
      const option = select.selectedOptions[0];
      const amountEl = card.querySelector('.price-tag .amount');
      if (amountEl && option) {
        amountEl.textContent = '₹' + parseFloat(option.dataset.price).toFixed(2);
      }
      const addButton = card.querySelector('.add-btn');
      if (addButton && option) {
        const price = parseFloat(option.dataset.price);
        const unavailable = !Number.isFinite(price) || price <= 0;
        addButton.disabled = unavailable;
        addButton.textContent = unavailable ? 'Price unavailable' : 'ADD';
      }
      syncProductCardQuantities();
    });
  });

  // Add to basket (AJAX, no page reload)
  document.querySelectorAll('.add-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const card = btn.closest('.veg-card');
      const qty = card.querySelector('.qty-input')?.value || 1;
      const id = btn.dataset.id;
      const variantSelect = card.querySelector('.variant-select');
      const variantId = variantSelect ? variantSelect.value : '';
      const previousQuantity = Number(card.querySelector('.product-quantity-stepper')?.dataset.quantity || 0);
      const requestedQuantity = Math.max(1, parseInt(card.querySelector('.qty-input')?.value || '1', 10) || 1);

      btn.disabled = true;
      btn.textContent = 'Adding...';

      fetch(apiUrl('/ajax/add_to_cart.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${encodeURIComponent(id)}&qty=${encodeURIComponent(qty)}&variant_id=${encodeURIComponent(variantId)}`
      })
        .then(r => r.json())
        .then(data => {
          btn.disabled = false;
          btn.textContent = 'ADD';
          if (data.success) {
            updateCartBadges(data.cart_count, data.cart_total, data.cart_discount, data.delivery_charge, data.cart_grand_total, data.coupon_code);
            setProductCardQuantity(card, previousQuantity + requestedQuantity);
            refreshCartDrawer();
            showToast(data.message);
          } else {
            if (data.out_of_stock) {
              showNotifyMeButton(card, id, btn.dataset.csrf, btn.dataset.loggedIn === '1');
            }
            showToast(data.message || 'Could not add item.');
          }
        })
        .catch(() => {
          btn.disabled = false;
          btn.textContent = 'ADD';
          showToast('Network error, please try again.');
        });
    });
  });

  document.addEventListener('click', event => {
    const quantityButton = event.target instanceof Element
      ? event.target.closest('.product-quantity-stepper button[data-quantity-change]')
      : null;
    if (!quantityButton) return;
    const card = quantityButton.closest('.quick-product-card');
    if (card) changeProductCardQuantity(card, Number(quantityButton.dataset.quantityChange));
  });

  // Cart drawer: quantity change / remove (event delegation, since content is AJAX-loaded)
  document.getElementById('cartDrawerBody')?.addEventListener('change', (e) => {
    if (e.target.classList.contains('cart-qty-input')) {
      const id = e.target.dataset.id;
      const qty = e.target.value;
      fetch(apiUrl('/ajax/update_cart.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${encodeURIComponent(id)}&qty=${encodeURIComponent(qty)}`
      })
        .then(r => r.json())
        .then(data => {
          updateCartBadges(data.cart_count, data.cart_total, data.cart_discount, data.delivery_charge, data.cart_grand_total, data.coupon_code);
          refreshCartDrawer();
        });
    }
  });

  document.getElementById('cartDrawerBody')?.addEventListener('click', (e) => {
    if (e.target.classList.contains('remove-link')) {
      e.preventDefault();
      const id = e.target.dataset.id;
      fetch(apiUrl('/ajax/remove_from_cart.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${encodeURIComponent(id)}`
      })
        .then(r => r.json())
        .then(data => {
          updateCartBadges(data.cart_count, data.cart_total, data.cart_discount, data.delivery_charge, data.cart_grand_total, data.coupon_code);
          refreshCartDrawer();
          showToast('Item removed');
        });
    }
  });

  // Initial badge sync on page load
  refreshCartDrawer();
});
