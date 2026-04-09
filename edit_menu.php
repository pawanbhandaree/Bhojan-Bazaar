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

$message = '';

// Check if an item ID is provided
if (!isset($_GET['item_id']) || empty($_GET['item_id'])) {
    $message = "Error: No menu item specified.";
    header("Location: admin-dashboard.php?tab=menu&message=" . urlencode($message));
    exit();
} else {
    $item_id = intval($_GET['item_id']);

    // Handle form submission for updating the menu item
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $name = $_POST['name'];
        $description = $_POST['description'];
        $price = $_POST['price'];
        $oldprice = $_POST['oldprice'];
        $category = $_POST['category'];
        $available = isset($_POST['available']) ? 1 : 0;
        $photo_path = $_POST['current_photo']; // Get the current photo path

        // Handle new image upload
        if (isset($_FILES['new_photo']) && $_FILES['new_photo']['error'] == 0) {
            $target_dir = "images/menus/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            
            // Delete the old photo if a new one is uploaded and old photo exists
            if (!empty($photo_path) && file_exists($photo_path) && $photo_path != '') {
                unlink($photo_path);
            }

            $file_extension = pathinfo($_FILES['new_photo']['name'], PATHINFO_EXTENSION);
            $unique_filename = uniqid('menu_', true) . '.' . $file_extension;
            $target_file = $target_dir . $unique_filename;

            if (move_uploaded_file($_FILES['new_photo']['tmp_name'], $target_file)) {
                $photo_path = $target_file;
            } else {
                $message = "Error uploading new photo.";
            }
        }
        
        // FIXED: Using correct table name 'menu_item' (not 'menu')
        // FIXED: Added missing fields: description, old_price
        $sql = "UPDATE menu_item SET 
                name = ?, 
                description = ?, 
                price = ?, 
                old_price = ?, 
                category = ?, 
                photo = ?, 
                available = ? 
                WHERE item_id = ?";
        
        if ($stmt = $conn->prepare($sql)) {
            // FIXED: Correct bind_param format string for all 8 parameters
            $stmt->bind_param("ssddssii", 
                $name, 
                $description, 
                $price, 
                $oldprice, 
                $category, 
                $photo_path, 
                $available, 
                $item_id
            );
            
            if ($stmt->execute()) {
                $message = "Menu item updated successfully!";
                // FIXED: Redirect to correct dashboard filename (with hyphen)
                header("Location: admin-dashboard.php?tab=menu&message=" . urlencode($message));
                exit();
            } else {
                $message = "Error updating menu item: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $message = "Error preparing statement: " . $conn->error;
        }
    }

    // Fetch the menu item data for display
    // FIXED: Using correct table name 'menu_item' and selecting all necessary fields
    $sql = "SELECT * FROM menu_item WHERE item_id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $item_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $item = $result->fetch_assoc();
        } else {
            $message = "Menu item not found.";
            $item = null;
        }
        $stmt->close();
    } else {
        $message = "Error fetching menu item data: " . $conn->error;
        $item = null;
    }
}

$conn->close();

// If item not found, redirect back
if (!$item) {
    // FIXED: Redirect to correct dashboard filename (with hyphen)
    header("Location: admin-dashboard.php?tab=menu&message=" . urlencode($message));
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Menu Item</title>
    <link rel="stylesheet" href="styles/edit_files.css">
   
</head>
<body>
    <header class="page-header">
        <h1>Edit Menu Item</h1>
        <div class="user-info">
            
            <!-- FIXED: Redirect to correct dashboard filename (with hyphen) -->
            <a href="admin-dashboard.php?tab=menu" class="logout-btn">Back to Dashboard</a>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>
    </header>

    <div class="dashboard-container">
        <main class="main-content">
            <div class="dashboard-content">
                <?php if (!empty($message) && !isset($_GET['item_id'])): ?>
                    <p class="message error"><?= htmlspecialchars($message) ?></p>
                <?php endif; ?>

                <?php if (isset($item)): ?>
                    <section>
                        <h2>Editing: <?= htmlspecialchars($item['name']) ?></h2>
                        <div class="form-container">
                            <form action="edit_menu.php?item_id=<?= htmlspecialchars($item['item_id']) ?>" method="post" enctype="multipart/form-data">
                                <input type="hidden" name="current_photo" value="<?= htmlspecialchars($item['photo'] ?? '') ?>">
                                
                                <div class="form-group">
                                    <label for="name">Item Name:</label>
                                    <input type="text" id="name" name="name" value="<?= htmlspecialchars($item['name']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="description">Description:</label>
                                    <textarea id="description" name="description" required><?= htmlspecialchars($item['description'] ?? '') ?></textarea>
                                </div>
                                
                                <div class="form-group">
                                    <label for="price">Price (रू):</label>
                                    <input type="number" id="price" name="price" step="0.01" min="0" value="<?= htmlspecialchars($item['price']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="oldprice">Old Price (रू - Optional):</label>
                                    <input type="number" id="oldprice" name="oldprice" step="0.01" min="0" value="<?= htmlspecialchars($item['old_price'] ?? '') ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="category">Category:</label>
                                    <select id="category" name="category" required>
                                        <option value="">-- Select Category --</option>
                                        <option value="nepali" <?= ($item['category'] == 'nepali') ? 'selected' : '' ?>>Nepali Traditional Food</option>
                                        <option value="thakali" <?= ($item['category'] == 'thakali') ? 'selected' : '' ?>>Thakali Food</option>
                                        <option value="lunch" <?= ($item['category'] == 'lunch') ? 'selected' : '' ?>>Lunch & Light Meals</option>
                                        <option value="chinese" <?= ($item['category'] == 'chinese') ? 'selected' : '' ?>>Chinese Food</option>
                                        <option value="indian" <?= ($item['category'] == 'indian') ? 'selected' : '' ?>>Indian Food</option>
                                        <option value="snacks" <?= ($item['category'] == 'snacks') ? 'selected' : '' ?>>Snacks</option>
                                        <option value="drinks" <?= ($item['category'] == 'drinks') ? 'selected' : '' ?>>Drinks</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label class="checkbox-label">
                                        <input type="checkbox" id="available" name="available" value="1" <?= ($item['available'] == 1) ? 'checked' : '' ?>>
                                        Available
                                    </label>
                                </div>
                                
                                <div class="form-group">
                                    <label>Current Photo:</label>
                                    <div class="current-photo">
                                        <?php if (!empty($item['photo'])): ?>
                                            <img src="<?= htmlspecialchars($item['photo']) ?>" alt="Current Photo" onerror="this.onerror=null; this.src='https://placehold.co/200x200/e0e0e0/ffffff?text=No+Img';">
                                            <p><small><?= htmlspecialchars($item['photo']) ?></small></p>
                                        <?php else: ?>
                                            <img src="https://placehold.co/200x200/e0e0e0/ffffff?text=No+Img" alt="No image">
                                            <p><small>No photo uploaded</small></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="new_photo">Upload New Photo:</label>
                                    <input type="file" id="new_photo" name="new_photo" accept="image/*">
                                    <p><small>Leave empty to keep current photo. Max size: 2MB</small></p>
                                </div>
                                
                                <div class="btn-container">
                                    <button type="submit">Update Item</button>
                                    <!-- FIXED: Redirect to correct dashboard filename (with hyphen) -->
                                    <a href="admin-dashboard.php?tab=menu" class="btn-cancel">Cancel</a>
                                </div>
                            </form>
                        </div>
                    </section>
                <?php else: ?>
                    <p class="message error">Menu item not found or invalid ID.</p>
                    <!-- FIXED: Redirect to correct dashboard filename (with hyphen) -->
                    <a href="admin-dashboard.php?tab=menu" class="btn-cancel">Back to Menu</a>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>