<?php
// Start a session to check user's role
session_start();

// Redirect if the user is not an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Include the database connection file
include_once 'connection.php';

// Check if the item ID is provided in the URL
if (isset($_GET['item_id']) && !empty($_GET['item_id'])) {
    $item_id = intval($_GET['item_id']);

    // Start a transaction for data integrity
    $conn->begin_transaction();
    $success = true;

    try {
        // First, get the photo path to delete the file later
        $sql_get_photo = "SELECT photo FROM menu WHERE item_id = ?";
        if ($stmt_photo = $conn->prepare($sql_get_photo)) {
            $stmt_photo->bind_param("i", $item_id);
            $stmt_photo->execute();
            $result = $stmt_photo->get_result();
            $row = $result->fetch_assoc();
            $photo_path = $row['photo'];
            $stmt_photo->close();
        } else {
            throw new Exception("Error preparing photo fetch query.");
        }

        // Delete related records from `order_items` first due to foreign key constraints
        $sql_delete_order_items = "DELETE FROM order_items WHERE item_id = ?";
        if ($stmt_order_items = $conn->prepare($sql_delete_order_items)) {
            $stmt_order_items->bind_param("i", $item_id);
            if (!$stmt_order_items->execute()) {
                $success = false;
            }
            $stmt_order_items->close();
        } else {
            $success = false;
        }

        if ($success) {
            // Then, delete the menu item from the `menu` table
            $sql_delete_menu = "DELETE FROM menu WHERE item_id = ?";
            if ($stmt_menu = $conn->prepare($sql_delete_menu)) {
                $stmt_menu->bind_param("i", $item_id);
                if (!$stmt_menu->execute()) {
                    $success = false;
                }
                $stmt_menu->close();
            } else {
                $success = false;
            }
        }

        if ($success) {
            $conn->commit();
            // Delete the physical image file
            if (!empty($photo_path) && file_exists($photo_path)) {
                unlink($photo_path);
            }
            // Redirect with success message
            header("Location: admindashboard.php?tab=menu&message=Menu item deleted successfully.");
            exit();
        } else {
            $conn->rollback();
            throw new Exception("Error during transaction: Menu item could not be deleted.");
        }

    } catch (Exception $e) {
        $conn->rollback();
        // Redirect with error message
        header("Location: admindashboard.php?tab=menu&message=" . urlencode("Error: " . $e->getMessage()));
        exit();
    }

} else {
    // Redirect with error message if no ID is provided
    header("Location: admindashboard.php?tab=menu&message=" . urlencode("Error: No menu item specified for deletion."));
    exit();
}

$conn->close();
?>