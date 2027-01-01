<?php
// Saves checkout orders before showing payment instructions so nothing is
// lost if the customer closes the tab before finishing payment.
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');

reconcile_cart_stock($pdo);
$cart = $_SESSION['cart'] ?? [];
if (empty($cart)) {
    echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
    exit;
}

$name    = trim($_POST['name'] ?? '');
$email   = trim($_POST['email'] ?? '');
$phone   = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');
$deliveryArea = trim($_POST['delivery_area'] ?? '');
$pincode = trim($_POST['pincode'] ?? '');
$customerNoteInput = $_POST['customer_note'] ?? '';
if (!is_string($customerNoteInput)) {
    echo json_encode(['success' => false, 'message' => 'The order note is invalid.']);
    exit;
}
$customerNote = trim($customerNoteInput);
$deliveryDate = trim($_POST['delivery_date'] ?? '');
$deliverySlot = trim($_POST['delivery_slot'] ?? '');

if ($name === '' || $email === '' || $phone === '' || $address === '') {
    echo json_encode(['success' => false, 'message' => 'Please fill in all delivery details.']);
    exit;
}

if (!is_serviceable_delivery_area($deliveryArea, $pincode)) {
    echo json_encode(['success' => false, 'message' => 'Sorry, we do not deliver to your area yet']);
    exit;
}

$customerNoteLength = preg_match_all('/./us', $customerNote);
if ($customerNoteLength === false || $customerNoteLength > 500) {
    echo json_encode(['success' => false, 'message' => 'Order notes must be 500 characters or fewer.']);
    exit;
}

if ($deliveryDate === '' || $deliverySlot === '') {
    echo json_encode(['success' => false, 'message' => 'Please choose a delivery date and time slot.']);
    exit;
}

// Never trust a client-sent date — reject anything before today so no one
// can request delivery in the past via a tampered request.
$today = date('Y-m-d');
if ($deliveryDate < $today) {
    echo json_encode(['success' => false, 'message' => 'Delivery date cannot be in the past.']);
    exit;
}

// Recalculate total on the server — never trust a client-sent amount.
// Re-validate any applied coupon fresh here too, rather than trusting
// whatever was computed when it was first applied.
$subtotal = cart_total();
$cart = $_SESSION['cart'] ?? [];
$deliveryCharge = get_delivery_charge($subtotal);

$couponCode = null;
$discountAmount = 0;
if (!empty($_SESSION['applied_coupon_code'])) {
    $couponCheck = validate_coupon($pdo, $_SESSION['applied_coupon_code'], $subtotal);
    if ($couponCheck['valid']) {
        $couponCode = $couponCheck['offer']['coupon_code'];
        $discountAmount = $couponCheck['discount'];
        if ($couponCheck['free_delivery']) $deliveryCharge = 0;
    }
}

$total = $subtotal - $discountAmount + $deliveryCharge;

// If the person is logged in, tie the order to their account so it shows
// up in "My Orders". Guests can still check out fine — customer_id is
// simply left null for them.
$customerId = $_SESSION['customer_id'] ?? null;
$customer = current_customer();
$customerType = $customer['customer_type'] ?? 'retail';

// Never trust a client-sent payment method without checking the supported
// choices and any account-specific restrictions server-side.
$requestedPayment = $_POST['payment_method'] ?? 'upi_qr';
if (!in_array($requestedPayment, ['upi_qr', 'cod', 'credit'], true)) {
    echo json_encode(['success' => false, 'message' => 'Please choose a valid payment method.']);
    exit;
}
$isCreditOrder = false;
$isCodOrder = $requestedPayment === 'cod';
if ($requestedPayment === 'credit') {
    if (!$customer || !in_array($customerType, ['hotel', 'shop'], true) || (float)$customer['credit_limit'] <= 0) {
        echo json_encode(['success' => false, 'message' => 'Credit billing is not available for this account.']);
        exit;
    }
    $balance = get_customer_balance($pdo, $customer['id']);
    if ($balance + $total > (float)$customer['credit_limit']) {
        echo json_encode(['success' => false, 'message' => 'This order would exceed your available credit limit (available: ' . SITE_CURRENCY . number_format(max(0, $customer['credit_limit'] - $balance), 2) . ').']);
        exit;
    }
    $isCreditOrder = true;
}

// Resolve which dark store this order belongs to BEFORE the stock
// transaction starts (not after, like dispatch_order_to_dark_store() used
// to do) — per_store-mode products need to know the target store at the
// exact moment stock gets deducted, not later. Geocoding failure here is
// still non-fatal: the site's default store coordinates are used to choose
// a stocked fulfillment store when this basket includes per-store products.
$geo = geocode_address($address . ', ' . $pincode);
$darkStoreId = null;
$etaMinutes = null;
if ($geo) {
    $nearestStore = find_nearest_dark_store($pdo, $geo['lat'], $geo['lng']);
    if ($nearestStore) {
        $darkStoreId = (int)$nearestStore['id'];
        $eta = estimate_delivery_eta($nearestStore['lat'], $nearestStore['lng'], $geo['lat'], $geo['lng']);
        $etaMinutes = $eta['total_minutes'];
    }
}

// Storefront stock for per-store products is the sum across every store.
// Prefer the nearest store that can fulfill the complete per-store portion
// of this basket, rather than failing just because the nearest store is out.
$cartProductIds = array_values(array_unique(array_map(
    static fn(array $item): int => (int)($item['id'] ?? 0),
    $cart
)));
$cartProductIds = array_values(array_filter($cartProductIds, static fn(int $id): bool => $id > 0));
$perStoreRequirements = [];
if ($cartProductIds) {
    $productPlaceholders = implode(',', array_fill(0, count($cartProductIds), '?'));
    $cartProductsStmt = $pdo->prepare(
        "SELECT id, name, unit, stock_mode FROM vegetables WHERE id IN ($productPlaceholders)"
    );
    $cartProductsStmt->execute($cartProductIds);
    $cartProducts = [];
    foreach ($cartProductsStmt->fetchAll() as $cartProduct) {
        $cartProducts[(int)$cartProduct['id']] = $cartProduct;
    }

    foreach ($cart as $item) {
        $productId = (int)($item['id'] ?? 0);
        $product = $cartProducts[$productId] ?? null;
        if (!$product || ($product['stock_mode'] ?? 'shared') !== 'per_store') {
            continue;
        }

        $baseQty = (float)($item['qty'] ?? 0);
        $unitLabel = trim((string)($item['unit'] ?? ''));
        if ($unitLabel !== '') {
            try {
                $unitFraction = size_fraction_of_base_unit($unitLabel, $product['unit'] ?? 'kg');
                if ($unitFraction !== null && $unitFraction > 0) {
                    $baseQty = round($baseQty * $unitFraction, 4);
                }
            } catch (Throwable $e) {
                // Match the checkout deduction behavior for unsupported labels.
            }
        }

        if (!isset($perStoreRequirements[$productId])) {
            $perStoreRequirements[$productId] = ['name' => $product['name'], 'quantity' => 0.0];
        }
        $perStoreRequirements[$productId]['quantity'] += $baseQty;
    }
}

if ($perStoreRequirements) {
    $stores = $pdo->query("SELECT id, lat, lng FROM dark_stores WHERE is_active = 1")->fetchAll();
    $originLat = $geo['lat'] ?? STORE_LAT;
    $originLng = $geo['lng'] ?? STORE_LNG;
    usort($stores, static function (array $left, array $right) use ($originLat, $originLng): int {
        $leftDistance = haversine_km($left['lat'], $left['lng'], $originLat, $originLng);
        $rightDistance = haversine_km($right['lat'], $right['lng'], $originLat, $originLng);
        return $leftDistance <=> $rightDistance;
    });

    $perStoreProductIds = array_keys($perStoreRequirements);
    $perStorePlaceholders = implode(',', array_fill(0, count($perStoreProductIds), '?'));
    $inventoryStmt = $pdo->prepare(
        "SELECT vegetable_id, stock FROM store_inventory
         WHERE dark_store_id = ? AND vegetable_id IN ($perStorePlaceholders)"
    );
    $selectedStore = null;
    foreach ($stores as $store) {
        $inventoryStmt->execute(array_merge([(int)$store['id']], $perStoreProductIds));
        $availableByProduct = [];
        foreach ($inventoryStmt->fetchAll() as $inventoryRow) {
            $availableByProduct[(int)$inventoryRow['vegetable_id']] = (float)$inventoryRow['stock'];
        }

        $canFulfillBasket = true;
        foreach ($perStoreRequirements as $productId => $requirement) {
            if (($availableByProduct[$productId] ?? 0) < $requirement['quantity']) {
                $canFulfillBasket = false;
                break;
            }
        }
        if ($canFulfillBasket) {
            $selectedStore = $store;
            break;
        }
    }

    if (!$selectedStore) {
        echo json_encode([
            'success' => false,
            'message' => 'Stock is not available for some items in your basket. Please update your basket and try again.',
        ]);
        exit;
    }

    $darkStoreId = (int)$selectedStore['id'];
    if ($geo) {
        $eta = estimate_delivery_eta($selectedStore['lat'], $selectedStore['lng'], $geo['lat'], $geo['lng']);
        $etaMinutes = $eta['total_minutes'];
    }
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("INSERT INTO orders
        (customer_id, customer_name, email, phone, address, delivery_pincode, delivery_area, customer_note, address_lat, address_lng, delivery_date, delivery_slot, total_amount, coupon_code, discount_amount, payment_method, payment_status, order_status, dark_store_id, eta_minutes, customer_type)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'placed', ?, ?, ?)");
    $paymentMethod = $isCreditOrder ? 'credit' : ($isCodOrder ? 'cod' : 'upi_qr');
    $paymentStatus = $isCreditOrder || $isCodOrder ? 'pending' : 'awaiting_verification';
    $stmt->execute([$customerId, $name, $email, $phone, $address, $pincode, $deliveryArea, $customerNote !== '' ? $customerNote : null, $geo['lat'] ?? null, $geo['lng'] ?? null, $deliveryDate, $deliverySlot, $total, $couponCode, $discountAmount, $paymentMethod, $paymentStatus, $darkStoreId, $etaMinutes, $customerType]);
    $orderId = $pdo->lastInsertId();

    $itemStmt  = $pdo->prepare("INSERT INTO order_items (order_id, vegetable_id, vegetable_variant_id, variant_label, name, price, quantity, subtotal, cost_price)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $lockStmt = $pdo->prepare("SELECT id, name, unit, stock, cost_price FROM vegetables WHERE id = ? FOR UPDATE");
    $movementStmt = $pdo->prepare("INSERT INTO inventory_movements (vegetable_id,movement_type,quantity,reference_id,notes) VALUES (?,'sale',?,?,?)");

    $itemLines = [];
    foreach ($cart as $item) {
        $lockStmt->execute([(int)$item['id']]);
        $product = $lockStmt->fetch();
        if (!$product) {
            throw new RuntimeException('Insufficient stock for ' . ($item['name'] ?? 'an item') . '.');
        }

        $baseQty = (float)($item['qty'] ?? 0);
        $unitLabel = trim((string)($item['unit'] ?? ''));
        $unitFraction = null;
        if ($unitLabel !== '') {
            try { $unitFraction = size_fraction_of_base_unit($unitLabel, $product['unit'] ?? 'kg'); } catch (Throwable $e) { $unitFraction = null; }
        }
        if ($unitFraction !== null && $unitFraction > 0) {
            $baseQty = round((float)$item['qty'] * $unitFraction, 4);
        }

        $lineSubtotal = $item['price'] * $item['qty'];
        $variantId = $item['variant_id'] ?? null;
        $itemStmt->execute([
            $orderId,
            $item['id'],
            $variantId,
            $variantId ? $item['unit'] : null,
            $item['name'],
            $item['price'],
            $item['qty'],
            $lineSubtotal,
            $product['cost_price'],
        ]);

        // apply_stock_delta() deducts from store_inventory for a
        // per_store-mode product (using the $darkStoreId resolved above)
        // or the shared vegetables.stock column otherwise, atomically
        // rejecting the change if there isn't actually enough left.
        if (!apply_stock_delta($pdo, (int)$item['id'], -$baseQty, $darkStoreId)) {
            throw new RuntimeException('Stock is no longer available for some items. Please update your basket and try again.');
        }

        $movementStmt->execute([(int)$item['id'], -(float)$baseQty, $orderId, 'Online checkout']);
        $unitSuffix = $variantId ? '' : ' ' . $item['unit'];
        $itemLines[] = "  - {$item['name']} x {$item['qty']}{$unitSuffix} = " . SITE_CURRENCY . number_format($lineSubtotal, 2);
    }

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Could not save order: ' . $e->getMessage()]);
    exit;
}

// Credit ("Bill Me Later") orders go straight onto the customer's running
// ledger as money owed — there's no separate payment-confirmation step
// like the UPI QR flow, since no money changed hands yet.
if ($isCreditOrder) {
    record_ledger_entry($pdo, $customer['id'], 'order', $total, $orderId, "Order #$orderId", null);
}

// dark_store_id/eta_minutes/address_lat/address_lng were already resolved
// and saved above, so there's no need to call dispatch_order_to_dark_store()
// here too — doing so would just re-geocode the same address a second time.

// Hand this order to the least-busy packer at the resolved store right
// away, instead of making an admin pick someone from a dropdown manually.
auto_assign_picker_for_order($pdo, $orderId, $darkStoreId);

// The coupon (if any) has now been spent on this order — clear it so it
// doesn't silently carry over onto whatever the person orders next.
unset($_SESSION['applied_coupon_code']);

// Remember the UPI order tied to this browser session so confirmation
// cannot be used to tamper with another order.
if (!$isCreditOrder && !$isCodOrder) {
    $_SESSION['pending_upi_order_id'] = $orderId;
} else {
    unset($_SESSION['pending_upi_order_id']);
}

// Let this browser session track this order's live location later,
// without needing to type in a phone number to prove ownership
// (useful for guest checkouts that never log in).
if (!isset($_SESSION['guest_order_access']) || !is_array($_SESSION['guest_order_access'])) {
    $_SESSION['guest_order_access'] = [];
}
$_SESSION['guest_order_access'][] = $orderId;

// Alert the admin as soon as the order is placed.
send_order_alert(
    $isCreditOrder
        ? "New B2B order #$orderId - on credit"
        : ($isCodOrder ? "New order #$orderId - Cash on Delivery" : "New order #$orderId - awaiting UPI payment"),
    array_filter(array_merge([
        $isCreditOrder
            ? "A new Hotel/Shop order was placed on " . SITE_NAME . " on credit (Bill Me Later)."
            : ($isCodOrder
                ? "A new order was placed on " . SITE_NAME . " with Cash on Delivery."
                : "A new order was placed on " . SITE_NAME . " and is awaiting UPI payment confirmation."),
        "",
        "Order #: $orderId",
        "Customer: $name",
        "Phone: $phone",
        "Email: $email",
        "Address: $address",
        "Delivery: " . date('d M Y', strtotime($deliveryDate)) . ", $deliverySlot",
        "Subtotal: " . SITE_CURRENCY . number_format($subtotal, 2),
        $couponCode ? "Coupon: $couponCode (-" . SITE_CURRENCY . number_format($discountAmount, 2) . ")" : null,
        "Delivery charge: " . ($deliveryCharge > 0 ? SITE_CURRENCY . number_format($deliveryCharge, 2) : 'FREE'),
        "Total: " . SITE_CURRENCY . number_format($total, 2),
        "",
        "Items:",
    ], $itemLines, [
        "",
        $isCreditOrder
            ? "This order is billed on credit — check admin/b2b_ledger.php for the updated balance."
            : ($isCodOrder
                ? "Collect cash from the customer when the order is delivered."
                : "Check admin/orders.php once the customer confirms payment, and verify the UPI transaction before marking it paid."),
    ]), fn($line) => $line !== null)
);

if ($isCodOrder) {
    unset($_SESSION['cart']);
}

echo json_encode([
    'success'  => true,
    'order_id' => $orderId,
    'amount'   => $total,
    'credit'   => $isCreditOrder,
    'cod'      => $isCodOrder,
]);
