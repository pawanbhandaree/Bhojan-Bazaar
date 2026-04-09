<?php
include 'connection.php';

$id = $_GET['inventory_id'];

// FETCH EXISTING DATA
$result = $conn->query("SELECT * FROM inventory WHERE inventory_id = $id");
$item = $result->fetch_assoc();

// UPDATE INVENTORY
if (isset($_POST['update_inventory'])) {
    $name = $_POST['name'];
    $quantity = $_POST['quantity'];
    $unit = $_POST['unit'];
    $minimum_level = $_POST['minimum_level'];

    $stmt = $conn->prepare("
        UPDATE inventory
        SET name=?, quantity=?, unit=?, minimum_level=?, last_updated=NOW()
        WHERE inventory_id=?
    ");
    $stmt->bind_param("sisii", $name, $quantity, $unit, $minimum_level, $id);
    $stmt->execute();

    header("Location: admin-dashboard.php?tab=inventory");
    exit;
}
?>
<html>
        <head>
            <link rel="stylesheet" href="styles/edit_files.css">
</head>
<body>
<h2>Edit Inventory Item</h2>

<form method="post">
    <input type="text" name="name" value="<?= htmlspecialchars($item['name']) ?>" required>
    <input type="number" name="quantity" value="<?= $item['quantity'] ?>" required>
    <input type="text" name="unit" value="<?= htmlspecialchars($item['unit']) ?>" required>
    <input type="number" name="minimum_level" value="<?= $item['minimum_level'] ?>" required>

    <button type="submit" name="update_inventory">Update</button>
</form>
</body>
</html>
