<?php
// update_delivery_status.php
session_start();
require_once "connection.php";

/* 1. SECURITY CHECK */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header("Location: login.php");
    exit;
}

/* 2. VALIDATE INPUT */
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    $_SESSION['error'] = "Invalid request method.";
    header("Location: staff-dashboard.php");
    exit;
}

if (!isset($_POST['delivery_id']) || !isset($_POST['new_status'])) {
    $_SESSION['error'] = "Missing required fields.";
    header("Location: staff-dashboard.php");
    exit;
}

$delivery_id = (int)$_POST['delivery_id'];
$new_status = trim($_POST['new_status']);
$staff_id = $_SESSION['user_id'];

/* 3. VALIDATE STATUS VALUE */
$allowed_statuses = ['out_for_delivery', 'delivered'];
if (!in_array($new_status, $allowed_statuses)) {
    $_SESSION['error'] = "Invalid status value.";
    header("Location: staff-dashboard.php");
    exit;
}

/* 4. VERIFY STAFF OWNS THIS DELIVERY */
$verify_sql = "SELECT delivery_id, order_id FROM delivery_orders 
               WHERE delivery_id = ? AND user_id = ?";
$verify_stmt = $conn->prepare($verify_sql);
$verify_stmt->bind_param("ii", $delivery_id, $staff_id);
$verify_stmt->execute();
$verify_result = $verify_stmt->get_result();

if ($verify_result->num_rows === 0) {
    $_SESSION['error'] = "You are not authorized to update this delivery.";
    header("Location: staff-dashboard.php");
    exit;
}

$delivery_data = $verify_result->fetch_assoc();
$order_id = $delivery_data['order_id'];
$verify_stmt->close();

/* 5. UPDATE DELIVERY STATUS AND ORDER STATUS */
try {
    $conn->begin_transaction();
    
    // Update delivery status
    $update_sql = "UPDATE delivery_orders 
                   SET delivery_status = ?, 
                       delivery_time = NOW()
                   WHERE delivery_id = ? AND user_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("sii", $new_status, $delivery_id, $staff_id);
    
    if (!$update_stmt->execute()) {
        throw new Exception("Failed to update delivery status: " . $update_stmt->error);
    }
    
    // If status is 'delivered', also update the order status to 'completed'
    if ($new_status === 'delivered') {
        // Update order status
        $update_order_sql = "UPDATE orders SET status = 'completed' WHERE order_id = ?";
        $update_order_stmt = $conn->prepare($update_order_sql);
        $update_order_stmt->bind_param("i", $order_id);
        
        if (!$update_order_stmt->execute()) {
            throw new Exception("Failed to update order status: " . $update_order_stmt->error);
        }
        $update_order_stmt->close();
    }
    
    $conn->commit();
    
    $_SESSION['success'] = "Delivery status updated successfully!";
    
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['error'] = "Error: " . $e->getMessage();
}

/* 6. REDIRECT BACK TO STAFF DASHBOARD */
header("Location: staff-dashboard.php");
exit;
?>