<?php
// =========================================================================
// PHP LOGIC: SESSION, CONNECTION, AND PROFILE DELETION
// =========================================================================
session_start();

// 1. Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}


include_once 'connection.php'; 

$user_id = $_SESSION['user_id'];
$message = '';
$success = false;



try {
    // Start transaction for atomic deletion
    $conn->begin_transaction();

    // A. Delete order-related dependencies:
    
    // A1. Find all order_ids belonging to this user
    $order_ids = [];
    $stmt_fetch_orders = $conn->prepare("SELECT order_id FROM orders WHERE user_id = ?");
    $stmt_fetch_orders->bind_param("i", $user_id);
    $stmt_fetch_orders->execute();
    $result_orders = $stmt_fetch_orders->get_result();
    while ($row = $result_orders->fetch_assoc()) {
        $order_ids[] = $row['order_id'];
    }
    $stmt_fetch_orders->close();
    
    if (!empty($order_ids)) {
        $in_clause = implode(',', array_fill(0, count($order_ids), '?'));
        $types = str_repeat('i', count($order_ids));
        
        // A2. Delete records in 'bills' (References orders)
        $stmt_delete_bills = $conn->prepare("DELETE FROM bills WHERE order_id IN ($in_clause)");
        call_user_func_array([$stmt_delete_bills, 'bind_param'], array_merge([$types], $order_ids));
        $stmt_delete_bills->execute();
        $stmt_delete_bills->close();

        // A3. Delete records in 'delivery_orders' (References orders)
        $stmt_delete_do = $conn->prepare("DELETE FROM delivery_orders WHERE order_id IN ($in_clause)");
        call_user_func_array([$stmt_delete_do, 'bind_param'], array_merge([$types], $order_ids));
        $stmt_delete_do->execute();
        $stmt_delete_do->close();

        // A4. Delete records in 'order_items' (References orders)
        $stmt_delete_oi = $conn->prepare("DELETE FROM order_items WHERE order_id IN ($in_clause)");
        call_user_func_array([$stmt_delete_oi, 'bind_param'], array_merge([$types], $order_ids));
        $stmt_delete_oi->execute();
        $stmt_delete_oi->close();

        // A5. Delete records in 'orders' (References users)
        $stmt_delete_orders = $conn->prepare("DELETE FROM orders WHERE user_id = ?");
        $stmt_delete_orders->bind_param("i", $user_id);
        $stmt_delete_orders->execute();
        $stmt_delete_orders->close();
    }
    
    // B. Delete reservations (References users)
    $stmt_delete_reservations = $conn->prepare("DELETE FROM reservations WHERE user_id = ?");
    $stmt_delete_reservations->bind_param("i", $user_id);
    $stmt_delete_reservations->execute();
    $stmt_delete_reservations->close();

    // C. Delete the user profile itself
    $stmt_delete_user = $conn->prepare("DELETE FROM users WHERE user_id = ?");
    $stmt_delete_user->bind_param("i", $user_id);

    if ($stmt_delete_user->execute()) {
        $success = true;
        $message = "Your profile and all associated data have been successfully deleted.";
        $stmt_delete_user->close();
    } else {
        throw new Exception("Error deleting user: " . $conn->error);
    }

    // Commit transaction if all deletions succeeded
    $conn->commit();

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    $message = "Failed to delete profile due to a system error. Please contact support. Error: " . $e->getMessage();
}


// 3. Final steps: Session cleanup and redirect
if ($success) {
    // Clear all session variables
    $_SESSION = array();

    // Destroy the session
    session_destroy();
    
    // Redirect to login page
    header("Location: login.php?deleted=true");
    exit();
}

// Close the database connection (only if it wasn't closed by error)
if (isset($conn) && $conn) {
    $conn->close();
}

// If the script reaches here with an error, display it (highly unlikely as it should redirect on success)
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Deletion Error</title>
    <link rel="stylesheet" href="styles/admindashboard.css"> 
    <style>
        .error-container {
            max-width: 600px;
            margin: 100px auto;
            padding: 30px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .error-container h2 { color: #dc3545; }
        .error-container p { font-size: 1.1em; }
    </style>
</head>
<body>
    <div class="error-container">
        <h2>❌ Profile Deletion Failed</h2>
        <p><?= htmlspecialchars($message) ?></p>
        <p>Please return to the dashboard and try again, or contact the system administrator.</p>
        <a href="admindashboard.php" class="edit-btn" style="background-color: #0d6efd;">Go to Dashboard</a>
    </div>
</body>
</html>