<?php

// Include the database connection file
include_once 'connection.php';

// Check if the user ID is provided in the URL
if (isset($_GET['user_id']) && !empty($_GET['user_id'])) {
    // Sanitize the input to prevent SQL injection
    $user_id = $conn->real_escape_string($_GET['user_id']);

    // Start a transaction to ensure all or none of the queries are executed
    $conn->begin_transaction();
    $success = true;

    try {
        // First, delete related records from the `reservations` table
        $sql_reservations = "DELETE FROM reservations WHERE user_id = '$user_id'";
        if (!$conn->query($sql_reservations)) {
            $success = false;
        }

       
        $sql_orders = "DELETE FROM orders WHERE user_id = '$user_id'";
        if (!$conn->query($sql_orders)) {
            $success = false;
        }

        // Finally, delete the user from the `users` table
        $sql_users = "DELETE FROM users WHERE user_id = '$user_id'";
        if (!$conn->query($sql_users)) {
            $success = false;
        }

        // Commit or rollback the transaction based on success
        if ($success) {
            $conn->commit();
            echo "User with ID: " . htmlspecialchars($user_id) . " deleted successfully.";
        } else {
            $conn->rollback();
            echo "Error: Could not delete the user.";
        }

    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        echo "Error: " . $e->getMessage();
    }

} else {
    echo "Error: No user ID specified.";
}


$conn->close();


?>
