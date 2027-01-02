<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');

$key = preg_replace('/[^0-9\-]/', '', $_POST['id'] ?? '');
unset($_SESSION['cart'][$key]);

$cartSubtotal = cart_total();
$cartOfferTotals = get_cart_offer_totals($pdo, $cartSubtotal);
echo json_encode([
    'success'    => true,
    'cart_count' => cart_count(),
    'cart_total' => number_format($cartSubtotal, 2),
    'cart_discount' => $cartOfferTotals['discount'],
    'delivery_charge' => $cartOfferTotals['delivery_charge'],
    'cart_grand_total' => $cartOfferTotals['total'],
    'coupon_code' => $cartOfferTotals['coupon']['offer']['coupon_code'] ?? null,
]);
