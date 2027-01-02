<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');

if (!empty($_POST['remove'])) {
    unset($_SESSION['applied_coupon_code']);
    $subtotal = cart_total();
    $totals = get_cart_offer_totals($pdo, $subtotal);
    echo json_encode([
        'success' => true,
        'applied' => false,
        'subtotal' => $subtotal,
        'discount' => $totals['discount'],
        'delivery_charge' => $totals['delivery_charge'],
        'total' => $totals['total'],
    ]);
    exit;
}

$codeInput = $_POST['code'] ?? '';
if (!is_string($codeInput)) {
    echo json_encode(['success' => false, 'message' => 'Invalid coupon code.']);
    exit;
}
$code = trim($codeInput);
$subtotal = cart_total();

$result = validate_coupon($pdo, $code, $subtotal);

if (!$result['valid']) {
    echo json_encode(['success' => false, 'message' => $result['message']]);
    exit;
}

$_SESSION['applied_coupon_code'] = strtoupper($code);
$totals = get_cart_offer_totals($pdo, $subtotal);

echo json_encode([
    'success' => true,
    'applied' => true,
    'coupon_code' => strtoupper($code),
    'offer_title' => $result['offer']['title'],
    'subtotal' => $subtotal,
    'discount' => $totals['discount'],
    'free_delivery' => $totals['delivery_charge'] === 0,
    'delivery_charge' => $totals['delivery_charge'],
    'total' => $totals['total'],
]);
