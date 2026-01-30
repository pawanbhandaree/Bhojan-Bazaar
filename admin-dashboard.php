<?php
// 1. Initialization and Database Connection
session_start();
$conn = new mysqli("localhost", "root", "", "restaurant database");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// 2. Security and Dashboard Setup
$admin_id = $_SESSION['user_id'] ?? 8;
$loggedInUsername = $_SESSION['username'] ?? 'Admin User';
$tab = $_GET['tab'] ?? 'users';
$message = '';
$message_type = '';

// Define which tabs allow searching
$searchable_tabs = ['users', 'menu', 'orders', 'inventory', 'kitchen_dashboard', 'inventory_raw', 'payment_details'];

// Determine the current search query based on the active tab's specific parameter
$search_param_key = null;
if ($tab == 'users') {
    $search_param_key = 'search_user';
} elseif ($tab == 'menu') {
    $search_param_key = 'search_menu';
} elseif ($tab == 'orders') {
    $search_param_key = 'search_orders';
} elseif ($tab == 'inventory') {
    $search_param_key = 'search_inventory';
} elseif ($tab == 'kitchen_dashboard') {
    $search_param_key = 'search_kitchen';
} elseif ($tab == 'inventory_raw') {
    $search_param_key = 'search_inventory_raw';
} elseif ($tab == 'payment_details') {
    $search_param_key = 'search_payments';
}

// Store the currently active search query.
$current_search_query = $search_param_key ? trim($_GET[$search_param_key] ?? '') : '';

// ================= UPDATE RESERVATION STATUS =================
if (isset($_POST['update_reservation_status'])) {
    $res_id = $_POST['reservation_id'];
    $new_status = $_POST['new_status'];

    $sql_update_res = "UPDATE reservations SET status = ? WHERE reservation_id = ?";
    $stmt_res = $conn->prepare($sql_update_res);
    $stmt_res->bind_param("si", $new_status, $res_id);

    if ($stmt_res->execute()) {
        $message = "✓ Reservation #$res_id updated to $new_status.";
    } else {
        $message = "✗ Error updating reservation.";
    }
    $stmt_res->close();
}

// ================= FUNCTION TO UPDATE INVENTORY ON ORDER =================
function update_inventory_on_order($conn, $order_id) {
    try {
        $conn->begin_transaction();

        // 1. Get all items in this order with quantities
        $sql = "SELECT oi.item_id, oi.quantity, mi.name as item_name
                FROM order_items oi 
                JOIN menu_item mi ON oi.item_id = mi.item_id
                WHERE oi.order_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $updates = [];
        
        // 2. For each food item in the order
        while ($order_item = $result->fetch_assoc()) {
            $item_id = $order_item['item_id'];
            $order_quantity = $order_item['quantity']; // This is now the actual quantity
            $item_name = $order_item['item_name'];
            
            // 3. Get recipe for this food item
            $recipe_sql = "SELECT r.recipe_id, r.inventory_id, r.quantity_used, r.unit_used, 
                                  i.name as inventory_name, i.quantity as current_stock
                           FROM recipes r 
                           JOIN inventory i ON r.inventory_id = i.inventory_id
                           WHERE r.item_id = ?";
            $recipe_stmt = $conn->prepare($recipe_sql);
            $recipe_stmt->bind_param("i", $item_id);
            $recipe_stmt->execute();
            $recipe_result = $recipe_stmt->get_result();
            
            // 4. For each raw material needed
            while ($recipe = $recipe_result->fetch_assoc()) {
                $inventory_id = $recipe['inventory_id'];
                $required_per_item = floatval($recipe['quantity_used']);
                $total_required = $required_per_item * $order_quantity; // Multiply by order quantity
                $current_stock = floatval($recipe['current_stock']);
                $inventory_name = $recipe['inventory_name'];
                
                // Check if enough stock available
                if ($current_stock < $total_required) {
                    throw new Exception("Not enough {$inventory_name} in stock! Required: {$total_required}, Available: {$current_stock}");
                }
                
                // Update inventory
                $update_sql = "UPDATE inventory 
                              SET quantity = quantity - ? 
                              WHERE inventory_id = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("di", $total_required, $inventory_id);
                if (!$update_stmt->execute()) {
                    throw new Exception("Error updating inventory for {$inventory_name}: " . $update_stmt->error);
                }
                $update_stmt->close();
                
                $updates[] = [
                    'item' => $item_name,
                    'inventory' => $inventory_name,
                    'used' => $total_required,
                    'unit' => $recipe['unit_used']
                ];
            }
            $recipe_stmt->close();
        }
        $stmt->close();
        
        $conn->commit();
        
        // Create summary message
        $summary = "Inventory updated for Order #{$order_id}:<br>";
        foreach ($updates as $update) {
            $summary .= "- {$update['item']}: Used {$update['used']} {$update['unit']} of {$update['inventory']}<br>";
        }
        
        return ['success' => true, 'message' => $summary, 'updates' => $updates];
        
    } catch (Exception $e) {
        $conn->rollback();
        return ['success' => false, 'message' => "Error updating inventory: " . $e->getMessage()];
    }
}

// ================= FUNCTION TO CHECK LOW STOCK =================
function check_low_stock($conn) {
    $sql = "SELECT * FROM inventory WHERE quantity <= minimum_level";
    $result = $conn->query($sql);
    
    $alerts = [];
    while ($row = $result->fetch_assoc()) {
        $alerts[] = [
            'name' => $row['name'],
            'current' => $row['quantity'],
            'minimum' => $row['minimum_level'],
            'unit' => $row['unit']
        ];
    }
    return $alerts;
}

// 3. Handle POST Requests (Deletes and Adds)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // --- DELETE USER logic ---
    if (isset($_POST['delete_user']) && isset($_POST['user_id'])) {
        $user_id_to_delete = (int)$_POST['user_id'];
        if ($stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?")) {
            $stmt->bind_param("i", $user_id_to_delete);
            if ($stmt->execute()) {
                $message = "User deleted successfully.";
            } else {
                $message = "Error deleting user: " . $conn->error;
            }
            $stmt->close();
        }
    }
    
    // Staff Post Handling 
    // ACCEPT STAFF
    if (isset($_POST['approve_staff']) && isset($_POST['staff_id'])) {
        $staff_id = (int)$_POST['staff_id'];
        $conn->query("
            UPDATE users 
            SET staff_status = 'approved' 
            WHERE user_id = $staff_id AND role = 'staff'
        ");
        $message = "Staff approved successfully.";
        $tab = 'staff';
    }

    // REJECT STAFF (DELETE)
    if (isset($_POST['reject_staff']) && isset($_POST['staff_id'])) {
        $staff_id = (int)$_POST['staff_id'];
        $conn->query("
            DELETE FROM users 
            WHERE user_id = $staff_id AND role = 'staff'
        ");
        $message = "Staff rejected and removed from system.";
        $tab = 'staff';
    }

    // ================= KITCHEN STATUS UPDATE =================
    if (isset($_POST['update_kitchen_status'])) {
        $order_id = (int)$_POST['order_id'];
        $kitchen_status = $_POST['kitchen_status'];

        $stmt = $conn->prepare("UPDATE orders SET kitchen_status = ? WHERE order_id = ?");
        $stmt->bind_param("si", $kitchen_status, $order_id);
        if ($stmt->execute()) {
            $message = "Kitchen status updated for Order #$order_id to " . ucfirst($kitchen_status);
            
            // If kitchen status is 'preparing' or 'dispatched', update inventory
            if (in_array($kitchen_status, ['preparing', 'dispatched'])) {
                $inventory_result = update_inventory_on_order($conn, $order_id);
                if ($inventory_result['success']) {
                    $message .= "<br>" . $inventory_result['message'];
                } else {
                    $message .= "<br>⚠️ " . $inventory_result['message'];
                }
            }
        } else {
            $message = "Error updating kitchen status: " . $conn->error;
        }
        $stmt->close();
        $tab = 'kitchen_dashboard';
    }

    // ================= MANUAL INVENTORY UPDATE FOR ORDER =================
    if (isset($_POST['update_order_inventory'])) {
        $order_id = (int)$_POST['order_id'];
        
        $inventory_result = update_inventory_on_order($conn, $order_id);
        
        if ($inventory_result['success']) {
            $message = $inventory_result['message'];
            $message_type = 'success';
        } else {
            $message = $inventory_result['message'];
            $message_type = 'error';
        }
        $tab = 'orders';
    }

    // ================= SEND MESSAGE =================
    if (isset($_POST['send_message'])) {
        $msg = trim($_POST['message_text']);
        $receiver_role = $_POST['receiver_role'];

        if (!empty($msg)) {
            $stmt = $conn->prepare("
                INSERT INTO messages (sender_id, sender_role, receiver_role, message)
                VALUES (?, 'admin', ?, ?)
            ");
            $stmt->bind_param("iss", $admin_id, $receiver_role, $msg);
            $stmt->execute();
            $stmt->close();

            $message = "Message sent successfully.";
        }
    }

    // ================= FETCH INBOX =================
    $inbox = [];
    $sql_msgs = "
        SELECT m.message, m.created_at, u.username AS sender
        FROM messages m
        LEFT JOIN users u ON m.sender_id = u.user_id
        WHERE m.receiver_role IN ('admin','all')
        ORDER BY m.created_at DESC
    ";
    $res = $conn->query($sql_msgs);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $inbox[] = $row;
        }
    }
    
    // --- NEW: ADD MENU ITEM logic (CREATE) ---
    if (isset($_POST['add_menu_item'])) {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0.00);
        $oldprice = (float)($_POST['oldprice'] ?? 0.00);
        $category = trim($_POST['category'] ?? '');
        $photo_url = trim($_POST['photo_url'] ?? '');
        $available = isset($_POST['available']) ? 1 : 0; 

        if (empty($name) || empty($category) || $price <= 0) {
            $message = "Error: Menu Item Name, Category, and Price must be provided and price must be greater than zero.";
        } else {
            $sql = "INSERT INTO menu_item (name, description, price, old_price, category, photo, available) VALUES (?, ?, ?, ?, ?, ?, ?)";
            
            if ($stmt = $conn->prepare($sql)) {
                $stmt->bind_param("ssddssi", $name, $description, $price, $oldprice, $category, $photo_url, $available);
                
                if ($stmt->execute()) {
                    $last_id = $conn->insert_id;
                    $message = "Menu item '{$name}' added successfully! (ID: {$last_id})";
                } else {
                    $message = "Error adding menu item: " . $stmt->error;
                }
                $stmt->close();
            } else {
                 $message = "Error preparing statement: " . $conn->error;
            }
        }
        $tab = 'menu';
    }
    
    // ADD INVENTORY
    if (isset($_POST['add_inventory'])) {
        $name = $_POST['name'];
        $quantity = $_POST['quantity'];
        $unit = $_POST['unit'];
        $minimum_level = $_POST['minimum_level'];

        $stmt = $conn->prepare("
            INSERT INTO inventory (name, quantity, unit, minimum_level, last_updated)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("sisi", $name, $quantity, $unit, $minimum_level);
        $stmt->execute();
        header("Location: admin-dashboard.php?tab=inventory");
        exit;
    }

    // --- NEW: DELETE MENU ITEM logic (DELETE) ---
    if (isset($_POST['delete_menu_item']) && isset($_POST['item_id'])) {
        $item_id_to_delete = (int)$_POST['item_id'];
        
        if ($stmt = $conn->prepare("DELETE FROM menu_item WHERE item_id = ?")) {
            $stmt->bind_param("i", $item_id_to_delete);
            
            if ($stmt->execute()) {
                $message = "Menu item ID #{$item_id_to_delete} deleted successfully.";
            } else {
                if ($conn->errno == 1451) { 
                    $message = "Error: Cannot delete menu item ID #{$item_id_to_delete}. It is referenced in existing orders and cannot be removed until those orders are resolved.";
                } else {
                    $message = "Error deleting menu item: " . $stmt->error;
                }
            }
            $stmt->close();
        } else {
             $message = "Error preparing statement: " . $conn->error;
        }
        $tab = 'menu';
    }

    // ADD TABLE
    if (isset($_POST['add_table'])) {
        $capacity = $_POST['capacity'];
        $status = $_POST['status'];

        $stmt = $conn->prepare("
            INSERT INTO tables (capacity, status)
            VALUES (?, ?)
        ");
        $stmt->bind_param("is", $capacity, $status);
        $stmt->execute();
        header("Location: admin-dashboard.php?tab=tables");
        exit;
    }

    // Example for Assign Partner
    if (isset($_POST['assign_partner']) && isset($_POST['order_id']) && isset($_POST['staff_id'])) {
        $order_id = (int)$_POST['order_id'];
        $staff_user_id = (int)$_POST['staff_id']; 
        
        $conn->begin_transaction();
        
        try {
            // 1. Check if the user is 'staff'
            if ($check_stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'staff'")) {
                $check_stmt->bind_param("i", $staff_user_id);
                $check_stmt->execute();
                $check_stmt->store_result();
                if ($check_stmt->num_rows === 0) {
                    $check_stmt->close();
                    throw new Exception("Staff Assignment Failed: User ID {$staff_user_id} is either invalid or does not have the 'staff' role in the users table.");
                }
                $check_stmt->close();
            } else {
                throw new Exception("Internal error preparing user role check query: " . $conn->error);
            }

            // 2. Update the delivery_orders table
            if ($stmt_do = $conn->prepare("UPDATE delivery_orders SET user_id = ?, delivery_status = 'out_for_delivery' WHERE order_id = ?")) {
                $stmt_do->bind_param("ii", $staff_user_id, $order_id);
                if (!$stmt_do->execute()) {
                    throw new Exception("Database error updating delivery assignment: " . $stmt_do->error);
                }
                $stmt_do->close();
            } else {
                throw new Exception("Internal error preparing delivery assignment query: " . $conn->error);
            }

            // 3. Update the main orders status to 'Assigned'
            if ($stmt_o = $conn->prepare("UPDATE orders SET status = 'Assigned' WHERE order_id = ?")) {
                $stmt_o->bind_param("i", $order_id);
                if (!$stmt_o->execute()) {
                    throw new Exception("Database error updating main order status: " . $stmt_o->error);
                }
                $stmt_o->close();
            } else {
                throw new Exception("Internal error preparing order status update query: " . $conn->error);
            }
            
            $conn->commit();
            $message = "Staff User #$staff_user_id assigned successfully to Order #$order_id. Status updated to 'Assigned'.";

        } catch (Exception $e) {
            $conn->rollback();
            $message = "Assignment Failed: " . $e->getMessage();
        }
        
        $tab = 'delivery_orders'; 
    }
    
    // ================= INVENTORY RAW MATERIALS/RECIPE HANDLING =================
    
    // --- Add New Raw Material Item ---
    if (isset($_POST['add_raw_item'])) {
        $name = trim($_POST['raw_name']);
        $quantity = (int)$_POST['raw_quantity'];
        $unit = trim($_POST['raw_unit']);
        $minimum_level = (int)$_POST['raw_minimum_level'];

        if (empty($name) || $quantity < 0 || $minimum_level < 0) {
            $message = "Error: All fields must be filled correctly.";
            $message_type = 'error';
        } else {
            $sql = "INSERT INTO inventory (name, quantity, unit, minimum_level, last_updated) VALUES (?, ?, ?, ?, NOW())";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sisi", $name, $quantity, $unit, $minimum_level);

            if ($stmt->execute()) {
                $message = "✓ Raw material '{$name}' added successfully.";
                $message_type = 'success';
            } else {
                $message = "Error adding raw material: " . $stmt->error;
                $message_type = 'error';
            }
            $stmt->close();
        }
        $tab = 'inventory_raw';
    }

    // --- Update/Restock Raw Material Item ---
    if (isset($_POST['update_raw_item'])) {
        $inventory_id = (int)$_POST['inventory_id'];
        $restock_amount = floatval($_POST['restock_amount']);
        $new_min_level = (int)$_POST['new_min_level'];

        if ($inventory_id <= 0 || $restock_amount < 0 || $new_min_level < 0) {
            $message = "Error: Invalid input for update.";
            $message_type = 'error';
        } else {
            $conn->begin_transaction();
            try {
                // 1. Update quantity
                $sql_qty = "UPDATE inventory SET quantity = quantity + ?, last_updated = NOW() WHERE inventory_id = ?";
                $stmt_qty = $conn->prepare($sql_qty);
                $stmt_qty->bind_param("di", $restock_amount, $inventory_id);
                $stmt_qty->execute();
                $stmt_qty->close();

                // 2. Update minimum level
                $sql_min = "UPDATE inventory SET minimum_level = ? WHERE inventory_id = ?";
                $stmt_min = $conn->prepare($sql_min);
                $stmt_min->bind_param("ii", $new_min_level, $inventory_id);
                $stmt_min->execute();
                $stmt_min->close();

                $conn->commit();
                $message = "✓ Raw material updated successfully (Restocked: " . number_format($restock_amount, 2) . " units).";
                $message_type = 'success';
            } catch (Exception $e) {
                $conn->rollback();
                $message = "Error updating raw material: " . $e->getMessage();
                $message_type = 'error';
            }
        }
        $tab = 'inventory_raw';
    }
    
    // ================= MANAGE RECIPES =================
    if (isset($_POST['add_recipe_item'])) {
        $item_id = (int)$_POST['item_id'];
        $inventory_id = (int)$_POST['inventory_id'];
        $quantity_used = floatval($_POST['quantity_used']);
        $unit_used = trim($_POST['unit_used']);
        
        if ($item_id <= 0 || $inventory_id <= 0 || $quantity_used <= 0) {
            $message = "Error: All fields must be filled correctly.";
            $message_type = 'error';
        } else {
            $sql = "INSERT INTO recipes (item_id, inventory_id, quantity_used, unit_used) 
                    VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iids", $item_id, $inventory_id, $quantity_used, $unit_used);
            
            if ($stmt->execute()) {
                $message = "✓ Recipe item added successfully.";
                $message_type = 'success';
            } else {
                $message = "Error adding recipe item: " . $stmt->error;
                $message_type = 'error';
            }
            $stmt->close();
        }
        $tab = 'manage_recipes';
    }
}
function fetch_data_with_search($conn, $base_sql, $search_param, $search_field, $is_searchable = true) {
    $data = [];
    $search_query = '';
    
    if ($is_searchable) {
        $search_query = trim($_GET[$search_param] ?? '');
    }

    $where_clause = "";
    $search_term = null;

    if ($is_searchable && !empty($search_query)) {
        $search_term = "%" . $conn->real_escape_string($search_query) . "%";
        $conditions = [];
        $fields = is_array($search_field) ? $search_field : [$search_field];
        foreach ($fields as $field) {
            $conditions[] = "$field LIKE '$search_term'";
        }
        
        // Check if the SQL already has WHERE clause
        if (stripos($base_sql, 'WHERE') !== false) {
            $where_clause = " AND (" . implode(" OR ", $conditions) . ")";
        } else {
            $where_clause = " WHERE " . implode(" OR ", $conditions);
        }
    }

    $final_sql = $base_sql . $where_clause;
    
    if (strpos(strtoupper($final_sql), 'ORDER BY') === false) {
        $final_sql .= " ORDER BY 1 DESC";
    }

    $result = $conn->query($final_sql);

    if ($result) {
        while($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    }
    return $data;
}
// Initialize variables
$users = $menuItems = $orders = $dineInOrders = $deliveryOrders = $kitchenOrders = $inventory = $tables = $reservations = $staffs = $bestCustomers = $inventoryRaw = $recipeItems = $paymentDetails = [];
$deliveryStaff = []; // IMPORTANT: Initialize this variable

// Fetch data for the current tab using the search function
switch ($tab) {
    case 'users':
        $users = fetch_data_with_search($conn, 
            "SELECT user_id, username, role, phone, address, firstname, lastname FROM users", 
            'search_user', 
            ['username', 'user_id', 'role', 'firstname', 'lastname'] 
        );
        break;
        
    case 'menu':
        $menuItems = fetch_data_with_search($conn, 
            "SELECT item_id, name, price, category, photo, available, old_price FROM menu_item", 
            'search_menu', 
            ['name', 'category'] 
        );
        break;

    case 'orders':
        $orders = fetch_data_with_search($conn, 
            "SELECT 
                o.order_id,
                IF(u.firstname IS NULL OR u.firstname = '', u.username, u.firstname) AS customer_firstname,
                COALESCE(u.lastname, '') AS customer_lastname,
                o.order_time,
                o.status,
                o.order_type,
                o.kitchen_status,
                (SELECT GROUP_CONCAT(CONCAT(mi.name, ' (x', oi.quantity, ')') SEPARATOR ', ')
                 FROM order_items oi 
                 JOIN menu_item mi ON oi.item_id = mi.item_id 
                 WHERE oi.order_id = o.order_id) as items_list,
                (SELECT SUM(mi.price * oi.quantity)
                 FROM order_items oi 
                 JOIN menu_item mi ON oi.item_id = mi.item_id 
                 WHERE oi.order_id = o.order_id) as total_amount
            FROM orders o
            JOIN users u ON o.user_id = u.user_id", 
            'search_orders',
            ['o.order_id','u.firstname','u.lastname','u.username','o.status']
        );
        break;

    case 'dinein_orders':
        $dineInOrders = fetch_data_with_search($conn, 
            "SELECT 
                o.order_id,
                IF(u.firstname IS NULL OR u.firstname = '', u.username, u.firstname) AS customer_firstname,
                COALESCE(u.lastname, '') AS customer_lastname,
                o.order_time,
                o.status,
                t.capacity
            FROM orders o
            JOIN users u ON o.user_id = u.user_id
            JOIN tables t ON o.table_id = t.table_id
            WHERE o.order_type = 'dine-in'
            ORDER BY o.order_time DESC", 
            'search_dinein', 
            null,
            false
        );
        break;

    case 'delivery_orders':
        $deliveryOrders = fetch_data_with_search($conn, 
            "SELECT 
                o.order_id,
                IF(u.firstname IS NULL OR u.firstname = '', u.username, u.firstname) AS customer_firstname,
                COALESCE(u.lastname, '') AS customer_lastname,
                o.order_time,
                o.status,
                CONCAT(us.firstname, ' ', us.lastname) AS staff_name,
                do.delivery_address,
                do.user_id AS staff_user_id
            FROM orders o
            JOIN users u ON o.user_id = u.user_id
            JOIN delivery_orders do ON o.order_id = do.order_id
            LEFT JOIN users us ON do.user_id = us.user_id
            WHERE o.order_type = 'delivery'
            ORDER BY o.order_time DESC", 
            'search_delivery', 
            null,
            false
        );
        
        // Fetch available staff for the dropdown
        $staff_result = $conn->query("
            SELECT user_id, CONCAT(firstname, ' ', lastname) as name 
            FROM users 
            WHERE role = 'staff' AND staff_status = 'approved'
        ");
        if ($staff_result) {
            while ($row = $staff_result->fetch_assoc()) {
                $deliveryStaff[] = $row;
            }
        }
        break;
    case 'kitchen_dashboard':
    $kitchen_sql = "SELECT 
        o.order_id,
        o.order_type,
        o.table_id,
        o.order_time,
        COALESCE(o.kitchen_status, 'accepted') as kitchen_status,
        d.delivery_address,
        d.delivery_status,
        GROUP_CONCAT(
            CONCAT(oi.quantity, ' x ', mi.name)
            SEPARATOR '<br>'
        ) AS items,
        COALESCE(u.username, 'Guest') as customer_name,
        u.firstname,
        u.lastname,
        (SELECT SUM(mi.price * oi.quantity)
         FROM order_items oi 
         JOIN menu_item mi ON oi.item_id = mi.item_id 
         WHERE oi.order_id = o.order_id) as total_amount
    FROM orders o
    LEFT JOIN order_items oi ON o.order_id = oi.order_id
    LEFT JOIN menu_item mi ON oi.item_id = mi.item_id
    LEFT JOIN delivery_orders d ON o.order_id = d.order_id
    LEFT JOIN users u ON o.user_id = u.user_id
    WHERE 1=1"; // Start with a WHERE clause
    
    // Add search condition
    if (!empty($current_search_query)) {
        $search_term = "%" . $conn->real_escape_string($current_search_query) . "%";
        $kitchen_sql .= " AND (
            o.order_id LIKE '$search_term' OR 
            mi.name LIKE '$search_term' OR 
            u.username LIKE '$search_term' OR 
            u.firstname LIKE '$search_term' OR 
            u.lastname LIKE '$search_term'
        )";
    }
    
    $kitchen_sql .= " GROUP BY o.order_id ORDER BY o.order_time DESC";
    
    $kitchen_result = $conn->query($kitchen_sql);
    $kitchenOrders = [];
    if ($kitchen_result) {
        while ($row = $kitchen_result->fetch_assoc()) {
            $kitchenOrders[] = $row;
        }
    }
    
    break;
        
    case 'inventory':
        $inventory = fetch_data_with_search($conn, 
            "SELECT inventory_id, name, quantity, unit, minimum_level FROM inventory", 
            'search_inventory', 
            ['name', 'inventory_id']
        );
        break;
        
    case 'tables':
        $tables = fetch_data_with_search($conn, 
            "SELECT table_id, capacity, status FROM tables", 
            'search_tables', 
            null,
            false
        );
        break;
        
    case 'reservations':
        $reservations = fetch_data_with_search($conn, 
            "SELECT 
                r.reservation_id, 
                u.username,
                u.firstname,
                u.lastname,
                r.reservation_date, 
                r.reservation_time, 
                r.status 
            FROM reservations r 
            JOIN users u ON r.user_id = u.user_id", 
            'search_reservations', 
            null,
            false
        );
        break;
        
    case 'staff':
        $staffs = fetch_data_with_search(
            $conn,
            "SELECT user_id, firstname, phone, address, staff_status 
             FROM users WHERE role = 'staff'",
            'search_staff',
            ['username', 'staff_status', 'user_id']
        );
        break;
        
    case 'inventory_raw':
        // Fetch inventory data for raw materials/recipe
        $sql_fetch = "SELECT inventory_id, name, CAST(quantity AS DECIMAL(10, 2)) as quantity, unit, minimum_level, last_updated 
                      FROM inventory 
                      ORDER BY name ASC";
        $result = $conn->query($sql_fetch);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $inventoryRaw[] = $row;
            }
        }
        break;
        
    case 'manage_recipes':
        // Fetch all recipes with item and inventory names
        $recipe_sql = "SELECT r.recipe_id, r.item_id, r.inventory_id, r.quantity_used, r.unit_used,
                              mi.name as item_name,
                              i.name as inventory_name
                       FROM recipes r
                       JOIN menu_item mi ON r.item_id = mi.item_id
                       JOIN inventory i ON r.inventory_id = i.inventory_id
                       ORDER BY mi.name, i.name";
        $recipe_result = $conn->query($recipe_sql);
        if ($recipe_result) {
            while ($row = $recipe_result->fetch_assoc()) {
                $recipeItems[] = $row;
            }
        }
        
        // Fetch menu items for dropdown
        $menu_items = fetch_data_with_search($conn, "SELECT item_id, name FROM menu_item ORDER BY name", '', '', false);
        
        // Fetch inventory items for dropdown
        $inventory_items = fetch_data_with_search($conn, "SELECT inventory_id, name FROM inventory ORDER BY name", '', '', false);
        break;
        
case 'payment_details':
    // Fetch payment details with order items and amount
    $payment_sql = "
        SELECT 
            p.payment_id,
            p.user_id,
            u.username,
            u.firstname,
            u.lastname,
            p.order_id,
            o.order_time,
            p.amount,
            p.payment_method,
            p.status as payment_status,
            p.created_at as payment_date,
            -- FIXED: Use GROUP_CONCAT with proper join
            (SELECT GROUP_CONCAT(
                CONCAT(mi.name, ' (x', oi.quantity, ')') 
                SEPARATOR ', '
             )
             FROM order_items oi 
             JOIN menu_item mi ON oi.item_id = mi.item_id 
             WHERE oi.order_id = p.order_id) as items_list
        FROM payments p
        LEFT JOIN users u ON p.user_id = u.user_id
        LEFT JOIN orders o ON p.order_id = o.order_id
        WHERE p.status = 'completed'
    ";
    
    // Add search filter if exists
    if (!empty($current_search_query) && $search_param_key == 'search_payments') {
        $search_term = $conn->real_escape_string($current_search_query);
        $payment_sql .= " AND (
            p.payment_id LIKE '%$search_term%' OR 
            u.username LIKE '%$search_term%' OR 
            u.firstname LIKE '%$search_term%' OR 
            u.lastname LIKE '%$search_term%' OR 
            p.order_id LIKE '%$search_term%'
        )";
    }
    
    $payment_sql .= " ORDER BY p.created_at DESC";
    
    $payment_result = $conn->query($payment_sql);
    $paymentDetails = [];
    if ($payment_result) {
        while ($row = $payment_result->fetch_assoc()) {
            $paymentDetails[] = $row;
        }
    }
    
    // Calculate total payments and today's payments
    $total_payments_result = $conn->query("SELECT SUM(amount) as total_amount FROM payments WHERE status = 'completed'");
    $total_payments = $total_payments_result->fetch_assoc()['total_amount'] ?? 0;
    
    $today_payments_result = $conn->query("SELECT SUM(amount) as today_amount FROM payments WHERE status = 'completed' AND DATE(created_at) = CURDATE()");
    $today_payments = $today_payments_result->fetch_assoc()['today_amount'] ?? 0;
    
    $weekly_payments_result = $conn->query("SELECT SUM(amount) as weekly_amount FROM payments WHERE status = 'completed' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $weekly_payments = $weekly_payments_result->fetch_assoc()['weekly_amount'] ?? 0;
    break;
}

// ================= CHECK LOW STOCK =================
$low_stock_alerts = check_low_stock($conn);

// ================= BEST CUSTOMER RECOMMENDATION ALGORITHM (WEEKLY) =================
$bestCustomers = [];
$sql_best_customers = "SELECT 
    u.user_id,
    u.username,
    u.firstname,
    u.lastname,
    COUNT(DISTINCT o.order_id) AS total_orders,
    COALESCE(SUM(p.amount), 0) AS total_spent,
    COUNT(DISTINCT o.order_id) / GREATEST(DATEDIFF(CURDATE(), MIN(o.order_time)), 1) AS order_frequency,
    (
        (COUNT(DISTINCT o.order_id) * 0.4) +
        (COALESCE(SUM(p.amount), 0) * 0.4) +
        ((COUNT(DISTINCT o.order_id) / GREATEST(DATEDIFF(CURDATE(), MIN(o.order_time)), 1)) * 0.2)
    ) AS customer_score,
    -- Weekly stats
    SUM(CASE WHEN o.order_time >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS weekly_orders,
    SUM(CASE WHEN o.order_time >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN p.amount ELSE 0 END) AS weekly_spent,
    -- Get last 3 items ordered
    (SELECT GROUP_CONCAT(DISTINCT mi.name ORDER BY oi.order_item_id DESC SEPARATOR ', ')
     FROM orders o2
     JOIN order_items oi ON o2.order_id = oi.order_id
     JOIN menu_item mi ON oi.item_id = mi.item_id
     WHERE o2.user_id = u.user_id
     ORDER BY o2.order_time DESC
     LIMIT 3) as recent_items
FROM users u
LEFT JOIN orders o ON u.user_id = o.user_id
LEFT JOIN payments p ON o.order_id = p.order_id AND p.status = 'completed'
WHERE u.role = 'customer'
GROUP BY u.user_id
HAVING weekly_spent > 0
ORDER BY weekly_spent DESC, customer_score DESC
LIMIT 10";

$result = $conn->query($sql_best_customers);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $bestCustomers[] = $row;
    }
}

// Get customer of the week
$customer_of_the_week = !empty($bestCustomers) ? $bestCustomers[0] : null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Restaurant</title>
    <link rel="stylesheet" href="styles/admin-dashboard_.css">
    <style>
        /* Additional CSS for payment details and best customers */
       
    </style>
</head>
<body>
    <header class="page-header">
        <h1>BhojanBazaar Admin Dashboard</h1>
        <div class="user-info">
            <span>Welcome, <?= htmlspecialchars($loggedInUsername) ?>!</span>
            <a href="edit_admin_profile.php" class="edit-profile-btn">Edit Profile</a>
            <a href="delete_profile.php" class="delete-profile-btn" onclick="return confirm('Are you sure you want to delete your profile? This cannot be undone.');">Delete Profile</a>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>
    </header>

    <div class="dashboard-container">
        <aside class="sidebar">
            <nav class="sidebar-nav">
                <a href="?tab=best_customers" class="<?= ($tab == 'best_customers') ? 'active' : '' ?>">⭐ Best Customers</a>
                <a href="?tab=payment_details" class="<?= ($tab == 'payment_details') ? 'active' : '' ?>">💰 Payment Details</a>
                <a href="?tab=messages" class="<?= ($tab == 'messages') ? 'active' : '' ?>">📩 Messages</a>
                <a href="?tab=users" class="<?= ($tab == 'users') ? 'active' : '' ?>">🧑‍🤝‍🧑 Users</a>
                <a href="?tab=staff" class="<?= ($tab == 'staff') ? 'active' : '' ?>">👨‍🍳 Staff</a>
                <a href="?tab=menu" class="<?= ($tab == 'menu') ? 'active' : '' ?>">🍽️ Menu</a>
                <a href="?tab=orders" class="<?= ($tab == 'orders') ? 'active' : '' ?>">📋 All Orders</a>
                <a href="?tab=dinein_orders" class="<?= ($tab == 'dinein_orders') ? 'active' : '' ?>">🍹 Dine-in Orders</a>
                <a href="?tab=delivery_orders" class="<?= ($tab == 'delivery_orders') ? 'active' : '' ?>">🛵 Delivery Orders</a>
                <a href="?tab=kitchen_dashboard" class="<?= ($tab == 'kitchen_dashboard') ? 'active' : '' ?>">🍳 Kitchen Dashboard</a>
                <a href="?tab=inventory" class="<?= ($tab == 'inventory') ? 'active' : '' ?>">📦 Inventory</a>
                <a href="?tab=inventory_raw" class="<?= ($tab == 'inventory_raw') ? 'active' : '' ?>">🥩 Inventory Raw Materials</a>
                <a href="?tab=manage_recipes" class="<?= ($tab == 'manage_recipes') ? 'active' : '' ?>">📋 Manage Recipes</a>
                <a href="?tab=tables" class="<?= ($tab == 'tables') ? 'active' : '' ?>">🪑 Tables</a>
                <a href="?tab=reservations" class="<?= ($tab == 'reservations') ? 'active' : '' ?>">📅 Reservations</a>
            </nav>
        </aside>

        <main class="main-content">
            <div class="dashboard-content">
                <?php if (!empty($message)): ?>
                    <div class="message-container <?= $message_type ?>">
                        <?= $message ?>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($low_stock_alerts) && in_array($tab, ['inventory_raw', 'inventory', 'manage_recipes'])): ?>
                    <div class="stock-alert">
                        <h4>🚨 Low Stock Alert!</h4>
                        <?php foreach ($low_stock_alerts as $alert): ?>
                            <p><?= htmlspecialchars($alert['name']) ?>: <?= number_format($alert['current'], 2) ?> <?= htmlspecialchars($alert['unit']) ?> left (Min: <?= $alert['minimum'] ?>)</p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($tab == 'messages'): ?>
                    <section class="messages-section p-6 bg-gray-100 min-h-screen">
                        <h2 class="text-3xl font-bold mb-6 text-indigo-700">📩 Messages</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Messages Inbox -->
                            <div class="bg-white shadow-lg rounded-lg p-5 max-h-[600px] overflow-y-auto">
                                <h3 class="text-xl font-semibold mb-4">Inbox</h3>
                                <?php if (!empty($inbox) && is_array($inbox)): ?>
                                    <?php foreach ($inbox as $msg): ?>
                                        <div class="mb-4 p-4 rounded-lg border border-gray-200 hover:bg-indigo-50 transition">
                                            <div class="flex justify-between items-center mb-2">
                                                <span class="font-bold text-indigo-600"><?= htmlspecialchars($msg['sender'] ?? 'System') ?></span>
                                                <span class="text-xs text-gray-400"><?= htmlspecialchars($msg['created_at'] ?? '') ?></span>
                                            </div>
                                            <p class="text-gray-700 text-sm leading-relaxed"><?= htmlspecialchars($msg['message'] ?? '') ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-gray-500 text-center py-10">No messages yet.</p>
                                <?php endif; ?>
                            </div>

                            <!-- Send Message Form -->
                            <div class="bg-white shadow-lg rounded-lg p-6">
                                <h3 class="text-xl font-semibold mb-4">Send a Message ~ Choose Recipient</h3>
                                <form method="post" class="space-y-4">
                                    <div>
                                        <select name="receiver_role" required class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            <option value="customer">Customers</option>
                                            <option value="staff">Staff</option>
                                            <option value="all">All Users</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-gray-700 font-semibold mb-1">Message</label>
                                        <textarea name="message_text" rows="6" placeholder="Type your message..." class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:outline-none text-gray-800 text-base"></textarea>
                                    </div>
                                    <button type="submit" name="send_message" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 rounded-lg transition">Send Message</button>
                                </form>
                            </div>
                        </div>
                    </section>

              <?php elseif ($tab == 'best_customers'): ?>
    <section id="best-customers-section">
        <h2>⭐ Best Customer of This Week</h2>
        
        <?php
        // Get best customer of the week based on total payments
        $sql_best_weekly = "
            SELECT 
                u.user_id,
                u.username,
                u.firstname,
                u.lastname,
                u.phone,
                COUNT(DISTINCT p.payment_id) as total_payments,
                SUM(p.amount) as total_spent,
                COUNT(DISTINCT o.order_id) as total_orders,
                GROUP_CONCAT(DISTINCT DATE(p.created_at) ORDER BY p.created_at DESC SEPARATOR ', ') as payment_dates,
                (SELECT GROUP_CONCAT(CONCAT(mi.name, ' (x', oi.quantity, ')') SEPARATOR ', ')
                 FROM orders o2
                 JOIN order_items oi ON o2.order_id = oi.order_id
                 JOIN menu_item mi ON oi.item_id = mi.item_id
                 WHERE o2.user_id = u.user_id
                 ORDER BY o2.order_time DESC
                 LIMIT 5) as recent_items
            FROM users u
            JOIN orders o ON u.user_id = o.user_id
            JOIN payments p ON o.order_id = p.order_id
            WHERE u.role = 'customer' 
              AND p.status = 'completed'
              AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
            GROUP BY u.user_id
            ORDER BY total_spent DESC
            LIMIT 1
        ";
        
        $weekly_best_result = $conn->query($sql_best_weekly);
        $best_weekly_customer = $weekly_best_result ? $weekly_best_result->fetch_assoc() : null;
        
        // Get best customer of the month
        $sql_best_monthly = "
            SELECT 
                u.user_id,
                u.username,
                u.firstname,
                u.lastname,
                SUM(p.amount) as monthly_spent,
                COUNT(DISTINCT p.payment_id) as monthly_payments
            FROM users u
            JOIN orders o ON u.user_id = o.user_id
            JOIN payments p ON o.order_id = p.order_id
            WHERE u.role = 'customer' 
              AND p.status = 'completed'
              AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY u.user_id
            ORDER BY monthly_spent DESC
            LIMIT 1
        ";
        
        $monthly_best_result = $conn->query($sql_best_monthly);
        $best_monthly_customer = $monthly_best_result ? $monthly_best_result->fetch_assoc() : null;
        
        // Get today's total payments
        $sql_today_total = "SELECT SUM(amount) as today_total FROM payments WHERE status = 'completed' AND DATE(created_at) = CURDATE()";
        $today_result = $conn->query($sql_today_total);
        $today_total = $today_result ? $today_result->fetch_assoc()['today_total'] : 0;
        
        // Get weekly total payments
        $sql_weekly_total = "SELECT SUM(amount) as weekly_total FROM payments WHERE status = 'completed' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        $weekly_result = $conn->query($sql_weekly_total);
        $weekly_total = $weekly_result ? $weekly_result->fetch_assoc()['weekly_total'] : 0;
        
        // Get monthly total payments
        $sql_monthly_total = "SELECT SUM(amount) as monthly_total FROM payments WHERE status = 'completed' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        $monthly_result = $conn->query($sql_monthly_total);
        $monthly_total = $monthly_result ? $monthly_result->fetch_assoc()['monthly_total'] : 0;
        ?>
        
        <!-- Daily/Weekly/Monthly Stats -->
        <div class="stats-summary">
            <div class="stat-card">
                <div class="stat-value">रू <?= number_format($today_total, 2) ?></div>
                <div class="stat-label">Today's Collection</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">रू <?= number_format($weekly_total, 2) ?></div>
                <div class="stat-label">This Week's Collection</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">रू <?= number_format($monthly_total, 2) ?></div>
                <div class="stat-label">This Month's Collection</div>
            </div>
        </div>
        
        <!-- Best Weekly Customer -->
        <?php if ($best_weekly_customer): ?>
        <div class="best-customer-card">
            <div class="customer-header">
                <div class="crown-icon">👑</div>
                <h3>Best Customer of This Week</h3>
            </div>
            
            <div class="customer-info">
                <div class="customer-details">
                    <div class="customer-name">
                        <strong><?= htmlspecialchars($best_weekly_customer['firstname'] . ' ' . $best_weekly_customer['lastname']) ?></strong>
                        <span class="customer-username">@<?= htmlspecialchars($best_weekly_customer['username']) ?></span>
                    </div>
                    <div class="customer-contact">
                        <span>📞 <?= htmlspecialchars($best_weekly_customer['phone'] ?? 'N/A') ?></span>
                    </div>
                </div>
                
                <div class="customer-stats-grid">
                    <div class="customer-stat">
                        <div class="stat-number">रू <?= number_format($best_weekly_customer['total_spent'], 2) ?></div>
                        <div class="stat-text">Total Spent This Week</div>
                    </div>
                    <div class="customer-stat">
                        <div class="stat-number"><?= $best_weekly_customer['total_payments'] ?></div>
                        <div class="stat-text">Successful Payments</div>
                    </div>
                    <div class="customer-stat">
                        <div class="stat-number"><?= $best_weekly_customer['total_orders'] ?></div>
                        <div class="stat-text">Total Orders</div>
                    </div>
                </div>
                
                <?php if ($best_weekly_customer['recent_items']): ?>
                <div class="recent-items">
                    <h4>Recent Ordered Items:</h4>
                    <p><?= htmlspecialchars($best_weekly_customer['recent_items']) ?></p>
                </div>
                <?php endif; ?>
                
                <?php if ($best_weekly_customer['payment_dates']): ?>
                <div class="payment-dates">
                    <h4>Payment Dates This Week:</h4>
                    <p><?= htmlspecialchars($best_weekly_customer['payment_dates']) ?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="no-data-message">
            <p>No customer data available for this week.</p>
        </div>
        <?php endif; ?>
        
        <!-- Best Monthly Customer -->
        <?php if ($best_monthly_customer && $best_monthly_customer['user_id'] != ($best_weekly_customer['user_id'] ?? null)): ?>
        <div class="best-customer-card" style="background: #f0f7ff; margin-top: 20px;">
            <div class="customer-header">
                <div class="crown-icon" style="background: #4a90e2;">🥈</div>
                <h3>Best Customer of This Month</h3>
            </div>
            
            <div class="customer-info">
                <div class="customer-details">
                    <div class="customer-name">
                        <strong><?= htmlspecialchars($best_monthly_customer['firstname'] . ' ' . $best_monthly_customer['lastname']) ?></strong>
                        <span class="customer-username">@<?= htmlspecialchars($best_monthly_customer['username']) ?></span>
                    </div>
                </div>
                
                <div class="customer-stats-grid">
                    <div class="customer-stat">
                        <div class="stat-number">रू <?= number_format($best_monthly_customer['monthly_spent'], 2) ?></div>
                        <div class="stat-text">Total Spent This Month</div>
                    </div>
                    <div class="customer-stat">
                        <div class="stat-number"><?= $best_monthly_customer['monthly_payments'] ?></div>
                        <div class="stat-text">Monthly Payments</div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
      
    </section>
<?php elseif ($tab == 'payment_details'): ?>
    <section id="payment-details-section">
        <h2>💰 Payment Details & Transactions</h2>
        
        <?php
        // Calculate totals
        $total_payments_result = $conn->query("
            SELECT SUM(p.amount) as total_amount, COUNT(*) as total_count 
            FROM payments p 
            WHERE p.status = 'completed'
        ");
        $total_payments = $total_payments_result->fetch_assoc();
        
        $today_payments_result = $conn->query("
            SELECT SUM(p.amount) as today_amount, COUNT(*) as today_count 
            FROM payments p 
            WHERE p.status = 'completed' AND DATE(p.created_at) = CURDATE()
        ");
        $today_payments = $today_payments_result->fetch_assoc();
        
        $weekly_payments_result = $conn->query("
            SELECT SUM(p.amount) as weekly_amount, COUNT(*) as weekly_count 
            FROM payments p 
            WHERE p.status = 'completed' AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        ");
        $weekly_payments = $weekly_payments_result->fetch_assoc();
        
        $monthly_payments_result = $conn->query("
            SELECT SUM(p.amount) as monthly_amount, COUNT(*) as monthly_count 
            FROM payments p 
            WHERE p.status = 'completed' AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        $monthly_payments = $monthly_payments_result->fetch_assoc();
        ?>
        
        <div class="payment-summary">
            <h3>Payment Summary Dashboard</h3>
            <div class="payment-summary-stats">
                <div class="payment-stat-box">
                    <div class="payment-stat-value">रू <?= number_format($today_payments['today_amount'] ?? 0, 2) ?></div>
                    <div class="payment-stat-label">Today's Collection</div>
                    <div class="payment-stat-sub"><?= $today_payments['today_count'] ?? 0 ?> transactions</div>
                </div>
                <div class="payment-stat-box">
                    <div class="payment-stat-value">रू <?= number_format($weekly_payments['weekly_amount'] ?? 0, 2) ?></div>
                    <div class="payment-stat-label">This Week's Collection</div>
                    <div class="payment-stat-sub"><?= $weekly_payments['weekly_count'] ?? 0 ?> transactions</div>
                </div>
                <div class="payment-stat-box">
                    <div class="payment-stat-value">रू <?= number_format($monthly_payments['monthly_amount'] ?? 0, 2) ?></div>
                    <div class="payment-stat-label">This Month's Collection</div>
                    <div class="payment-stat-sub"><?= $monthly_payments['monthly_count'] ?? 0 ?> transactions</div>
                </div>
                <div class="payment-stat-box">
                    <div class="payment-stat-value">रू <?= number_format($total_payments['total_amount'] ?? 0, 2) ?></div>
                    <div class="payment-stat-label">Total Collection</div>
                    <div class="payment-stat-sub"><?= $total_payments['total_count'] ?? 0 ?> transactions</div>
                </div>
            </div>
        </div>
        
        <form action="admin-dashboard.php" method="get" class="search-form">
            <input type="hidden" name="tab" value="payment_details">
            <input type="text" name="search_payments" placeholder="Search by Payment ID, Username, or Order ID..." value="<?= htmlspecialchars($current_search_query) ?>" class="search-input">
            <button type="submit" class="search-btn">Search</button>
            <?php if (!empty($current_search_query)): ?>
                <a href="admin-dashboard.php?tab=payment_details" class="clear-search-btn">Clear</a>
            <?php endif; ?>
        </form>
        
        <?php
        // Fetch payment details with JOINs for customer info and order items
        $payment_sql = "
            SELECT 
                p.payment_id,
                p.user_id,
                u.username,
                u.firstname,
                u.lastname,
                u.phone,
                p.order_id,
                o.order_time,
                o.order_type,
                p.amount,
                p.payment_method,
                p.status as payment_status,
                p.created_at as payment_date,
                p.pidx,
                -- Get order items with quantities and prices
                (SELECT GROUP_CONCAT(
                    CONCAT(mi.name, ' (x', oi.quantity, ') - रू ', FORMAT(mi.price * oi.quantity, 2)
                ) SEPARATOR ' | ')
                 FROM order_items oi 
                 JOIN menu_item mi ON oi.item_id = mi.item_id 
                 WHERE oi.order_id = p.order_id) as items_list_with_price,
                -- Get total items count
                (SELECT SUM(oi.quantity)
                 FROM order_items oi 
                 WHERE oi.order_id = p.order_id) as total_items
            FROM payments p
            LEFT JOIN users u ON p.user_id = u.user_id
            LEFT JOIN orders o ON p.order_id = o.order_id
            WHERE p.status = 'completed'
        ";
        
        // Add search filter if exists
        if (!empty($current_search_query)) {
            $search_term = $conn->real_escape_string($current_search_query);
            $payment_sql .= " AND (
                p.payment_id LIKE '%$search_term%' OR 
                u.username LIKE '%$search_term%' OR 
                u.firstname LIKE '%$search_term%' OR 
                u.lastname LIKE '%$search_term%' OR 
                p.order_id LIKE '%$search_term%'
            )";
        }
        
        $payment_sql .= " ORDER BY p.created_at DESC";
        
        $payment_result = $conn->query($payment_sql);
        $paymentDetails = [];
        if ($payment_result) {
            while ($row = $payment_result->fetch_assoc()) {
                $paymentDetails[] = $row;
            }
        }
        ?>
        
        <table class="payment-table">
            <thead>
                <tr>
                    <th>Payment ID</th>
                    <th>Customer Details</th>
                    <th>Order ID</th>
                    <th>Order Details</th>
                    <th>Amount</th>
                    <th>Payment Method</th>
                    <th>Payment Date</th>
                    <th>Status</th>
                    <th>Items Ordered</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($paymentDetails)): ?>
                    <tr><td colspan="9" style="text-align: center; padding: 30px;">No payment records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($paymentDetails as $payment): ?>
                        <tr>
                            <td>
                                <strong>#<?= htmlspecialchars($payment['payment_id']) ?></strong>
                                <?php if (!empty($payment['pidx'])): ?>
                                    <br><small style="color: #666; font-size: 0.8em;">PIDX: <?= substr(htmlspecialchars($payment['pidx']), 0, 15) ?>...</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="customer-cell">
                                    <div class="customer-name">
                                        <strong><?= htmlspecialchars($payment['firstname'] . ' ' . $payment['lastname']) ?></strong>
                                        <br>
                                        <span class="customer-username">@<?= htmlspecialchars($payment['username']) ?></span>
                                    </div>
                                    <?php if (!empty($payment['phone'])): ?>
                                        <div class="customer-phone">📞 <?= htmlspecialchars($payment['phone']) ?></div>
                                    <?php endif; ?>
                                    <div class="customer-id">ID: <?= htmlspecialchars($payment['user_id']) ?></div>
                                </div>
                            </td>
                            <td>
                                <strong>Order #<?= htmlspecialchars($payment['order_id']) ?></strong>
                                <br>
                                <span class="order-type">
                                    <?= $payment['order_type'] == 'delivery' ? '🚚 Delivery' : '🍽️ Dine-in' ?>
                                </span>
                                <br>
                                <small style="color: #666;">
                                    <?= date('M d, Y', strtotime($payment['order_time'])) ?>
                                </small>
                            </td>
                            <td>
                                <div class="order-details">
                                    <div>Time: <?= date('h:i A', strtotime($payment['order_time'])) ?></div>
                                    <div>Items: <?= $payment['total_items'] ?? 0 ?></div>
                                </div>
                            </td>
                            <td class="amount-column">
                                <strong>रू <?= number_format($payment['amount'], 2) ?></strong>
                            </td>
                            <td>
                                <span class="payment-method">
                                    <?= htmlspecialchars($payment['payment_method']) ?>
                                </span>
                            </td>
                            <td>
                                <?= date('Y-m-d', strtotime($payment['payment_date'])) ?>
                                <br>
                                <small style="color: #666;">
                                    <?= date('h:i A', strtotime($payment['payment_date'])) ?>
                                </small>
                            </td>
                            <td>
                                <span class="status-badge completed">
                                    <?= ucfirst($payment['payment_status']) ?>
                                </span>
                            </td>
                           <td class="items-list-cell">
    <?php if (!empty($payment['items_list'])): ?>
        <?php 
        $items = explode(', ', $payment['items_list']);
        foreach ($items as $item): 
        ?>
            <div class="order-item">• <?= htmlspecialchars($item) ?></div>
        <?php endforeach; ?>
    <?php else: ?>
        <span style="color: #999;">No items data</span>
    <?php endif; ?>
</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        
      
    </section>
                <?php elseif ($tab == 'users'): ?>
                    <!-- ... existing users section ... -->
                    <section id="users-section">
                        <h2>Manage Users 🧑‍🤝‍🧑</h2>
                        <form action="admin-dashboard.php" method="get" class="search-form">
                            <input type="hidden" name="tab" value="users">
                            <input type="text" name="search_user" placeholder="Search by Username, ID, or Role..." value="<?= htmlspecialchars($current_search_query) ?>" class="search-input">
                            <button type="submit" class="search-btn">Search</button>
                            <?php if (!empty($current_search_query)): ?>
                                <a href="admin-dashboard.php?tab=users" class="clear-search-btn">Clear</a>
                            <?php endif; ?>
                        </form>
                        <table>
                            <thead>
                                <tr>
                                    <th>User ID</th>
                                    <th>Firstname</th>
                                    <th>Lastname</th>
                                    <th>Role</th>
                                    <th>Phone</th>
                                    <th>Address</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($users)): ?>
                                    <tr><td colspan="7">No users found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($user['user_id']) ?></td>
                                            <td><?= htmlspecialchars($user['firstname']) ?></td>
                                            <td><?= htmlspecialchars($user['lastname']) ?></td>
                                            <td><?= htmlspecialchars($user['role']) ?></td>
                                            <td><?= htmlspecialchars($user['phone'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($user['address'] ?? 'N/A') ?></td>
                                            <td>
                                                <form action="admin-dashboard.php" method="post" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this user? This action cannot be undone.');">
                                                    <input type="hidden" name="delete_user">
                                                    <input type="hidden" name="user_id" value="<?= htmlspecialchars($user['user_id']) ?>">
                                                    <button type="submit" class="delete-btn">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>

                <?php elseif ($tab == 'staff'): ?>
                    <!-- ... existing staff section ... -->
                    <section id="staff-section">
                        <h2>Manage Staff 👨‍🍳</h2>
                        <form action="admin-dashboard.php" method="get" class="search-form">
                            <input type="hidden" name="tab" value="staff">
                            <input type="text" name="search_staff" placeholder="Search by Username, ID or Status..." value="<?= htmlspecialchars($current_search_query) ?>" class="search-input">
                            <button type="submit" class="search-btn">Search</button>
                            <?php if (!empty($current_search_query)): ?>
                                <a href="admin-dashboard.php?tab=staff" class="clear-search-btn">Clear</a>
                            <?php endif; ?>
                        </form>
                        <table>
                            <thead>
                                <tr>
                                    <th>Staff ID</th>
                                    <th>First Name</th>
                                    <th>Status</th>
                                    <th>Phone</th>
                                    <th>Address</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($staffs)): ?>
                                    <tr><td colspan="6">No staff found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($staffs as $staff): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($staff['user_id']) ?></td>
                                            <td><?= htmlspecialchars($staff['firstname']) ?></td>
                                            <td>
                                                <?php
                                                if ($staff['staff_status'] === 'approved') {
                                                    echo '<span style="color:green;font-weight:bold">Approved</span>';
                                                } elseif ($staff['staff_status'] === 'pending') {
                                                    echo '<span style="color:orange;font-weight:bold">Pending</span>';
                                                } else {
                                                    echo '<span style="color:red;font-weight:bold">Rejected</span>';
                                                }
                                                ?>
                                            </td>
                                            <td><?= htmlspecialchars($staff['phone'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($staff['address'] ?? 'N/A') ?></td>
                                            <td>
                                                <?php if ($staff['staff_status'] === 'pending'): ?>
                                                    <!-- ACCEPT STAFF -->
                                                    <form action="admin-dashboard.php" method="post" style="display:inline;">
                                                        <input type="hidden" name="approve_staff">
                                                        <input type="hidden" name="staff_id" value="<?= $staff['user_id'] ?>">
                                                        <button type="submit" class="status-btn">Accept</button>
                                                    </form>
                                                    <!-- REJECT STAFF -->
                                                    <form action="admin-dashboard.php" method="post" style="display:inline;" onsubmit="return confirm('Reject and delete this staff permanently?');">
                                                        <input type="hidden" name="reject_staff">
                                                        <input type="hidden" name="staff_id" value="<?= $staff['user_id'] ?>">
                                                        <button type="submit" class="delete-btn">Reject</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span style="color:#555;">No Action</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>

                <?php elseif ($tab == 'menu'): ?>
                    <!-- ... existing menu section ... -->
                    <section id="menu-section">
                        <h2>Manage Menu Items 🍽️</h2>
                        <form action="admin-dashboard.php" method="get" class="search-form">
                            <input type="hidden" name="tab" value="menu">
                            <input type="text" name="search_menu" placeholder="Search by Item Name or Category..." value="<?= htmlspecialchars($current_search_query) ?>" class="search-input">
                            <button type="submit" class="search-btn">Search</button>
                            <?php if (!empty($current_search_query)): ?>
                                <a href="admin-dashboard.php?tab=menu" class="clear-search-btn">Clear</a>
                            <?php endif; ?>
                        </form>
                        <!-- Add Menu Item Form -->
                        <div class="form-container" style="background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 30px;">
                            <h3>Add New Menu Item</h3>
                            <form action="admin-dashboard.php" method="post" class="menu-item-form">
                                <input type="hidden" name="add_menu_item" value="1">
                                <input type="hidden" name="tab" value="menu">
                                <!-- Form fields remain the same -->
                                <div style="display: flex; gap: 20px; margin-bottom: 15px; flex-wrap: wrap;">
                                    <div style="flex: 1; min-width: 200px;">
                                        <label for="item_name" style="display: block; margin-bottom: 5px; font-weight: bold;">Item Name:</label>
                                        <input type="text" id="item_name" name="name" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
                                    </div>
                                    <div style="flex: 1; min-width: 200px;">
                                        <label for="category" style="display: block; margin-bottom: 5px; font-weight: bold;">Category:</label>
                                        <select id="category" name="category" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
                                            <option value="">-- Select Category --</option>
                                            <option value="nepali">Nepali Traditional Food</option>
                                            <option value="thakali">Thakali Food</option>
                                            <option value="lunch">Lunch & Light Meals</option>
                                            <option value="chinese">Chinese Food</option>
                                            <option value="indian">Indian Food</option>
                                            <option value="snacks">Snacks</option>
                                            <option value="drinks">Drinks</option>
                                        </select>
                                    </div>
                                </div>
                                <div style="margin-bottom: 15px;">
                                    <label for="description" style="display: block; margin-bottom: 5px; font-weight: bold;">Description:</label>
                                    <textarea id="description" name="description" rows="3" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; resize: vertical;" placeholder="A brief description of the menu item."></textarea>
                                </div>
                                <div style="display: flex; gap: 20px; margin-bottom: 15px; flex-wrap: wrap; align-items: flex-end;">
                                    <div style="flex: 1; min-width: 100px;">
                                        <label for="price" style="display: block; margin-bottom: 5px; font-weight: bold;">Price (रू):</label>
                                        <input type="number" id="price" name="price" step="0.01" min="0" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
                                    </div>
                                    <div style="flex: 1; min-width: 100px;">
                                        <label for="oldprice" style="display: block; margin-bottom: 5px; font-weight: bold;">Old Price (रू):</label>
                                        <input type="number" id="oldprice" name="oldprice" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
                                    </div>
                                    <div style="flex: 1; min-width: 100px; display: flex; justify-content: flex-end;">
                                        <label style="display: flex; align-items: center; font-weight: bold; cursor: pointer;">
                                            <input type="checkbox" id="available" name="available" value="1" checked style="margin-right: 8px; transform: scale(1.2);">
                                            Available
                                        </label>
                                    </div>
                                </div>
                                <div style="margin-bottom: 20px;">
                                    <label for="photo_url" style="display: block; margin-bottom: 5px; font-weight: bold;">Photo URL (Optional):</label>
                                    <input type="text" id="photo_url" name="photo_url" placeholder="Paste image URL here (e.g., https://example.com/item.jpg)" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
                                </div>
                                <button type="submit" class="add-btn" style="background-color: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; transition: background-color 0.3s; width: 100%;">➕ Add Menu Item</button>
                            </form>
                        </div>
                        
                        <h3 class="data-table-title">Current Menu Items</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Photo</th>
                                    <th>Item Name</th>
                                    <th>Price</th>
                                    <th>Old Price</th>
                                    <th>Category</th>
                                    <th>Available</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($menuItems)): ?>
                                    <tr><td colspan="8">No menu items found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($menuItems as $item): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($item['item_id']) ?></td>
                                            <td>
                                                <?php if (!empty($item['photo'])): ?>
                                                    <img src="<?= htmlspecialchars($item['photo']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;" onerror="this.onerror=null; this.src='https://placehold.co/50x50/e0e0e0/ffffff?text=No+Img';">
                                                                                                    <?php else: ?>
                                                    <img src="https://placehold.co/50x50/e0e0e0/ffffff?text=No+Img" alt="No image" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;">
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($item['name']) ?></td>
                                            <td>Rs.<?= htmlspecialchars(number_format($item['price'], 2)) ?></td>
                                            <td>Rs.<?= htmlspecialchars(number_format($item['old_price'] ?? 0.00, 2)) ?></td>
                                            <td><?= htmlspecialchars($item['category']) ?></td>
                                            <td><?= ($item['available'] == 1) ? 'Yes' : 'No' ?></td>
                                            <td>
                                                <a href="edit_menu.php?item_id=<?= htmlspecialchars($item['item_id']) ?>" class="edit-btn">Edit</a>
                                                <form action="admin-dashboard.php" method="post" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this menu item?');">
                                                    <input type="hidden" name="delete_menu_item">
                                                    <input type="hidden" name="item_id" value="<?= htmlspecialchars($item['item_id']) ?>">
                                                    <button type="submit" class="delete-btn">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>

                <?php elseif ($tab == 'orders'): ?>
                    <section id="orders-section">
                        <h2>All Recent Orders 📋</h2>
                        <form action="admin-dashboard.php" method="get" class="search-form">
                            <input type="hidden" name="tab" value="orders">
                            <input type="text" name="search_orders" placeholder="Search by Order ID, Username, or Status..." value="<?= htmlspecialchars($current_search_query) ?>" class="search-input">
                            <button type="submit" class="search-btn">Search</button>
                            <?php if (!empty($current_search_query)): ?>
                                <a href="admin-dashboard.php?tab=orders" class="clear-search-btn">Clear</a>
                            <?php endif; ?>
                        </form>
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Username</th>
                                    <th>Order Time</th>
                                    <th>Status</th>
                                    <th>Kitchen Status</th>
                                    <th>Type</th>
                                    <th>Total Amount</th>
                                    <th>Items (with quantities)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($orders)): ?>
                                    <tr><td colspan="9">No orders found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($orders as $order): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($order['order_id']) ?></td>
                                            <td><?= htmlspecialchars($order['customer_firstname']) ?></td>
                                            <td><?= htmlspecialchars($order['order_time']) ?></td>
                                            <td><?= htmlspecialchars($order['status']) ?></td>
                                            <td><?= htmlspecialchars($order['kitchen_status']) ?></td>
                                            <td><?= htmlspecialchars($order['order_type']) ?></td>
                                            <td class="amount-column">
                                                <strong>रू <?= number_format($order['total_amount'] ?? 0, 2) ?></strong>
                                            </td>
                                            <td><?= htmlspecialchars($order['items_list'] ?? 'N/A') ?></td>
                                            <td>
                                                <a href="view_order_details.php?order_id=<?= htmlspecialchars($order['order_id']) ?>" class="edit-btn">View Details</a>
                                                <?php if ($order['kitchen_status'] != 'dispatched'): ?>
                                                <form action="admin-dashboard.php" method="post" style="display:inline;">
                                                    <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                                    <button type="submit" name="update_order_inventory" class="status-btn" onclick="return confirm('Update inventory for this order? This will deduct raw materials from stock.')">
                                                        Update Inventory
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>

                <?php elseif ($tab == 'dinein_orders'): ?>
                    <section id="dinein-orders-section">
                        <h2>Recent Dine-in Orders 🍹</h2>
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Username</th>
                                    <th>Order Time</th>
                                    <th>Status</th>
                                    <th>Table Capacity</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($dineInOrders)): ?>
                                    <tr><td colspan="7">No dine-in orders found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($dineInOrders as $order): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($order['order_id']) ?></td>
                                            <td><?= htmlspecialchars($order['customer_firstname']) ?></td>
                                            <td><?= htmlspecialchars($order['order_time']) ?></td>
                                            <td><?= htmlspecialchars($order['status']) ?></td>
                                            <td><?= htmlspecialchars($order['capacity']) ?></td>
                                            <td>
                                                <form action="admin-dashboard.php?tab=dinein_orders" method="post" style="display:inline;">
                                                    <input type="hidden" name="complete_dinein_order">
                                                    <input type="hidden" name="order_id" value="<?= htmlspecialchars($order['order_id']) ?>">
                                                    <button type="submit" class="status-btn complete-btn" <?= ($order['status'] === 'served') ? 'disabled' : '' ?>>Set Served</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>

                <?php elseif ($tab == 'delivery_orders'): ?>
                    <section id="delivery-orders-section">
                        <h2>Recent Delivery Orders 🛵</h2>
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Username</th>
                                    <th>Order Time</th>
                                    <th>Order Status</th>
                                    <th>Assigned Partner</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($deliveryOrders)): ?>
                                    <tr><td colspan="7">No delivery orders found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($deliveryOrders as $order): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($order['order_id']) ?></td>
                                            <td><?= htmlspecialchars($order['customer_firstname']) ?></td>
                                            <td><?= htmlspecialchars($order['order_time']) ?></td>
                                            <td><?= htmlspecialchars($order['status']) ?></td>
                                            <td><?= htmlspecialchars($order['staff_name'] ?? 'Not Assigned') ?></td>
                                            <td>
                                                <form action="admin-dashboard.php?tab=delivery_orders" method="post" class="assign-form">
                                                    <input type="hidden" name="assign_partner">
                                                    <input type="hidden" name="order_id" value="<?= htmlspecialchars($order['order_id']) ?>">
                                                    <select name="staff_id" required>
                                                        <option value="">Select Partner</option>
                                                        <?php if (!empty($deliveryStaff)): ?>
                                                            <?php foreach ($deliveryStaff as $staff): ?>
                                                                <option value="<?= htmlspecialchars($staff['user_id']) ?>" 
                                                                        <?= (isset($order['staff_user_id']) && $order['staff_user_id'] == $staff['user_id']) ? 'selected' : '' ?>>
                                                                    <?= htmlspecialchars($staff['name']) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        <?php else: ?>
                                                            <option value="" disabled>No staff available</option>
                                                        <?php endif; ?>
                                                    </select>
                                                    <button type="submit" class="status-btn search-btn">Assign</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>

               <?php elseif ($tab == 'kitchen_dashboard'): ?>
    <section id="kitchen-dashboard-section">
        <h2>🍳 Kitchen Dashboard</h2>
        
        <!-- Search Form -->
        <form action="admin-dashboard.php" method="get" class="search-form" style="margin-bottom: 20px;">
            <input type="hidden" name="tab" value="kitchen_dashboard">
            <input type="text" name="search_kitchen" placeholder="Search by Order ID, Item Name, or Customer..." 
                   value="<?= htmlspecialchars($current_search_query) ?>" class="search-input">
            <button type="submit" class="search-btn">Search</button>
            <?php if (!empty($current_search_query)): ?>
                <a href="admin-dashboard.php?tab=kitchen_dashboard" class="clear-search-btn">Clear</a>
            <?php endif; ?>
        </form>
        
        <table class="kitchen-table">
            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Items (with quantities)</th>
                    <th>Type</th>
                    <th>Table / Address</th>
                    <th>Total Amount</th>
                    <th>Kitchen Status</th>
                    <th>Update Status</th>
                    <th>Order Time</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($kitchenOrders)): ?>
                    <tr>
                        <td colspan="9" style="text-align:center; padding: 20px;">
                            No orders found in the kitchen queue.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($kitchenOrders as $row): ?>
                    <tr>
                        <td><strong>#<?= htmlspecialchars($row['order_id']) ?></strong></td>
                        
                        <td>
                            <div style="display: flex; flex-direction: column; gap: 2px;">
                                <strong class="customer-badge"><?= htmlspecialchars($row['customer_name']) ?></strong>
                                <?php if (!empty($row['firstname']) || !empty($row['lastname'])): ?>
                                    <small style="color: #666; font-size: 0.85em;">
                                        <?= htmlspecialchars(trim($row['firstname'] . ' ' . $row['lastname'])) ?>
                                    </small>
                                <?php endif; ?>
                            </div>
                        </td>
                        
                        <td class="items-list"><?= $row['items'] ?? '—' ?></td>
                        
                        <td>
                            <?php if ($row['order_type'] == 'delivery'): ?>
                                <span class="status-badge delivery-badge">🚚 Delivery</span>
                            <?php else: ?>
                                <span class="status-badge dinein-badge">🍽️ Dine-in</span>
                            <?php endif; ?>
                        </td>
                        
                        <td>
                            <?php if ($row['order_type'] == 'delivery'): ?>
                                <i>🏠</i> <?= htmlspecialchars($row['delivery_address'] ?? 'Address not specified') ?>
                            <?php else: ?>
                                <i>🪑</i> Table <?= htmlspecialchars($row['table_id'] ?? '—') ?>
                            <?php endif; ?>
                        </td>
                        
                        <td class="amount-column">
                            <strong>रू <?= number_format($row['total_amount'] ?? 0, 2) ?></strong>
                        </td>
                        
                        <td class="kitchen-status <?= $row['kitchen_status'] ?? 'accepted' ?>">
                            <?= ucfirst($row['kitchen_status'] ?? 'accepted') ?>
                        </td>
                        
                        <td>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="order_id" value="<?= $row['order_id'] ?>">
                                <select name="kitchen_status" class="kitchen-select">
                                    <option value="accepted"   <?= ($row['kitchen_status'] ?? '') == 'accepted' ? 'selected' : '' ?>>Accepted</option>
                                    <option value="preparing"  <?= ($row['kitchen_status'] ?? '') == 'preparing' ? 'selected' : '' ?>>Preparing</option>
                                    <option value="dispatched" <?= ($row['kitchen_status'] ?? '') == 'dispatched' ? 'selected' : '' ?>>Dispatched</option>
                                    <option value="completed"  <?= ($row['kitchen_status'] ?? '') == 'completed' ? 'selected' : '' ?>>Completed</option>
                                </select>
                                <button type="submit" name="update_kitchen_status" class="kitchen-update-btn">Update</button>
                            </form>
                        </td>
                        
                        <td style="font-size: 0.9em; color: #555;">
                            <?= htmlspecialchars($row['order_time']) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        
        <?php if (!empty($kitchenOrders)): ?>
        <div class="kitchen-summary">
            <h4>📊 Kitchen Status Summary</h4>
            <div class="summary-stats">
                <?php
                $statusCounts = [
                    'accepted' => 0,
                    'preparing' => 0,
                    'dispatched' => 0,
                    'completed' => 0
                ];
                
                foreach ($kitchenOrders as $order) {
                    $status = $order['kitchen_status'] ?? 'accepted';
                    if (isset($statusCounts[$status])) {
                        $statusCounts[$status]++;
                    }
                }
                ?>
                <div class="summary-stat">
                    <div style="color: #3498db;"><?= $statusCounts['accepted'] ?></div>
                    <div>Accepted</div>
                </div>
                <div class="summary-stat">
                    <div style="color: #f39c12;"><?= $statusCounts['preparing'] ?></div>
                    <div>Preparing</div>
                </div>
                <div class="summary-stat">
                    <div style="color: #27ae60;"><?= $statusCounts['dispatched'] ?></div>
                    <div>Dispatched</div>
                </div>
                <div class="summary-stat">
                    <div style="color: #7d3c98;"><?= $statusCounts['completed'] ?></div>
                    <div>Completed</div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </section>
                <?php elseif ($tab == 'inventory'): ?>
                    <section id="inventory-section">
                        <h2>Manage Inventory 📦</h2>
                        <form action="admin-dashboard.php" method="get" class="search-form">
                            <input type="hidden" name="tab" value="inventory">
                            <input type="text" name="search_inventory" placeholder="Search by Item Name or ID..." value="<?= htmlspecialchars($current_search_query) ?>" class="search-input">
                            <button type="submit" class="search-btn">Search</button>
                            <?php if (!empty($current_search_query)): ?>
                                <a href="admin-dashboard.php?tab=inventory" class="clear-search-btn">Clear</a>
                            <?php endif; ?>
                        </form>
                        <div class="form-container">
                            <h3>Add New Inventory Item</h3>
                            <div class="form-container">
                                <form action="admin-dashboard.php" method="post">
                                    <input type="text" name="name" placeholder="Item Name" required>
                                    <input type="number" name="quantity" placeholder="Quantity" required>
                                    <input type="text" name="unit" placeholder="Unit (kg, pcs, ltr)" required>
                                    <input type="number" name="minimum_level" placeholder="Minimum Level" required>
                                    <button type="submit" name="add_inventory">Add Item</button>
                                </form>
                            </div>
                        </div>
                        <h3 class="data-table-title">Current Inventory</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Quantity</th>
                                    <th>Unit</th>
                                    <th>Minimum Level</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($inventory)): ?>
                                    <tr><td colspan="6">No inventory items found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($inventory as $item): ?>
                                        <tr class="<?= ($item['quantity'] <= $item['minimum_level']) ? 'low-stock' : '' ?>">
                                            <td><?= htmlspecialchars($item['inventory_id']) ?></td>
                                            <td><?= htmlspecialchars($item['name']) ?></td>
                                            <td><?= htmlspecialchars($item['quantity']) ?></td>
                                            <td><?= htmlspecialchars($item['unit']) ?></td>
                                            <td><?= htmlspecialchars($item['minimum_level']) ?></td>
                                            <td>
                                                <a href="edit_inventory.php?inventory_id=<?= htmlspecialchars($item['inventory_id']) ?>" class="edit-btn">Edit</a>
                                                <form action="admin-dashboard.php" method="post" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this inventory item?');">
                                                    <input type="hidden" name="delete_inventory_item">
                                                    <input type="hidden" name="inventory_id" value="<?= htmlspecialchars($item['inventory_id']) ?>">
                                                    <button type="submit" class="delete-btn">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>
                    
                <?php elseif ($tab == 'inventory_raw'): ?>
                    <section id="inventory-raw-section">
                        <h2>📦 Inventory Raw Materials/Recipe Management</h2>
                        
                        <div class="form-section">
                            <h3>Add New Raw Material Item</h3>
                            <form method="POST">
                                <div class="form-row">
                                    <input type="text" name="raw_name" placeholder="Item Name (e.g., Flour, Milk)" required>
                                    <input type="number" name="raw_quantity" placeholder="Initial Quantity" min="0" required>
                                </div>
                                <div class="form-row">
                                    <input type="text" name="raw_unit" placeholder="Unit (e.g., kg, liters, units)" required>
                                    <input type="number" name="raw_minimum_level" placeholder="Minimum Stock Level" min="1" required>
                                </div>
                                <button type="submit" name="add_raw_item">Add Raw Material</button>
                            </form>
                        </div>

                        <h3>Current Raw Materials Stock Levels</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>Item ID</th>
                                    <th>Name</th>
                                    <th>Current Stock</th>
                                    <th>Unit</th>
                                    <th>Minimum Level</th>
                                    <th>Status</th>
                                    <th>Last Updated</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($inventoryRaw)): ?>
                                    <tr>
                                        <td colspan="8" style="text-align: center;">No raw material items found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($inventoryRaw as $item): 
                                        $is_low = floatval($item['quantity']) < (int)$item['minimum_level'];
                                    ?>
                                        <tr class="<?= $is_low ? 'low-stock' : '' ?>">
                                            <td><?= htmlspecialchars($item['inventory_id']) ?></td>
                                            <td><?= htmlspecialchars($item['name']) ?></td>
                                            <td><?= number_format($item['quantity'], 2) ?></td>
                                            <td><?= htmlspecialchars($item['unit']) ?></td>
                                            <td><?= htmlspecialchars($item['minimum_level']) ?></td>
                                            <td>
                                                <?= $is_low ? '🚨 LOW STOCK' : '✅ Sufficient' ?>
                                            </td>
                                            <td><?= date('Y-m-d H:i', strtotime($item['last_updated'])) ?></td>
                                            <td>
                                                <button onclick="openRawModal(<?= $item['inventory_id'] ?>, '<?= htmlspecialchars($item['name']) ?>', '<?= number_format($item['quantity'], 2) ?>', <?= $item['minimum_level'] ?>)">
                                                    Restock/Update
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>
<?php elseif ($tab == 'manage_recipes'): ?>
    <section id="manage-recipes-section">
        <h2>📋 Manage Recipes</h2>
        
        <?php
        // Handle recipe deletion
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_recipe_item'])) {
            $recipe_id = (int)$_POST['recipe_id'];
            
            $sql = "DELETE FROM recipes WHERE recipe_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $recipe_id);
            
            if ($stmt->execute()) {
                $message = "✓ Recipe item deleted successfully.";
                $message_type = 'success';
            } else {
                $message = "Error deleting recipe item: " . $stmt->error;
                $message_type = 'error';
            }
            $stmt->close();
        }
        ?>
        
        <?php if (!empty($message)): ?>
            <div class="message-container <?= $message_type ?>">
                <?= $message ?>
            </div>
        <?php endif; ?>
        
        <div class="form-section">
            <h3>Add Recipe Item</h3>
            <form method="POST">
                <div class="form-row">
                    <select name="item_id" required style="padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
                        <option value="">Select Menu Item</option>
                        <?php if (isset($menu_items) && !empty($menu_items)): ?>
                            <?php foreach ($menu_items as $item): ?>
                                <option value="<?= $item['item_id'] ?>"><?= htmlspecialchars($item['name']) ?></option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    
                    <select name="inventory_id" required style="padding: 10px; border: 1px solid #ccc; border-radius: 4px;">
                        <option value="">Select Raw Material</option>
                        <?php if (isset($inventory_items) && !empty($inventory_items)): ?>
                            <?php foreach ($inventory_items as $inv): ?>
                                <option value="<?= $inv['inventory_id'] ?>"><?= htmlspecialchars($inv['name']) ?></option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                
                <div class="form-row">
                    <input type="number" name="quantity_used" step="0.01" min="0.01" placeholder="Quantity Used" required>
                    <input type="text" name="unit_used" placeholder="Unit (kg, liters, units)" required>
                </div>
                
                <button type="submit" name="add_recipe_item" style="padding: 10px 20px; background-color: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;">
                    Add Recipe Item
                </button>
            </form>
        </div>

        <h3>Current Recipes</h3>
        <table class="recipe-table">
            <thead>
                <tr>
                    <th>Recipe ID</th>
                    <th>Menu Item</th>
                    <th>Raw Material</th>
                    <th>Quantity Used</th>
                    <th>Unit</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recipeItems)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center;">No recipe items found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recipeItems as $recipe): ?>
                        <tr>
                            <td><?= htmlspecialchars($recipe['recipe_id']) ?></td>
                            <td><?= htmlspecialchars($recipe['item_name']) ?></td>
                            <td><?= htmlspecialchars($recipe['inventory_name']) ?></td>
                            <td><?= number_format($recipe['quantity_used'], 2) ?></td>
                            <td><?= htmlspecialchars($recipe['unit_used']) ?></td>
                            <td>
                                <!-- EDIT BUTTON - Opens in new page -->
                                <a href="edit_recipe.php?id=<?= $recipe['recipe_id'] ?>" 
                                   style="background-color: #007bff; color: white; padding: 5px 10px; border: none; border-radius: 3px; cursor: pointer; margin-right: 5px; text-decoration: none; display: inline-block;">
                                    Edit
                                </a>
                                
                                <!-- DELETE BUTTON -->
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this recipe item?');">
                                    <input type="hidden" name="recipe_id" value="<?= $recipe['recipe_id'] ?>">
                                    <button type="submit" name="delete_recipe_item" style="background-color: #dc3545; color: white; padding: 5px 10px; border: none; border-radius: 3px; cursor: pointer;">
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

                <?php elseif ($tab == 'tables'): ?>
                    <section id="tables-section">
                        <h2>Manage Tables 🪑</h2>
                        <div class="form-container">
                            <h3>Add New Table</h3>
                            <div class="form-container">
                                <form action="admin-dashboard.php" method="post">
                                    <input type="number" name="capacity" placeholder="Seating Capacity" required>
                                    <select name="status" required>
                                        <option value="">Select Status</option>
                                        <option value="available">Available</option>
                                        <option value="occupied">Occupied</option>
                                        <option value="reserved">Reserved</option>
                                    </select>
                                    <button type="submit" name="add_table">Add Table</button>
                                </form>
                            </div>
                        </div>
                        <h3 class="data-table-title">Current Tables</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Capacity</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($tables)): ?>
                                    <tr><td colspan="4">No tables found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($tables as $table): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($table['table_id']) ?></td>
                                            <td><?= htmlspecialchars($table['capacity']) ?></td>
                                            <td><?= htmlspecialchars($table['status']) ?></td>
                                            <td>
                                                <a href="edit_table.php?table_id=<?= $table['table_id'] ?>" class="edit-btn">Edit</a>
                                                <form action="admin-dashboard.php" method="post" style="display:inline;" onsubmit="return confirm('Delete this table?');">
                                                    <input type="hidden" name="delete_table">
                                                    <input type="hidden" name="table_id" value="<?= $table['table_id'] ?>">
                                                    <button type="submit" class="delete-btn">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>

               <?php elseif ($tab == 'reservations'): ?>
                    <section id="reservations-section">
                        <h2>Recent Reservations 📅</h2>
                        <table>
                            <thead>
                                <tr>
                                    <th>Reservation ID</th>
                                    <th>Username</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Change Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($reservations)): ?>
                                    <tr><td colspan="6">No reservations found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($reservations as $reservation): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($reservation['reservation_id']) ?></td>
                                            <td><?= htmlspecialchars($reservation['username']) ?></td>
                                            <td><?= htmlspecialchars($reservation['reservation_date']) ?></td>
                                            <td><?= htmlspecialchars($reservation['reservation_time']) ?></td>
                                            <td>
                                                <?php 
                                                $status = strtolower($reservation['status'] ?? 'pending');
                                                $badge_class = 'badge-pending';
                                                
                                                if ($status === 'confirmed' || $status === 'accepted') {
                                                    $badge_class = 'badge-confirmed';
                                                } elseif ($status === 'rejected') {
                                                    $badge_class = 'badge-cancelled';
                                                } elseif ($status === 'completed') {
                                                    $badge_class = 'badge-completed';
                                                }
                                                ?>
                                                <span class="badge <?= $badge_class ?>">
                                                    <?= ucfirst($status) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <form method="POST" style="display: flex; gap: 5px; align-items: center;">
                                                    <input type="hidden" name="reservation_id" value="<?= htmlspecialchars($reservation['reservation_id']) ?>">
                                                    
                                                    <select name="new_status" class="status-select" onchange="this.form.submit()">
                                                        <?php 
                                                        $current_status = isset($reservation['status']) ? strtolower($reservation['status']) : 'pending'; 
                                                        ?>
                                                        <option value="pending"   <?= $current_status == 'pending' ? 'selected' : '' ?>>Pending</option>
                                                        <option value="confirmed" <?= $current_status == 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                                                        <option value="accepted"  <?= $current_status == 'accepted' ? 'selected' : '' ?>>Accepted</option>
                                                        <option value="rejected"  <?= $current_status == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                                        <option value="completed" <?= $current_status == 'completed' ? 'selected' : '' ?>>Completed</option>
                                                    </select>
                                                    
                                                    <input type="hidden" name="update_reservation_status" value="1">
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <!-- Modal for Restocking Raw Materials -->
    <div id="restockRawModal" class="modal">
      <div class="modal-content">
        <span class="close" onclick="closeRawModal()">&times;</span>
        <h2>Update Raw Material: <span id="modalRawItemName"></span></h2>
        <form method="POST">
            <input type="hidden" name="inventory_id" id="modalRawInventoryId">
            
            <div class="form-group">
                <label for="raw_current_stock">Current Stock:</label>
                <input type="text" id="raw_current_stock" readonly> 
            </div>
            
            <div class="form-group">
                <label for="restock_amount">Quantity to Add (Restock/Receive):</label>
                <input type="number" name="restock_amount" id="raw_restock_amount" value="0.00" step="0.01" min="0" required>
            </div>

            <div class="form-group">
                <label for="new_min_level">New Minimum Stock Level:</label>
                <input type="number" name="new_min_level" id="raw_new_min_level" min="1" required>
            </div>
            
            <button type="submit" name="update_raw_item" style="margin-top: 15px;">Confirm Update</button>
        </form>
      </div>
    </div>
    
    <script>
        // Modal functionality for Raw Materials
        const rawModal = document.getElementById('restockRawModal');
        const rawModalIdField = document.getElementById('modalRawInventoryId');
        const rawModalItemName = document.getElementById('modalRawItemName');
        const rawCurrentStockField = document.getElementById('raw_current_stock');
        const rawNewMinLevelField = document.getElementById('raw_new_min_level');
        const rawRestockAmountField = document.getElementById('raw_restock_amount');

        function openRawModal(id, name, quantity, minLevel) {
            rawModal.style.display = 'block';
            rawModalIdField.value = id;
            rawModalItemName.textContent = name;
            rawCurrentStockField.value = quantity;
            rawNewMinLevelField.value = minLevel;
            rawRestockAmountField.value = '0.00';
        }

        function closeRawModal() {
            rawModal.style.display = 'none';
        }

        // Close the modal if the user clicks outside of it
        window.onclick = function(event) {
            if (event.target == rawModal) {
                closeRawModal();
            }
        }
        
        // Auto-hide messages after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const messageContainer = document.querySelector('.message-container');
            if (messageContainer) {
                setTimeout(() => {
                    messageContainer.style.opacity = '0';
                    messageContainer.style.maxHeight = '0';
                    messageContainer.style.padding = '0 20px';
                    messageContainer.style.marginBottom = '0';
                }, 5000);
            }
        });
    </script>
</body>
</html>