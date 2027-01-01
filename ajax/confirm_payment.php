<?php
// Handles the customer's UPI-paid confirmation or switch to cash on delivery.
// A UPI claim never marks an order as paid; an admin must verify the transfer.
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');

$orderId = (int)($_POST['order_id'] ?? 0);

// Both sides must be compared as the same type — lastInsertId() in
// place_order.php returns a string, so cast the session value to int here
// too, otherwise a valid order can be wrongly rejected as a mismatch.
$pendingOrderId = (int)($_SESSION['pending_upi_order_id'] ?? 0);

if (!$orderId || $pendingOrderId !== $orderId) {
    echo json_encode(['success' => false, 'message' => 'Order/session mismatch.']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    echo json_encode(['success' => false, 'message' => 'Order not found.']);
    exit;
}

if ($order['payment_method'] !== 'upi_qr' || $order['payment_status'] !== 'awaiting_verification') {
    echo json_encode(['success' => false, 'message' => 'This order is no longer waiting for payment confirmation.']);
    exit;
}

$action = $_POST['action'] ?? 'paid';
if ($action === 'cod') {
    $update = $pdo->prepare("UPDATE orders SET payment_method = 'cod', payment_status = 'pending' WHERE id = ? AND payment_method = 'upi_qr' AND payment_status = 'awaiting_verification'");
    $update->execute([$orderId]);
    if ($update->rowCount() !== 1) {
        echo json_encode(['success' => false, 'message' => 'This order could not be switched to COD. Please try again.']);
        exit;
    }

    send_order_alert(
        "Order #$orderId switched to Cash on Delivery",
        [
            "The customer switched order #$orderId from UPI to Cash on Delivery.",
            "",
            "Customer: {$order['customer_name']}",
            "Phone: {$order['phone']}",
            "Total due on delivery: " . SITE_CURRENCY . number_format($order['total_amount'], 2),
            "",
            "Collect cash from the customer when the order is delivered.",
        ]
    );
} elseif ($action === 'paid') {
    send_order_alert(
        "Payment claimed for order #$orderId - please verify",
        [
            "The customer says they've paid for order #$orderId via UPI QR.",
            "",
            "Customer: {$order['customer_name']}",
            "Phone: {$order['phone']}",
            "Total: " . SITE_CURRENCY . number_format($order['total_amount'], 2),
            "",
            "Please check your PhonePe/UPI app for a matching credit, then mark this order as Paid in admin/orders.php.",
        ]
    );
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid payment action.']);
    exit;
}

// Clear the cart and the pending-order marker now that checkout is done.
unset($_SESSION['cart'], $_SESSION['pending_upi_order_id']);

echo json_encode(['success' => true, 'order_id' => $orderId]);
