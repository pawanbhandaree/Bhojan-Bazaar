<?php
// edit_recipe.php
session_start();
include_once 'connection.php';

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$message = '';
$message_type = '';

// Get recipe ID from URL
$recipe_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Fetch recipe details
$recipe = null;
if ($recipe_id > 0) {
    $sql = "SELECT r.*, mi.name as item_name, i.name as inventory_name 
            FROM recipes r
            JOIN menu_item mi ON r.item_id = mi.item_id
            JOIN inventory i ON r.inventory_id = i.inventory_id
            WHERE r.recipe_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $recipe_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $recipe = $result->fetch_assoc();
    $stmt->close();
}

// If recipe not found, redirect
if (!$recipe) {
    header("Location: admin-dashboard.php?tab=manage_recipes");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_recipe'])) {
    $quantity_used = floatval($_POST['quantity_used']);
    $unit_used = trim($_POST['unit_used']);
    
    if ($quantity_used <= 0) {
        $message = "Error: Quantity must be greater than 0.";
        $message_type = 'error';
    } else {
        $sql = "UPDATE recipes SET quantity_used = ?, unit_used = ? WHERE recipe_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("dsi", $quantity_used, $unit_used, $recipe_id);
        
        if ($stmt->execute()) {
            $message = "✓ Recipe updated successfully!";
            $message_type = 'success';
            
            // Update the recipe data
            $recipe['quantity_used'] = $quantity_used;
            $recipe['unit_used'] = $unit_used;
        } else {
            $message = "Error updating recipe: " . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }
}

// Fetch all menu items for dropdown (if needed for future enhancements)
$menu_items = [];
$sql_menu = "SELECT item_id, name FROM menu_item ORDER BY name";
$result_menu = $conn->query($sql_menu);
if ($result_menu) {
    while($row = $result_menu->fetch_assoc()) {
        $menu_items[] = $row;
    }
}

// Fetch all inventory items for dropdown (if needed for future enhancements)
$inventory_items = [];
$sql_inv = "SELECT inventory_id, name FROM inventory ORDER BY name";
$result_inv = $conn->query($sql_inv);
if ($result_inv) {
    while($row = $result_inv->fetch_assoc()) {
        $inventory_items[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Recipe - Admin Dashboard</title>
    <link rel="stylesheet" href="styles/edit_files.css">
   
</head>
<body>
    <header class="page-header">
        <h1>BhojanBazaar Admin Dashboard</h1>
        <div class="user-info">
            <span>Welcome, <?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?>!</span>
            <a href="admin-dashboard.php" class="edit-profile-btn">Back to Dashboard</a>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>
    </header>

    <div class="edit-recipe-container">
        <a href="admin-dashboard.php?tab=manage_recipes" class="back-link">← Back to Manage Recipes</a>
        
        <h1>Edit Recipe Item</h1>
        
        <?php if (!empty($message)): ?>
            <div class="message-container <?= $message_type ?>">
                <?= $message ?>
            </div>
        <?php endif; ?>
        
        <div class="recipe-info-box">
            <p><strong>Menu Item:</strong> <?= htmlspecialchars($recipe['item_name']) ?></p>
            <p><strong>Raw Material:</strong> <?= htmlspecialchars($recipe['inventory_name']) ?></p>
            <p><strong>Current Quantity:</strong> <?= number_format($recipe['quantity_used'], 2) ?> <?= htmlspecialchars($recipe['unit_used']) ?></p>
        </div>
        
        <form method="POST" action="">
            <div class="form-group">
                <label for="item_name">Menu Item (Cannot be changed):</label>
                <input type="text" id="item_name" value="<?= htmlspecialchars($recipe['item_name']) ?>" readonly>
            </div>
            
            <div class="form-group">
                <label for="inventory_name">Raw Material (Cannot be changed):</label>
                <input type="text" id="inventory_name" value="<?= htmlspecialchars($recipe['inventory_name']) ?>" readonly>
            </div>
            
            <div class="form-group">
                <label for="quantity_used">Quantity Used:</label>
                <input type="number" id="quantity_used" name="quantity_used" 
                       value="<?= number_format($recipe['quantity_used'], 2) ?>" 
                       step="0.01" min="0.01" required>
            </div>
            
            <div class="form-group">
                <label for="unit_used">Unit:</label>
                <input type="text" id="unit_used" name="unit_used" 
                       value="<?= htmlspecialchars($recipe['unit_used']) ?>" 
                       required placeholder="e.g., kg, liters, units">
            </div>
            
            <div class="form-actions">
                <button type="submit" name="update_recipe" class="btn btn-primary">
                    Update Recipe
                </button>
                <a href="admindashboard.php?tab=manage_recipes" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</body>
</html>