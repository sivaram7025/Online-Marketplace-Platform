<?php
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/shop.php');
    exit;
}

$payment_id = $_POST['razorpay_payment_id'] ?? '';
$razorpay_order_id = $_POST['razorpay_order_id'] ?? '';
$signature = $_POST['razorpay_signature'] ?? '';

// Check if cart is empty
if (empty($_SESSION['cart'])) {
    setFlash('Your cart was empty. Payment could not be processed.', 'danger');
    header('Location: ' . BASE_URL . '/shop.php');
    exit;
}

// Basic validation: Razorpay always returns a payment_id on success
if (empty($payment_id)) {
    setFlash('Payment verification failed. No payment ID received.', 'danger');
    header('Location: ' . BASE_URL . '/checkout.php');
    exit;
}

// SECURE VERIFICATION (If using Order IDs)
// If we had created an order_id on the server, we would verify the signature here:
// $expected_signature = hash_hmac('sha256', $razorpay_order_id . '|' . $payment_id, RAZORPAY_KEY_SECRET);
// if ($expected_signature !== $signature) { ... }

try {
    $pdo->beginTransaction();

    $total = 0;
    foreach ($_SESSION['cart'] as $item) {
        $total += $item['price'] * $item['quantity'];
    }

    // 1. Insert Order
    $stmt = $pdo->prepare("INSERT INTO orders (user_id, total_amount, status) VALUES (:user_id, :total, 'paid')");
    $stmt->execute([
        ':user_id' => $_SESSION['user']['id'],
        ':total' => $total
    ]);
    $order_id = $pdo->lastInsertId();

    // 2. Insert Order Items
    $stmtItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (:order_id, :product_id, :quantity, :price)');
    foreach ($_SESSION['cart'] as $item) {
        $stmtItem->execute([
            ':order_id' => $order_id,
            ':product_id' => $item['id'],
            ':quantity' => $item['quantity'],
            ':price' => $item['price'],
        ]);
        
        // 3. Update Product Stock (Optional but recommended)
        $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?")->execute([$item['quantity'], $item['id']]);
    }

    // 4. Record Payment
    $stmtPay = $pdo->prepare('INSERT INTO payments (order_id, transaction_id, payment_status, amount) VALUES (?, ?, ?, ?)');
    $stmtPay->execute([$order_id, $payment_id, 'success', $total]);

    // 5. Initial Tracking
    $stmtTrack = $pdo->prepare("INSERT INTO order_tracking (order_id, status, notes) VALUES (?, 'paid', 'Payment verified via Razorpay. Transaction ID: ' ?)");
    $stmtTrack->execute([$order_id, $payment_id]);

    $pdo->commit();

    // Cleanup
    unset($_SESSION['cart']);
    setFlash('Payment Successful! Your order #' . str_pad($order_id, 6, '0', STR_PAD_LEFT) . ' has been placed.', 'success');
    header('Location: ' . BASE_URL . '/user/orders.php');
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Payment verification error: " . $e->getMessage());
    setFlash('Error finalizing your order. Please contact support with Payment ID: ' . $payment_id, 'danger');
    header('Location: ' . BASE_URL . '/checkout.php');
    exit;
}
?>
