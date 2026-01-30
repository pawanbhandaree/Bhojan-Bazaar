<?php
// success.php
session_start();
include_once '../connection.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

// Get Khalti callback parameters
$pidx = $_GET['pidx'] ?? '';
$transaction_id = $_GET['transaction_id'] ?? '';
$amount = isset($_GET['amount']) ? ($_GET['amount'] / 100) : 0; // Convert from paisa
$status = $_GET['status'] ?? '';

// Get payment ID from session
$payment_id = $_SESSION['current_payment_id'] ?? 0;
$order_ids = $_SESSION['current_order_ids'] ?? [];
$expected_amount = $_SESSION['current_payment_amount'] ?? 0;

if (!$payment_id || empty($order_ids) || $expected_amount <= 0) {
    die("Invalid payment session data");
}

// Verify payment amount matches
if (abs($amount - $expected_amount) > 1) {
    die("Payment amount mismatch");
}

$conn->begin_transaction();

try {
    // Update payment record
    $payment_status = ($status === 'Completed') ? 'completed' : 'failed';
    
    $sql_update = "UPDATE payments 
                  SET pidx = ?, 
                      transaction_id = ?,
                      status = ?,
                      amount = ?
                  WHERE payment_id = ? AND user_id = ?";
    
    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bind_param("sssdii", 
        $pidx, 
        $transaction_id, 
        $payment_status, 
        $amount, 
        $payment_id, 
        $_SESSION['user_id']
    );
    
    if (!$stmt_update->execute()) {
        throw new Exception("Failed to update payment record: " . $stmt_update->error);
    }
    
    // Only update orders if payment was successful
    if ($payment_status === 'completed') {
        foreach ($order_ids as $order_id) {
            // Update order status
            $sql_order = "UPDATE orders SET status = 'paid' 
                         WHERE order_id = ? AND user_id = ?";
            $stmt_order = $conn->prepare($sql_order);
            $stmt_order->bind_param("ii", $order_id, $_SESSION['user_id']);
            
            if (!$stmt_order->execute()) {
                throw new Exception("Failed to update order #$order_id: " . $stmt_order->error);
            }
            
            // Update delivery order status if it exists
            $sql_delivery = "UPDATE delivery_orders SET delivery_status = 'paid' 
                            WHERE order_id = ?";
            $stmt_delivery = $conn->prepare($sql_delivery);
            $stmt_delivery->bind_param("i", $order_id);
            $stmt_delivery->execute(); // Don't throw error if no delivery order exists
            $stmt_delivery->close();
        }
    }
    
    $conn->commit();
    
    // Clear session variables
    unset($_SESSION['current_payment_id']);
    unset($_SESSION['current_order_ids']);
    unset($_SESSION['current_payment_amount']);
    
    // Store for receipt
    $_SESSION['last_payment_id'] = $payment_id;
    
    // Redirect to receipt
    header("Location: ../bill.php?payment_id=" . $payment_id);
    exit();
    
} catch (Exception $e) {
    $conn->rollback();
    
    // Log the error
    error_log("Payment processing error: " . $e->getMessage());
    
    // Redirect to error page
    header("Location: ../customer-dashboard.php?payment_error=1");
    exit();
}
?>