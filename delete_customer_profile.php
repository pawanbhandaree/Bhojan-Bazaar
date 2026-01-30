<?php
session_start();
include_once 'connection.php'; // Assumes $conn is established here

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_delete'])) {
    
    // Start Transaction to ensure all or nothing happens
    $conn->begin_transaction();

    try {
        // --- 1. Find all order IDs for the user ---
        $sql_get_orders = "SELECT order_id FROM orders WHERE user_id = ?";
        $stmt_get_orders = $conn->prepare($sql_get_orders);
        $stmt_get_orders->bind_param("i", $user_id);
        $stmt_get_orders->execute();
        $result_orders = $stmt_get_orders->get_result();
        $order_ids = [];
        while ($row = $result_orders->fetch_assoc()) {
            $order_ids[] = $row['order_id'];
        }
        $stmt_get_orders->close();

        // --- 2. Delete dependent records related to Orders (Bills, Order_Items, Delivery_Orders) ---
        if (!empty($order_ids)) {
            // Prepare IN clause for dependent tables
            $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
            $bind_types = str_repeat('i', count($order_ids));
            
            // Delete from Bills
            $sql_delete_bills = "DELETE FROM bills WHERE order_id IN ($placeholders)";
            $stmt_delete_bills = $conn->prepare($sql_delete_bills);
            $stmt_delete_bills->bind_param($bind_types, ...$order_ids);
            $stmt_delete_bills->execute();
            $stmt_delete_bills->close();
            
            // Delete from Delivery Orders (if you have this table)
            $sql_delete_delivery = "DELETE FROM delivery_orders WHERE order_id IN ($placeholders)";
            $stmt_delete_delivery = $conn->prepare($sql_delete_delivery);
            $stmt_delete_delivery->bind_param($bind_types, ...$order_ids);
            $stmt_delete_delivery->execute();
            $stmt_delete_delivery->close();
            
            // Delete from Order Items
            $sql_delete_items = "DELETE FROM order_items WHERE order_id IN ($placeholders)";
            $stmt_delete_items = $conn->prepare($sql_delete_items);
            $stmt_delete_items->bind_param($bind_types, ...$order_ids);
            $stmt_delete_items->execute();
            $stmt_delete_items->close();
        }

        // --- 3. Delete main dependent records (Orders and Reservations) ---
        $sql_delete_orders = "DELETE FROM orders WHERE user_id = ?";
        $stmt_delete_orders = $conn->prepare($sql_delete_orders);
        $stmt_delete_orders->bind_param("i", $user_id);
        $stmt_delete_orders->execute();
        $stmt_delete_orders->close();

        $sql_delete_reservations = "DELETE FROM reservations WHERE user_id = ?";
        $stmt_delete_reservations = $conn->prepare($sql_delete_reservations);
        $stmt_delete_reservations->bind_param("i", $user_id);
        $stmt_delete_reservations->execute();
        $stmt_delete_reservations->close();

        // --- 4. Delete User Profile ---
        $sql_delete_user = "DELETE FROM users WHERE user_id = ?";
        $stmt_delete_user = $conn->prepare($sql_delete_user);
        $stmt_delete_user->bind_param("i", $user_id);
        $stmt_delete_user->execute();
        
        if ($stmt_delete_user->affected_rows === 0) {
            // If the user wasn't deleted, something is wrong, roll back
            throw new Exception("Error: User record not found or could not be deleted.");
        }
        $stmt_delete_user->close();

        // Commit the transaction
        $conn->commit();

        // --- Success: Destroy session and redirect to the home page ---
        session_unset();
        session_destroy();
        header("Location: index.php?status=profile_deleted"); // Redirect to homepage
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $message = "A critical error occurred while deleting the profile. Error: " . $e->getMessage();
        $message_type = 'error';
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $message = "Database error during deletion. Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Profile</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap');
        :root {
            --primary-color: #4a90e2; --bg-color: #f0f4f8; --card-bg: #ffffff;
            --text-color: #333; --light-text: #666; --error-color: #dc3545;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif; background-color: var(--bg-color);
            color: var(--text-color); line-height: 1.6; display: flex;
            justify-content: center; align-items: center; min-height: 100vh;
        }
        .container { width: 100%; max-width: 500px; }
        .card {
            background-color: var(--card-bg); padding: 2rem;
            border-radius: 12px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        h2 { font-weight: 700; color: var(--error-color); margin-bottom: 0.5rem; }
        .warning-text {
            color: var(--error-color); margin-bottom: 2rem;
            font-size: 1.1rem; font-weight: 600;
        }
        .message { padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-weight: 600; text-align: center; }
        .message.error { background-color: #f8d7da; color: var(--error-color); border: 1px solid var(--error-color); }

        .btn {
            display: block; width: 100%; padding: 0.75rem 1.5rem; border: none;
            border-radius: 8px; font-size: 1rem; font-weight: 600; cursor: pointer;
            margin-top: 1.5rem; transition: background-color 0.2s, transform 0.2s;
            text-decoration: none;
        }
        .btn-danger { background-color: var(--error-color); color: white; }
        .btn-danger:hover { background-color: #c0392b; transform: translateY(-2px); }
        .btn-secondary { background-color: var(--light-text); color: white; margin-top: 1rem; }
        .btn-secondary:hover { background-color: #555; transform: translateY(-2px); }

    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <h2>Delete Your Profile</h2>
            
            <?php if (!empty($message)): ?>
                <p class="message <?= htmlspecialchars($message_type) ?>">
                    <?= htmlspecialchars($message) ?>
                </p>
            <?php else: ?>
                <p class="warning-text">
                    This action is **permanent** and irreversible. <br>
                    All your orders, reservations, and profile data will be erased.
                </p>
                <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>" method="post">
                    <input type="hidden" name="confirm_delete" value="1">
                    <button type="submit" class="btn btn-danger">
                        I Understand, Delete My Account
                    </button>
                </form>
                <a href="userdashboard.php" class="btn btn-secondary">Cancel and Go Back</a>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>