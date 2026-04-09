<?php
error_reporting(0);
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Include the database connection file
include_once 'connection.php';

// Initialize variables
$message = '';
$current_username = 'Guest';
$user_id = $_SESSION['user_id'];

// ================= SEND MESSAGE (CUSTOMER → ADMIN) =================
if (isset($_POST['send_message'])) {
    $message_text = trim($_POST['message']);
    
    // Validate message
    if (empty($message_text)) {
        $message = "✗ Error: Message cannot be empty.";
    } else {
        $sql = "INSERT INTO messages 
                (sender_id, sender_role, receiver_role, message)
                VALUES (?, 'customer', 'admin', ?)";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("is", $user_id, $message_text);
        if ($stmt->execute()) {
            $message = "✓ Message sent successfully to admin.";
        } else {
            $message = "✗ Error sending message: " . $stmt->error;
        }
        $stmt->close();
    }
}

// Fetch the logged-in user's username
$sql_user = "SELECT username FROM users WHERE user_id = ?";
$stmt_user = $conn->prepare($sql_user);
if ($stmt_user) {
    $stmt_user->bind_param("i", $user_id);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    if ($row = $result_user->fetch_assoc()) {
        $current_username = $row['username'];
    }
    $stmt_user->close();
}

// INITIALIZE VARIABLES FOR TABS
$active_orders = [];
$pending_order_ids = [];
$grand_total_rs = 0;
$all_tables = [];

// FETCH PENDING ORDERS & CALCULATE TOTALS
$sql_active = "SELECT o.order_id, o.order_type, o.order_time, COALESCE(o.status, 'pending') as status
               FROM orders o WHERE o.user_id = ? 
               AND (LOWER(o.status) = 'pending' OR o.status = '' OR o.status IS NULL)
               ORDER BY o.order_time DESC";

$stmt_active = $conn->prepare($sql_active);
$stmt_active->bind_param("i", $user_id);
$stmt_active->execute();
$res_active = $stmt_active->get_result();

while ($row = $res_active->fetch_assoc()) {
    $oid = $row['order_id'];
    // Sum price for this specific order
    $sql_p = "SELECT SUM(mi.price * oi.quantity) as total FROM order_items oi 
              JOIN menu_item mi ON oi.item_id = mi.item_id WHERE oi.order_id = ?";
    $stmt_p = $conn->prepare($sql_p);
    $stmt_p->bind_param("i", $oid);
    $stmt_p->execute();
    $p_res = $stmt_p->get_result()->fetch_assoc();
    
    $order_total = $p_res['total'] ?? 0;
    if ($order_total > 0) {
        $row['total_price'] = $order_total;
        $active_orders[] = $row;
        $pending_order_ids[] = $oid;
        $grand_total_rs += $order_total;
    }
    $stmt_p->close();
}
$stmt_active->close();
$bulk_order_string = implode(', ', $pending_order_ids);

// FETCH TABLES FOR DROPDOWN using prepared statement
$sql_tables = "SELECT table_id, capacity FROM tables ORDER BY table_id";
$stmt_tables = $conn->prepare($sql_tables);
$stmt_tables->execute();
$result_tables = $stmt_tables->get_result();
while($t = $result_tables->fetch_assoc()) { 
    $all_tables[] = $t; 
}
$stmt_tables->close();

// ================= HANDLE NEW RESERVATION =================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_reservation'])) {
    $table_id = $_POST['table_id'];
    $reservation_date = $_POST['reservation_date'];
    $reservation_time = $_POST['start_time'];
    $party_size = $_POST['party_size'];
    
    $conn->begin_transaction();

    try {
        // Check for overlapping reservations
        $sql_check = "SELECT * FROM reservations WHERE table_id = ? AND reservation_date = ? AND reservation_time = ?";
        $stmt_check = $conn->prepare($sql_check);
        $stmt_check->bind_param("iss", $table_id, $reservation_date, $reservation_time);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        
        if ($result_check->num_rows > 0) {
            throw new Exception("This table is already reserved for the selected time slot.");
        }
        $stmt_check->close();

        // Check table capacity
        $sql_capacity = "SELECT capacity FROM tables WHERE table_id = ?";
        $stmt_capacity = $conn->prepare($sql_capacity);
        $stmt_capacity->bind_param("i", $table_id);
        $stmt_capacity->execute();
        $result_capacity = $stmt_capacity->get_result();
        $table = $result_capacity->fetch_assoc();
        $stmt_capacity->close();

        if ($party_size > $table['capacity']) {
            throw new Exception("Party size exceeds table capacity (Max: {$table['capacity']}).");
        }

        // Insert reservation WITH party_size
        $sql_reserve = "INSERT INTO reservations (user_id, table_id, reservation_date, reservation_time, party_size, status) 
                       VALUES (?, ?, ?, ?, ?, 'pending')";
        $stmt_reserve = $conn->prepare($sql_reserve);
        $stmt_reserve->bind_param("iissi", $user_id, $table_id, $reservation_date, $reservation_time, $party_size);
        
        if (!$stmt_reserve->execute()) {
            throw new Exception("Database error: " . $stmt_reserve->error);
        }
        $stmt_reserve->close();

        $conn->commit();
        $message = "✓ Reservation successfully placed! Table $table_id on $reservation_date at $reservation_time";
    } catch (Exception $e) {
        $conn->rollback();
        $message = "✗ Error: " . $e->getMessage();
    }
}

// ================= HANDLE NEW ORDERS =================
if ($_SERVER["REQUEST_METHOD"] == "POST" && (isset($_POST['submit_dinein_order']) || isset($_POST['submit_delivery_order']))) {
    // Get menu items with quantities
    $menu_items = [];
    $item_quantities = [];
    
    if (isset($_POST['menu_items']) && is_array($_POST['menu_items'])) {
        foreach ($_POST['menu_items'] as $item_id => $quantity) {
            $quantity = intval($quantity);
            if ($quantity > 0) {
                $menu_items[] = $item_id;
                // Store quantity for each item
                for ($i = 0; $i < $quantity; $i++) {
                    $item_quantities[] = $item_id;
                }
            }
        }
    }

    if (empty($menu_items)) {
        $message = "✗ Error: Please select at least one menu item for your order.";
    } else {
        // Determine order type
        $order_type = '';
        $table_id = null;
        $delivery_address = null;
        $delivery_charge = 0.00; // Initialize delivery charge

        if (isset($_POST['submit_dinein_order'])) {
            $order_type = 'dine-in';
            $table_id = $_POST['table_id'] ?? null;
            if (!$table_id) {
                $message = "✗ Error: Please select a table for your dine-in order.";
            }
        } elseif (isset($_POST['submit_delivery_order'])) {
            $order_type = 'delivery';
            $delivery_address = $_POST['delivery_address'] ?? null;
            
            // Apply delivery charge for Birtamode area
            $delivery_charge = 200.00;
            
            if (!$delivery_address) {
                $message = "✗ Error: Please provide a delivery address.";
            } else {
                // Check if address contains Birtamode (case-insensitive)
                if (stripos($delivery_address, 'birtamode') !== false) {
                    $message = "✓ Delivery charge of Rs. 200 applied for Birtamode area.";
                }
            }
        }
        
        if (empty($message) && !empty($order_type)) {
            $conn->begin_transaction();

            try {
                // Tally up the items ordered with quantities
                $item_quantities_count = array_count_values($item_quantities); 

                // --- 1. CHECK INVENTORY STOCK FOR ALL ITEMS ---
                $sql_check_stock = "SELECT i.name, r.quantity_used, i.quantity, i.unit
                                    FROM recipes r
                                    JOIN inventory i ON r.inventory_id = i.inventory_id
                                    WHERE r.item_id = ?";
                $stmt_check_stock = $conn->prepare($sql_check_stock);

                if (!$stmt_check_stock) {
                    throw new Exception("Could not prepare stock check statement: " . $conn->error);
                }
                
                foreach ($item_quantities_count as $item_id => $item_quantity_ordered) {
                    $stmt_check_stock->bind_param("i", $item_id);
                    $stmt_check_stock->execute();
                    $result_stock = $stmt_check_stock->get_result();

                    while ($row_stock = $result_stock->fetch_assoc()) {
                        $needed = $row_stock['quantity_used'] * $item_quantity_ordered;
                        // Use floatval for accurate comparison against the inventory quantity
                        if (floatval($row_stock['quantity']) < $needed) {
                            throw new Exception("Insufficient stock: Not enough '{$row_stock['name']}'. Needed: " . number_format($needed, 2) . " {$row_stock['unit']}. Current: " . number_format(floatval($row_stock['quantity']), 2) . " {$row_stock['unit']}.");
                        }
                    }
                    $stmt_check_stock->data_seek(0); // Rewind for the next item check
                }
                $stmt_check_stock->close();

                // 2. Insert into orders table
                // Use NULL for $table_id_sql when it's delivery or null
                $table_id_sql = ($order_type === 'dine-in' && $table_id) ? $table_id : null;
                
                if ($table_id_sql === null) {
                    $sql_order = "INSERT INTO orders (user_id, order_type, status, order_time) 
                                  VALUES (?, ?, 'pending', NOW())";
                    $stmt_order = $conn->prepare($sql_order);
                    $stmt_order->bind_param("is", $user_id, $order_type);
                } else {
                    $sql_order = "INSERT INTO orders (user_id, order_type, table_id, status, order_time) 
                                 VALUES (?, ?, ?, 'pending', NOW())";
                    $stmt_order = $conn->prepare($sql_order);
                    $stmt_order->bind_param("isi", $user_id, $order_type, $table_id_sql);
                }
                
                if (!$stmt_order->execute()) {
                    throw new Exception("Could not create order: " . $stmt_order->error);
                }
                $order_id = $conn->insert_id;
                $stmt_order->close();
                
                // 3. If delivery, insert into delivery_orders with delivery charge
                if ($order_type === 'delivery') {
                    $sql_delivery = "INSERT INTO delivery_orders (order_id, user_id, delivery_address, delivery_status, delivery_charge) 
                                    VALUES (?, ?, ?, 'pending', ?)";
                    $stmt_delivery = $conn->prepare($sql_delivery);
                    $stmt_delivery->bind_param("iisd", $order_id, $user_id, $delivery_address, $delivery_charge);
                    if (!$stmt_delivery->execute()) {
                        throw new Exception("Could not create delivery details.");
                    }
                    $stmt_delivery->close();
                }
                
                // 4. INSERT ORDER ITEMS & DEDUCT INVENTORY STOCK
                $sql_items = "INSERT INTO order_items (order_id, item_id, quantity) VALUES (?, ?, ?)";
                $stmt_items = $conn->prepare($sql_items);

                $sql_deduct = "UPDATE inventory i
                               JOIN recipes r ON i.inventory_id = r.inventory_id
                               SET i.quantity = i.quantity - (r.quantity_used * ?)
                               WHERE r.item_id = ?";
                $stmt_deduct = $conn->prepare($sql_deduct);

                foreach ($item_quantities_count as $item_id => $item_quantity_ordered) {
                    // Insert order item with correct quantity
                    $stmt_items->bind_param("iii", $order_id, $item_id, $item_quantity_ordered);
                    if (!$stmt_items->execute()) {
                        throw new Exception("Could not add item ID $item_id to order.");
                    }
                    
                    // Deduct inventory (using 'di' for double-int binding for quantity/item_id)
                    $stmt_deduct->bind_param("di", $item_quantity_ordered, $item_id);
                    if (!$stmt_deduct->execute()) {
                        throw new Exception("Could not deduct inventory for item ID $item_id: " . $stmt_deduct->error);
                    }
                }
                $stmt_items->close();
                $stmt_deduct->close();

                $conn->commit();
                $delivery_msg = $order_type === 'delivery' ? " (including Rs. 200 delivery charge)" : "";
                $message = "✓ " . ucfirst($order_type) . " order #$order_id successfully placed with " . count($item_quantities_count) . " unique items!" . $delivery_msg;
            } catch (Exception $e) {
                $conn->rollback();
                $message = "✗ Error placing " . $order_type . " order: " . $e->getMessage();
            }
        }
    }
}

// Get filter parameters with sanitization
$selected_category = isset($_GET['category']) ? $conn->real_escape_string($_GET['category']) : '';
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'name-asc';
$search_query = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

// Fetch categories using prepared statement
$categories = [];
$sql_categories = "SELECT DISTINCT category FROM menu_item WHERE category IS NOT NULL AND category != '' ORDER BY category ASC";
$stmt_categories = $conn->prepare($sql_categories);
$stmt_categories->execute();
$result_categories = $stmt_categories->get_result();
while($row = $result_categories->fetch_assoc()) {
    $categories[] = $row['category'];
}
$stmt_categories->close();

// Build menu query with parameterized query for safety
$sql_menu = "SELECT item_id, name, description, price, old_price, category, photo, available 
             FROM menu_item WHERE available = 1";

$params = [];
$types = '';

if (!empty($selected_category)) {
    $sql_menu .= " AND category = ?";
    $params[] = $selected_category;
    $types .= 's';
}

if (!empty($search_query)) {
    $search_term = "%" . $search_query . "%";
    $sql_menu .= " AND (name LIKE ? OR description LIKE ?)";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= 'ss';
}

switch ($sort_by) {
    case 'name-desc':
        $sql_menu .= " ORDER BY name DESC";
        break;
    case 'price-asc':
        $sql_menu .= " ORDER BY price ASC";
        break;
    case 'price-desc':
        $sql_menu .= " ORDER BY price DESC";
        break;
    default:
        $sql_menu .= " ORDER BY name ASC";
        break;
}

$menu = [];
$stmt_menu = $conn->prepare($sql_menu);
if (!empty($params)) {
    $stmt_menu->bind_param($types, ...$params);
}
$stmt_menu->execute();
$result_menu = $stmt_menu->get_result();

while($row = $result_menu->fetch_assoc()) {
    $menu[$row['category']][] = $row;
}
$stmt_menu->close();

// ================= FETCH ACTIVE ORDERS =================
$active_orders = [];
if ($user_id) {
    $sql_active_orders = "SELECT
                            o.order_id,
                            o.order_type,
                            o.order_time,
                            COALESCE(o.status, 'pending') as status,
                            t.table_id,
                            t.capacity AS table_capacity,
                            d.delivery_address,
                            d.delivery_status,
                            COALESCE(d.delivery_charge, 0) as delivery_charge
                        FROM orders o
                        LEFT JOIN tables t ON o.table_id = t.table_id
                        LEFT JOIN delivery_orders d ON o.order_id = d.order_id
                        WHERE (o.status = 'pending' OR o.status IS NULL OR o.status = '')
                        AND o.user_id = ?
                        ORDER BY o.order_time DESC";
    
    $stmt_active_orders = $conn->prepare($sql_active_orders);
    if ($stmt_active_orders) {
        $stmt_active_orders->bind_param("i", $user_id);
        $stmt_active_orders->execute();
        $result_active_orders = $stmt_active_orders->get_result();
        
        while ($row = $result_active_orders->fetch_assoc()) {
            $order_id = $row['order_id'];
            
            // Fetch items for the order with quantities
            $sql_items = "SELECT mi.name, oi.quantity, mi.price, (oi.quantity * mi.price) as item_total 
                          FROM order_items oi 
                          JOIN menu_item mi ON oi.item_id = mi.item_id 
                          WHERE oi.order_id = ?";
            $stmt_items = $conn->prepare($sql_items);
            
            $items = [];
            $order_total = 0;
            if ($stmt_items) {
                $stmt_items->bind_param("i", $order_id);
                $stmt_items->execute();
                $result_items = $stmt_items->get_result();
                
                while ($item_row = $result_items->fetch_assoc()) {
                    $items[] = htmlspecialchars($item_row['name']) . ' (x' . htmlspecialchars($item_row['quantity']) . ')';
                    $order_total += $item_row['item_total'];
                }
                $stmt_items->close();
            }
            
            // Add delivery charge to total if it's a delivery order
            if ($row['order_type'] === 'delivery' && isset($row['delivery_charge'])) {
                $order_total += floatval($row['delivery_charge']);
            }
            
            $row['items'] = !empty($items) ? implode(', ', $items) : 'No items';
            $row['total_price'] = $order_total; // Add total price for this order
            $active_orders[] = $row;
        }
        $stmt_active_orders->close();
    }
}

// ================= FETCH PAYMENT HISTORY WITH ORDERED ITEMS (FIXED) =================
$payment_history = [];
$total_spent = 0;
$total_transactions = 0;
$completed_count = 0;
$pending_count = 0;

if ($user_id) {
    // Fetch payments and their associated orders
    $sql_payments = "SELECT 
                        p.payment_id,
                        p.amount,
                        p.payment_method,
                        p.status as payment_status,
                        p.created_at as payment_date,
                        p.pidx as transaction_id,
                        p.order_ids,
                        p.order_id as single_order_id
                    FROM payments p
                    WHERE p.user_id = ?
                    ORDER BY p.created_at DESC";
    
    $stmt_payments = $conn->prepare($sql_payments);
    $stmt_payments->bind_param("i", $user_id);
    $stmt_payments->execute();
    $result_payments = $stmt_payments->get_result();
    
    while ($payment = $result_payments->fetch_assoc()) {
        $payment_status = strtolower(trim($payment['payment_status']));
        
        $order_ids = [];
        $payment_total = floatval($payment['amount']);
        
        // Determine which order(s) this payment is for
        if (!empty($payment['order_ids'])) {
            // Multiple orders in one payment (comma separated)
            $order_ids = array_map('trim', explode(',', $payment['order_ids']));
        } elseif (!empty($payment['single_order_id'])) {
            // Single order payment
            $order_ids = [$payment['single_order_id']];
        }
        
        $orders_data = [];
        $all_items = [];
        $order_total_sum = 0;
        $has_paid_order = false;
        
        foreach ($order_ids as $oid) {
            // Fetch order details including payment_status from orders table
            $sql_order_detail = "SELECT 
                                    o.order_id,
                                    o.order_type,
                                    o.order_time,
                                    o.status as order_status,
                                    o.payment_status as order_payment_status,
                                    d.delivery_address,
                                    d.delivery_status,
                                    COALESCE(d.delivery_charge, 0) as delivery_charge
                                FROM orders o
                                LEFT JOIN delivery_orders d ON o.order_id = d.order_id
                                WHERE o.order_id = ? AND o.user_id = ?";
            
            $stmt_order_detail = $conn->prepare($sql_order_detail);
            $stmt_order_detail->bind_param("ii", $oid, $user_id);
            $stmt_order_detail->execute();
            $order_detail = $stmt_order_detail->get_result()->fetch_assoc();
            $stmt_order_detail->close();
            
            if ($order_detail) {
                // Check if order has been paid (from orders table)
                if ($order_detail['order_payment_status'] == 'paid') {
                    $has_paid_order = true;
                }
                
                // Fetch items for this order
                $sql_items = "SELECT 
                                mi.name, 
                                oi.quantity, 
                                mi.price, 
                                (oi.quantity * mi.price) as item_total 
                            FROM order_items oi 
                            JOIN menu_item mi ON oi.item_id = mi.item_id 
                            WHERE oi.order_id = ?";
                $stmt_items = $conn->prepare($sql_items);
                $stmt_items->bind_param("i", $oid);
                $stmt_items->execute();
                $result_items = $stmt_items->get_result();
                
                $items_list = [];
                $order_subtotal = 0;
                while ($item = $result_items->fetch_assoc()) {
                    $items_list[] = [
                        'name' => $item['name'],
                        'quantity' => $item['quantity'],
                        'price' => floatval($item['price']),
                        'item_total' => floatval($item['item_total'])
                    ];
                    $order_subtotal += floatval($item['item_total']);
                    $all_items[] = $item['name'] . ' (x' . $item['quantity'] . ')';
                }
                $stmt_items->close();
                
                // Add delivery charge if applicable
                $delivery_charge = floatval($order_detail['delivery_charge'] ?? 0);
                $order_total_with_charge = $order_subtotal + $delivery_charge;
                $order_total_sum += $order_total_with_charge;
                
                $orders_data[] = [
                    'order_id' => $oid,
                    'order_type' => $order_detail['order_type'],
                    'order_time' => $order_detail['order_time'],
                    'order_status' => $order_detail['order_status'],
                    'order_payment_status' => $order_detail['order_payment_status'],
                    'delivery_address' => $order_detail['delivery_address'] ?? null,
                    'delivery_status' => $order_detail['delivery_status'] ?? null,
                    'delivery_charge' => $delivery_charge,
                    'items' => $items_list,
                    'subtotal' => $order_subtotal,
                    'total' => $order_total_with_charge
                ];
            }
        }
        
        // Determine final payment status
        $final_payment_status = $payment_status;
        if ($payment_status == 'completed' || $payment_status == 'complete') {
            $final_payment_status = 'completed';
        } elseif ($has_paid_order) {
            $final_payment_status = 'completed';
        } elseif (empty($order_ids)) {
            $final_payment_status = $payment_status;
        } else {
            $final_payment_status = 'pending';
        }
        
        // Calculate totals
        if ($final_payment_status == 'completed') {
            $total_spent += $payment_total;
            $completed_count++;
        } else {
            $pending_count++;
        }
        $total_transactions++;
        
        $payment_history[] = [
            'payment_id' => $payment['payment_id'],
            'amount' => $payment_total,
            'payment_method' => $payment['payment_method'],
            'payment_status' => $final_payment_status,
            'payment_date' => $payment['payment_date'],
            'transaction_id' => $payment['transaction_id'],
            'order_ids' => $order_ids,
            'orders_data' => $orders_data,
            'all_items' => !empty($all_items) ? implode(', ', array_unique($all_items)) : 'No items',
            'total_items_count' => count($all_items)
        ];
    }
    $stmt_payments->close();
}

// ================= FETCH ACTIVE RESERVATIONS =================
$active_reservations = [];
if ($user_id) {
    $sql_active_reservations = "SELECT
                                r.reservation_id,
                                r.reservation_date,
                                r.reservation_time,
                                r.party_size,
                                t.table_id,
                                t.capacity AS table_capacity,
                                r.status
                            FROM reservations r
                            JOIN tables t ON r.table_id = t.table_id
                            WHERE (r.status = 'pending' OR r.status = 'confirmed')
                            AND r.reservation_date >= CURDATE()
                            AND r.user_id = ?
                            ORDER BY r.reservation_date, r.reservation_time ASC";
    
    $stmt_active_reservations = $conn->prepare($sql_active_reservations);
    if ($stmt_active_reservations) {
        $stmt_active_reservations->bind_param("i", $user_id);
        $stmt_active_reservations->execute();
        $result_active_reservations = $stmt_active_reservations->get_result();
        
        while($row = $result_active_reservations->fetch_assoc()) {
            $active_reservations[] = $row;
        }
        $stmt_active_reservations->close();
    }
}

// ================= FETCH RECOMMENDED ITEMS (Best-Sellers) =================
$recommended_items = [];
$sql_recommend = "SELECT 
                    mi.item_id, mi.name, mi.price, mi.photo, 
                    COUNT(oi.item_id) AS total_orders
                  FROM order_items oi
                  JOIN menu_item mi ON oi.item_id = mi.item_id
                  GROUP BY mi.item_id, mi.name, mi.price, mi.photo
                  ORDER BY total_orders DESC
                  LIMIT 5";

$result_recommend = $conn->query($sql_recommend);
if ($result_recommend) {
    while ($row = $result_recommend->fetch_assoc()) {
        $recommended_items[] = $row;
    }
}

// ================= FETCH CUSTOMER'S MOST PREFERRED ITEMS =================
$most_preferred_items = [];

// Method 1: Items ordered by most unique customers
$sql_preferred = "SELECT 
    mi.item_id, 
    mi.name, 
    mi.price, 
    mi.photo,
    COUNT(DISTINCT o.user_id) as unique_customers,
    COUNT(oi.order_item_id) as total_orders
FROM menu_item mi
LEFT JOIN order_items oi ON mi.item_id = oi.item_id
LEFT JOIN orders o ON oi.order_id = o.order_id
WHERE mi.available = 1
GROUP BY mi.item_id, mi.name, mi.price, mi.photo
HAVING unique_customers > 0
ORDER BY unique_customers DESC, total_orders DESC
LIMIT 3";

$result_preferred = $conn->query($sql_preferred);
if ($result_preferred) {
    while ($row = $result_preferred->fetch_assoc()) {
        $most_preferred_items[] = $row;
    }
}

// Method 2: Alternative - Items with highest repeat orders from same customers
if (empty($most_preferred_items)) {
    $sql_alternative = "SELECT 
        mi.item_id, 
        mi.name, 
        mi.price, 
        mi.photo,
        COUNT(oi.order_item_id) as repeat_orders
    FROM menu_item mi
    JOIN order_items oi ON mi.item_id = oi.item_id
    JOIN orders o ON oi.order_id = o.order_id
    WHERE mi.available = 1
    AND o.user_id IN (
        SELECT user_id 
        FROM orders 
        GROUP BY user_id 
        HAVING COUNT(order_id) > 1
    )
    GROUP BY mi.item_id, mi.name, mi.price, mi.photo
    ORDER BY repeat_orders DESC
    LIMIT 3";
    
    $result_alt = $conn->query($sql_alternative);
    if ($result_alt) {
        while ($row = $result_alt->fetch_assoc()) {
            $most_preferred_items[] = $row;
        }
    }
}

// If still empty, show some popular items by default
if (empty($most_preferred_items) && !empty($recommended_items)) {
    $most_preferred_items = array_slice($recommended_items, 0, 3);
}

// ================= FETCH ADMIN MESSAGES =================
$received_msgs = [];
$sql_admin_msgs = "SELECT message, created_at 
                   FROM messages 
                   WHERE receiver_role IN ('customer','all') 
                   ORDER BY created_at DESC 
                   LIMIT 10";

$result_msgs = $conn->query($sql_admin_msgs);
if ($result_msgs) {
    while ($row = $result_msgs->fetch_assoc()) {
        $received_msgs[] = $row;
    }
}

// ================= FETCH BEST CUSTOMER OF THE WEEK =================
$best_customer = null;
$sql_best_customer = "SELECT 
    u.user_id,
    u.username,
    u.firstname,
    u.lastname,
    u.phone,
    COALESCE(SUM(p.amount), 0) as weekly_spent,
    COUNT(DISTINCT o.order_id) as weekly_orders,
    COUNT(DISTINCT o.order_id) as total_orders,
    -- Get favorite items
    (SELECT GROUP_CONCAT(DISTINCT mi.name ORDER BY oi.order_item_id DESC SEPARATOR ', ')
     FROM orders o2
     JOIN order_items oi ON o2.order_id = oi.order_id
     JOIN menu_item mi ON oi.item_id = mi.item_id
     WHERE o2.user_id = u.user_id
     ORDER BY o2.order_time DESC
     LIMIT 3) as favorite_items,
    -- Get last order date
    MAX(o.order_time) as last_order_date
FROM users u
LEFT JOIN orders o ON u.user_id = o.user_id
LEFT JOIN payments p ON o.order_id = p.order_id AND p.status = 'completed'
WHERE u.role = 'customer' 
  AND o.order_time >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
GROUP BY u.user_id
HAVING weekly_spent > 0
ORDER BY weekly_spent DESC, weekly_orders DESC
LIMIT 1";

$result_best = $conn->query($sql_best_customer);
if ($result_best && $result_best->num_rows > 0) {
    $best_customer = $result_best->fetch_assoc();
}

// ✅ Calculate correct total for active orders
$display_grand_total = 0;
$bulk_order_ids = [];

if (!empty($active_orders)) {
    foreach ($active_orders as $order) {
        $order_total = $order['total_price'] ?? 0;
        $display_grand_total += $order_total;
        $bulk_order_ids[] = $order['order_id'];
    }
}

$bulk_order_string = implode(',', $bulk_order_ids);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restaurant Order & Reservation Dashboard</title>
    <link rel="stylesheet" href="styles/customer-dashboard__.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Payment History Tab CSS - Only for this tab -->
    <link rel="stylesheet" href="styles/payment-history.css">
    <style>
        /* Payment History Tab Styles */
        .payment-history-container {
            padding: 20px 0;
        }
        .payment-filters {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        .payment-filter-btn {
            padding: 8px 20px;
            border: 2px solid #667eea;
            background: white;
            color: #667eea;
            border-radius: 25px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
        }
        .payment-filter-btn:hover, .payment-filter-btn.active {
            background: #667eea;
            color: white;
        }
        .payment-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 25px;
            overflow: hidden;
            transition: transform 0.3s ease;
        }
        .payment-card:hover {
            transform: translateY(-3px);
        }
        .payment-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .payment-header h4 {
            margin: 0;
            font-size: 18px;
        }
        .payment-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-completed {
            background: #d4edda;
            color: #155724;
        }
        .badge-pending {
            background: #fff3cd;
            color: #856404;
        }
        .payment-body {
            padding: 20px;
        }
        .order-detail {
            border: 1px solid #eee;
            border-radius: 10px;
            margin-bottom: 15px;
            padding: 15px;
            background: #f9f9f9;
        }
        .order-detail:last-child {
            margin-bottom: 0;
        }
        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #ddd;
        }
        .order-id {
            font-weight: bold;
            color: #667eea;
        }
        .order-type {
            font-size: 12px;
            padding: 3px 10px;
            border-radius: 15px;
            background: #e0e0e0;
        }
        .order-type.dine-in { background: #d4edda; color: #155724; }
        .order-type.delivery { background: #d1ecf1; color: #0c5460; }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
        }
        .items-table th, .items-table td {
            padding: 8px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .items-table th {
            background: #f0f0f0;
            font-weight: 600;
        }
        .order-total {
            text-align: right;
            font-weight: bold;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #ddd;
        }
        .delivery-info {
            background: #e8f4fd;
            padding: 10px;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 14px;
        }
        .empty-state-payment {
            text-align: center;
            padding: 50px;
            color: #666;
            background: #f9f9f9;
            border-radius: 15px;
        }
        .payment-summary {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-around;
            flex-wrap: wrap;
        }
        .summary-stat {
            text-align: center;
        }
        .summary-stat .stat-value {
            font-size: 28px;
            font-weight: bold;
        }
        .summary-stat .stat-label {
            font-size: 14px;
            opacity: 0.9;
        }
    </style>
</head>
<body>

   <nav class="navbar">
    <div class="navbar-title-container">
        <h1>BhojanBazaar Customer Dashboard</h1>
        <h2>Welcome, <span class="username"><?= htmlspecialchars($current_username) ?></span> !</h2>
    </div>
    <ul>
        <li><a href="#dine-in-tab" class="tab-link active" data-tab="dine-in-tab">Dine-In Order</a></li>
        <li><a href="#delivery-tab" class="tab-link" data-tab="delivery-tab">Delivery Order</a></li>
        <li><a href="#active-orders-tab" class="tab-link" data-tab="active-orders-tab">Active Orders</a></li>
        <li><a href="#reserve-table-tab" class="tab-link" data-tab="reserve-table-tab">Reserve Table</a></li>
        <li><a href="#active-reservations-tab" class="tab-link" data-tab="active-reservations-tab">Reservations</a></li>
        <li><a href="#payment-history-tab" class="tab-link" data-tab="payment-history-tab">Payment History & Items</a></li>
        <li><a href="edit_customer_profile.php" class="secondary-link">Edit Profile</a></li>
        <li>
            <a href="delete_customer_profile.php" class="secondary-link delete-link"
                onclick="return confirm('WARNING: Are you sure you want to delete your profile? This action is permanent and will delete all your associated orders and reservations.')">
                Delete Profile
            </a>
        </li>
        <li><a href="logout.php" class="secondary-link">Logout</a></li>
    </ul>
</nav>

    <div class="main-content">
        <!-- Top Section Tabs -->
        <div class="top-section-tabs">
            <button class="top-tab active" data-top-tab="messages-tab">📢 Messages from Admin</button>
            <button class="top-tab" data-top-tab="feedback-tab">💬 Send Feedback</button>
            <button class="top-tab" data-top-tab="recommendations-tab">🔥 Best-Selling Dishes</button>
            <button class="top-tab" data-top-tab="customer-preference-tab">👍 Customer's Top Picks</button>
            <button class="top-tab" data-top-tab="best-customer-tab">👑 Customer of the Week</button>
        </div>

        <!-- Top Section Content -->
        <div class="top-section-content">
            <!-- Messages Tab -->
            <div id="messages-tab" class="top-tab-content active">
                <h3>Messages from Admin</h3>
                <div class="messages-list">
                    <?php if (empty($received_msgs)): ?>
                        <p class="empty-state">No messages yet.</p>
                    <?php else: ?>
                        <?php foreach ($received_msgs as $msg): ?>
                            <div class="message-item">
                                <p><?= htmlspecialchars($msg['message']) ?></p>
                                <small><?= date('Y-m-d H:i A', strtotime($msg['created_at'])) ?></small>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Feedback Tab -->
            <div id="feedback-tab" class="top-tab-content">
                <h3>Send Feedback to Admin</h3>
                <form method="POST" class="feedback-form">
                    <textarea name="message" placeholder="Write your feedback or suggestion..." required <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>></textarea>
                    <button type="submit" name="send_message" class="feedback-btn" <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>Send Message</button>
                </form>
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <p class="error-small">Please log in to send feedback.</p>
                <?php endif; ?>
            </div>

            <!-- Recommendations Tab -->
            <div id="recommendations-tab" class="top-tab-content">
                <h3>🔥 Best-Selling Dishes (All Time)</h3>
                <div class="recommendations-grid">
                    <?php if (empty($recommended_items)): ?>
                        <p class="empty-state">No sales data available yet to generate recommendations.</p>
                    <?php else: ?>
                        <?php foreach ($recommended_items as $item): 
                            $image_src = !empty($item['photo']) ? $item['photo'] : 'https://placehold.co/400x300/e0e0e0/555?text=No+Image';
                        ?>
                            <div class="recommendation-card">
                                <img src="<?= htmlspecialchars($image_src) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                                <span class="recommendation-badge">Top Seller</span>
                                <div class="recommendation-details">
                                    <h4><?= htmlspecialchars($item['name']) ?></h4>
                                    <p class="recommendation-price">Rs. <?= number_format($item['price'], 2) ?></p>
                                    <p class="recommendation-stats">Ordered <?= $item['total_orders'] ?> times</p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Customer's Most Preferred Items Tab -->
            <div id="customer-preference-tab" class="top-tab-content">
                <h3>👍 Customer's Most Preferred Items</h3>
                <div class="recommendations-grid">
                    <?php if (empty($most_preferred_items)): ?>
                        <p class="empty-state">No customer preference data available yet.</p>
                    <?php else: ?>
                        <?php foreach ($most_preferred_items as $item): 
                            $image_src = !empty($item['photo']) ? $item['photo'] : 'https://placehold.co/400x300/e0e0e0/555?text=No+Image';
                        ?>
                            <div class="preference-card">
                                <img src="<?= htmlspecialchars($image_src) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                                <span class="preference-badge">Customer Favorite</span>
                                <div class="preference-details">
                                    <h4><?= htmlspecialchars($item['name']) ?></h4>
                                    <p class="preference-price">Rs. <?= number_format($item['price'], 2) ?></p>
                                    <p class="preference-stats">
                                        <?php if (isset($item['unique_customers'])): ?>
                                            ❤️ <?= $item['unique_customers'] ?> customers love this
                                        <?php endif; ?>
                                        <?php if (isset($item['total_orders'])): ?>
                                            <br>🔄 Ordered <?= $item['total_orders'] ?> times
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Best Customer Tab -->
            <div id="best-customer-tab" class="top-tab-content">
                <h3>👑 Customer of the Week</h3>
                <?php if ($best_customer): ?>
                    <div class="best-customer-tab-card">
                        <div class="tab-crown-section">
                            <div class="tab-crown-icon">👑</div>
                            <div class="tab-crown-text">
                                <h4>#1 Customer This Week</h4>
                                <p>Based on orders placed in the last 7 days</p>
                            </div>
                        </div>
                        
                        <div class="tab-customer-profile">
                            <div class="tab-avatar">
                                <?php 
                                $initials = substr($best_customer['firstname'] ?? '', 0, 1) . substr($best_customer['lastname'] ?? '', 0, 1);
                                if (empty($initials)) $initials = substr($best_customer['username'] ?? '', 0, 2);
                                ?>
                                <div class="tab-avatar-circle"><?= strtoupper($initials) ?></div>
                            </div>
                            
                            <div class="tab-customer-details">
                                <h4><?= htmlspecialchars($best_customer['firstname'] . ' ' . $best_customer['lastname']) ?></h4>
                                <p class="tab-customer-username">@<?= htmlspecialchars($best_customer['username']) ?></p>
                                <?php if (!empty($best_customer['phone'])): ?>
                                    <p class="tab-customer-phone">📞 <?= htmlspecialchars($best_customer['phone']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="tab-stats-grid">
                            <div class="tab-stat-item">
                                <div class="tab-stat-icon">💰</div>
                                <div class="tab-stat-info">
                                    <div class="tab-stat-value">रू <?= number_format($best_customer['weekly_spent'], 2) ?></div>
                                    <div class="tab-stat-label">Weekly Spend</div>
                                </div>
                            </div>
                            
                            <div class="tab-stat-item">
                                <div class="tab-stat-icon">📦</div>
                                <div class="tab-stat-info">
                                    <div class="tab-stat-value"><?= $best_customer['weekly_orders'] ?></div>
                                    <div class="tab-stat-label">Weekly Orders</div>
                                </div>
                            </div>
                            
                            <div class="tab-stat-item">
                                <div class="tab-stat-icon">🏆</div>
                                <div class="tab-stat-info">
                                    <div class="tab-stat-value"><?= $best_customer['total_orders'] ?></div>
                                    <div class="tab-stat-label">Total Orders</div>
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($best_customer['favorite_items']): ?>
                        <div class="tab-favorite-items">
                            <h5>🌟 Favorite Items:</h5>
                            <div class="tab-items-list">
                                <?php 
                                $items = explode(', ', $best_customer['favorite_items']);
                                foreach ($items as $item): 
                                ?>
                                    <span class="tab-item-tag"><?= htmlspecialchars($item) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($best_customer['last_order_date']): ?>
                        <div class="tab-last-order">
                            <p>⏱️ Last order: <?= date('M d, Y', strtotime($best_customer['last_order_date'])) ?></p>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="tab-motivation-section">
                        <p><strong>Want to be next week's featured customer?</strong> Place more orders to increase your ranking!</p>
                        <button onclick="document.querySelector('.tab-link[data-tab=\"dine-in-tab\"]').click()" class="tab-motivation-btn">🍽️ Start Ordering Now</button>
                    </div>
                <?php else: ?>
                    <div class="tab-no-customer">
                        <div class="tab-empty-icon">👑</div>
                        <h4>No Customer of the Week Yet</h4>
                        <p>Be the first to earn this title by placing orders this week!</p>
                        <button onclick="document.querySelector('.tab-link[data-tab=\"dine-in-tab\"]').click()" class="tab-place-order-btn">Place Your First Order</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Message Container -->
        <?php if (!empty($message)): 
            $is_error = stripos($message, '✗') !== false || stripos($message, 'Error') !== false;
        ?>
            <div class="message-container <?= $is_error ? 'error' : 'success' ?>">
                <p><?= htmlspecialchars($message) ?></p>
            </div>
        <?php endif; ?>

        <!-- Main Tabs Content -->
        <!-- Dine-In Tab -->
        <div id="dine-in-tab" class="tab-content active card">
            <h2>Place New Dine-In Order 🍽️ <span id="total-items-dinein" class="total-items-count" style="display: none;">0</span></h2>

            <div class="menu-controls">
                <form action="" method="get" class="filter-form">
                    <input type="hidden" name="tab" value="dine-in-tab">
                    <div class="form-group">
                        <input type="text" name="search" placeholder="Search menu items..." value="<?= htmlspecialchars($search_query) ?>">
                    </div>
                    <div class="form-group">
                        <select name="category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>" <?= ($selected_category === $cat) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <select name="sort">
                            <option value="name-asc" <?= ($sort_by === 'name-asc') ? 'selected' : '' ?>>Name: A-Z</option>
                            <option value="name-desc" <?= ($sort_by === 'name-desc') ? 'selected' : '' ?>>Name: Z-A</option>
                            <option value="price-asc" <?= ($sort_by === 'price-asc') ? 'selected' : '' ?>>Price: Low to High</option>
                            <option value="price-desc" <?= ($sort_by === 'price-desc') ? 'selected' : '' ?>>Price: High to Low</option>
                        </select>
                    </div>
                    <button type="submit" class="btn filter-btn">Apply Filters</button>
                </form>
            </div>

            <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>#dine-in-tab" method="post" id="dinein-order-form">
                <div class="form-group table-select-group">
                    <label for="table_id_dinein">Select Table:</label>
                    <select id="table_id_dinein" name="table_id" required <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>
                        <option value="">-- Choose a table --</option>
                        <?php foreach ($all_tables as $table): ?>
                            <option value="<?= htmlspecialchars($table['table_id']) ?>">
                                Table <?= htmlspecialchars($table['table_id']) ?> (Capacity: <?= htmlspecialchars($table['capacity']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <h3>Menu Items <small>(Set quantity and click "Add to Order")</small></h3>
                <div class="menu-selection-area">
                    <?php if (empty($menu)): ?>
                        <p class="empty-state">No menu items found for the selected criteria.</p>
                    <?php else: ?>
                        <?php foreach ($menu as $category => $items): ?>
                            <div class="category-section">
                                <h4 class="category-title"><?= htmlspecialchars($category) ?></h4>
                                <div class="menu-grid">
                                    <?php foreach ($items as $item): 
                                        $is_discount = (float)$item['old_price'] > (float)$item['price'] && (float)$item['old_price'] > 0;
                                        $image_src = !empty($item['photo']) ? $item['photo'] : 'https://placehold.co/400x300/e0e0e0/555?text=No+Image';
                                    ?>
                                        <div class="menu-item-card">
                                            <img src="<?= htmlspecialchars($image_src) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="item-photo" onerror="this.onerror=null; this.src='https://placehold.co/400x300/e0e0e0/555?text=Image+Not+Found';">
                                            <?php if ($is_discount): ?>
                                                <span class="badge discount-badge">🔥 SALE!</span>
                                            <?php endif; ?>
                                            <div class="item-details">
                                                <h4 class="item-name"><?= htmlspecialchars($item['name']) ?> <span class="selected-item-badge" id="badge-<?= htmlspecialchars($item['item_id']) ?>" style="display: none;">0</span></h4>
                                                <p class="item-description"><?= htmlspecialchars(substr($item['description'] ?? 'No description', 0, 70)) ?><?= strlen($item['description'] ?? '') > 70 ? '...' : '' ?></p>
                                                <div class="price-section">
                                                    <?php if ($is_discount): ?>
                                                        <span class="old-price">Rs. <?= number_format((float)$item['old_price'], 2) ?></span>
                                                    <?php endif; ?>
                                                    <span class="current-price">Rs. <?= number_format((float)$item['price'], 2) ?></span>
                                                </div>
                                                <div class="item-controls-wrapper">
                                                    <div class="quantity-section">
                                                        <span class="quantity-label">Quantity:</span>
                                                        <div class="quantity-controls">
                                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                                <button type="button" class="quantity-btn minus-btn" data-item-id="<?= htmlspecialchars($item['item_id']) ?>">-</button>
                                                                <input type="number" name="menu_items[<?= htmlspecialchars($item['item_id']) ?>]" value="0" min="0" max="99" class="quantity-input" id="input-<?= htmlspecialchars($item['item_id']) ?>" data-item-id="<?= htmlspecialchars($item['item_id']) ?>" data-item-price="<?= htmlspecialchars($item['price']) ?>" data-item-name="<?= htmlspecialchars($item['name']) ?>">
                                                                <button type="button" class="quantity-btn plus-btn" data-item-id="<?= htmlspecialchars($item['item_id']) ?>">+</button>
                                                            </div>
                                                            <button type="button" class="add-to-order-btn" data-item-id="<?= htmlspecialchars($item['item_id']) ?>">Add to Order</button>
                                                            <div class="item-status" id="status-<?= htmlspecialchars($item['item_id']) ?>" style="display: none;">✓ Added to order</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Order Summary -->
                <div class="order-summary" id="dinein-order-summary" style="display: none;">
                    <h4>Order Summary</h4>
                    <div id="dinein-summary-items"></div>
                    <div class="summary-item">
                        <span>Total Items:</span>
                        <span id="dinein-total-items">0</span>
                    </div>
                    <div class="summary-item">
                        <span>Total Amount:</span>
                        <span id="dinein-total-amount">Rs. 0.00</span>
                    </div>
                </div>
                
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <p class="error-small">Please log in to place an order.</p>
                <?php endif; ?>
                <button type="submit" name="submit_dinein_order" class="btn submit-order-btn" <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>Place Dine-In Order</button>
            </form>
        </div>
        
       
        <div id="delivery-tab" class="tab-content card">
            <h2>Place New Delivery Order 🛵 <span id="total-items-delivery" class="total-items-count" style="display: none;">0</span></h2>
              <div class="delivery-note">
        <strong>Note:</strong> A delivery charge of Rs. 200 will be applied for all orders in Birtamode area. This charge will be automatically added to your order total.
    </div>
    
            <div class="menu-controls">
                <form action="" method="get" class="filter-form">
                    <input type="hidden" name="tab" value="delivery-tab">
                    <div class="form-group">
                        <input type="text" name="search" placeholder="Search menu items..." value="<?= htmlspecialchars($search_query) ?>">
                    </div>
                    <div class="form-group">
                        <select name="category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>" <?= ($selected_category === $cat) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <select name="sort">
                            <option value="name-asc" <?= ($sort_by === 'name-asc') ? 'selected' : '' ?>>Name: A-Z</option>
                            <option value="name-desc" <?= ($sort_by === 'name-desc') ? 'selected' : '' ?>>Name: Z-A</option>
                            <option value="price-asc" <?= ($sort_by === 'price-asc') ? 'selected' : '' ?>>Price: Low to High</option>
                            <option value="price-desc" <?= ($sort_by === 'price-desc') ? 'selected' : '' ?>>Price: High to Low</option>
                        </select>
                    </div>
                    <button type="submit" class="btn filter-btn">Apply Filters</button>
                </form>
            </div>
            
            <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>#delivery-tab" method="post" id="delivery-order-form">
                <div class="form-group delivery-address-group">
                    <label for="delivery_address">Delivery Address:</label>
                    <textarea id="delivery_address" name="delivery_address" placeholder="Enter full delivery address" rows="3" required <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>></textarea>
                </div>
                
                <h3>Menu Items <small>(Set quantity and click "Add to Order")</small></h3>
                <div class="menu-selection-area">
                    <?php if (empty($menu)): ?>
                        <p class="empty-state">No menu items found for the selected criteria.</p>
                    <?php else: ?>
                        <?php foreach ($menu as $category => $items): ?>
                            <div class="category-section">
                                <h4 class="category-title"><?= htmlspecialchars($category) ?></h4>
                                <div class="menu-grid">
                                    <?php foreach ($items as $item): 
                                        $is_discount = (float)$item['old_price'] > (float)$item['price'] && (float)$item['old_price'] > 0;
                                        $image_src = !empty($item['photo']) ? $item['photo'] : 'https://placehold.co/400x300/e0e0e0/555?text=No+Image';
                                    ?>
                                        <div class="menu-item-card">
                                            <img src="<?= htmlspecialchars($image_src) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="item-photo" onerror="this.onerror=null; this.src='https://placehold.co/400x300/e0e0e0/555?text=Image+Not+Found';">
                                            <?php if ($is_discount): ?>
                                                <span class="badge discount-badge">🔥 SALE!</span>
                                            <?php endif; ?>
                                            <div class="item-details">
                                                <h4 class="item-name"><?= htmlspecialchars($item['name']) ?> <span class="selected-item-badge" id="delivery-badge-<?= htmlspecialchars($item['item_id']) ?>" style="display: none;">0</span></h4>
                                                <p class="item-description"><?= htmlspecialchars(substr($item['description'] ?? 'No description', 0, 70)) ?><?= strlen($item['description'] ?? '') > 70 ? '...' : '' ?></p>
                                                <div class="price-section">
                                                    <?php if ($is_discount): ?>
                                                        <span class="old-price">Rs. <?= number_format((float)$item['old_price'], 2) ?></span>
                                                    <?php endif; ?>
                                                    <span class="current-price">Rs. <?= number_format((float)$item['price'], 2) ?></span>
                                                </div>
                                                <div class="item-controls-wrapper">
                                                    <div class="quantity-section">
                                                        <span class="quantity-label">Quantity:</span>
                                                        <div class="quantity-controls">
                                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                                <button type="button" class="quantity-btn minus-btn" data-item-id="<?= htmlspecialchars($item['item_id']) ?>" data-form="delivery">-</button>
                                                                <input type="number" name="menu_items[<?= htmlspecialchars($item['item_id']) ?>]" value="0" min="0" max="99" class="quantity-input" id="delivery-input-<?= htmlspecialchars($item['item_id']) ?>" data-item-id="<?= htmlspecialchars($item['item_id']) ?>" data-item-price="<?= htmlspecialchars($item['price']) ?>" data-item-name="<?= htmlspecialchars($item['name']) ?>">
                                                                <button type="button" class="quantity-btn plus-btn" data-item-id="<?= htmlspecialchars($item['item_id']) ?>" data-form="delivery">+</button>
                                                            </div>
                                                            <button type="button" class="add-to-order-btn" data-item-id="<?= htmlspecialchars($item['item_id']) ?>" data-form="delivery">Add to Order</button>
                                                            <div class="item-status" id="delivery-status-<?= htmlspecialchars($item['item_id']) ?>" style="display: none;">✓ Added to order</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Order Summary -->
                <div class="order-summary" id="delivery-order-summary" style="display: none;">
                    <h4>Order Summary</h4>
                    <div id="delivery-summary-items"></div>
                    <div class="summary-item">
                        <span>Total Items:</span>
                        <span id="delivery-total-items">0</span>
                    </div>
                    <div class="summary-item">
                        <span>Total Amount:</span>
                        <span id="delivery-total-amount">Rs. 0.00</span>
                    </div>
                </div>

                <?php if (!isset($_SESSION['user_id'])): ?>
                    <p class="error-small">Please log in to place an order.</p>
                <?php endif; ?>
                <button type="submit" name="submit_delivery_order" class="btn submit-order-btn" <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>Place Delivery Order</button>
            </form>
        </div>

       <!-- Active Orders Tab -->
<div id="active-orders-tab" class="tab-content card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
        <h2>My Active Orders 🧾</h2>

        <?php if (isset($_SESSION['user_id']) && $display_grand_total > 0): ?>
            <form action="khalti-payment/checkout.php" method="POST">
                <input type="hidden" name="order_id" value="ALL: <?= htmlspecialchars($bulk_order_string) ?>">
                <input type="hidden" name="total_amount" value="<?= $display_grand_total ?>">
                <button type="submit" class="btn-khalti-small" style="padding:12px 24px;font-size:16px;">
                    Pay All Pending (Rs. <?= number_format($display_grand_total, 2) ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="order-list">
        <?php if (!isset($_SESSION['user_id'])): ?>
            <p class="empty-state">Please log in to view your orders.</p>
        <?php elseif (empty($active_orders)): ?>
            <p class="empty-state">You have no active orders at the moment.</p>
        <?php else: ?>
            <?php foreach ($active_orders as $order): 
                $order_total = $order['total_price'] ?? 0;
                $item_total = $order_total - floatval($order['delivery_charge'] ?? 0);
            ?>
                <div class="order-item">
                    <h3>
                        Order #<?= htmlspecialchars($order['order_id']) ?>
                        <span class="order-status">(<?= htmlspecialchars(ucfirst($order['status'])) ?>)</span>
                    </h3>

                    <p class="order-type">
                        <strong>Type:</strong>
                        <span class="badge <?= $order['order_type'] === 'dine-in' ? 'badge-dinein' : 'badge-delivery' ?>">
                            <?= htmlspecialchars(ucfirst($order['order_type'])) ?>
                        </span>
                        <?php if ($order['order_type'] === 'dine-in' && !empty($order['table_id'])): ?>
                            (Table: <?= htmlspecialchars($order['table_id']) ?>)
                        <?php endif; ?>
                    </p>

                    <?php if ($order['order_type'] === 'delivery' && !empty($order['delivery_address'])): ?>
                        <p><strong>Delivery Address:</strong> <?= htmlspecialchars($order['delivery_address']) ?></p>
                        <p><strong>Delivery Status:</strong>
                            <span class="badge badge-pending"><?= htmlspecialchars($order['delivery_status']) ?></span>
                        </p>
                    <?php endif; ?>

                    <p><strong>Items:</strong> <?= $order['items'] ?></p>
                    
                    <!-- Price Breakdown -->
                    <div class="price-breakdown">
                        <p><strong>Items Total:</strong> Rs. <?= number_format($item_total, 2) ?></p>
                        <?php if ($order['order_type'] === 'delivery' && isset($order['delivery_charge']) && floatval($order['delivery_charge']) > 0): ?>
                            <p><strong>Delivery Charge:</strong> Rs. <?= number_format(floatval($order['delivery_charge']), 2) ?></p>
                        <?php endif; ?>
                        <p class="order-total"><strong>Order Total:</strong>
                            <span class="price-highlight">Rs. <?= number_format($order_total, 2) ?></span>
                        </p>
                    </div>
                    
                    <p class="order-time">
                        <strong>Order Time:</strong>
                        <?= date('Y-m-d H:i A', strtotime($order['order_time'])) ?>
                    </p>

                    <div style="display:flex;gap:10px;margin-top:10px;">
                        <form action="khalti-payment/checkout.php" method="POST">
                            <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                            <input type="hidden" name="total_amount" value="<?= $order_total ?>">
                            <button type="submit" class="btn-khalti-small">Pay This Order (Rs. <?= number_format($order_total, 2) ?>)</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="total-summary">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <h3 style="margin:0;">All Orders Total</h3>
                    <h3 style="margin:0;color:#dc3545;">Rs. <?= number_format($display_grand_total, 2) ?></h3>
                </div>
                <?php 
                $total_delivery_charge = 0;
                $total_items_amount = 0;
                foreach ($active_orders as $order) {
                    $item_total = $order['total_price'] - floatval($order['delivery_charge'] ?? 0);
                    $total_items_amount += $item_total;
                    $total_delivery_charge += floatval($order['delivery_charge'] ?? 0);
                }
                ?>
                <div class="breakdown-summary">
                    <p style="margin-top:5px;color:#666;font-size:14px;">
                        Items: Rs. <?= number_format($total_items_amount, 2) ?>
                        <?php if ($total_delivery_charge > 0): ?>
                            • Delivery: Rs. <?= number_format($total_delivery_charge, 2) ?>
                        <?php endif; ?>
                    </p>
                    <p style="margin-top:5px;color:#666;font-size:14px;">
                        <?= count($active_orders) ?> order(s)
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

        <!-- Reserve Table Tab -->
        <div id="reserve-table-tab" class="tab-content card">
            <h2>Make a Table Reservation 📆</h2>
           
            <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>#reserve-table-tab" method="post" class="reservation-form">
                <div class="form-row">
                    <div class="form-group">
                        <label for="reservation_date">Select Date (required):</label>
                        <input type="date" id="reservation_date" name="reservation_date" min="<?= date('Y-m-d') ?>" required <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>
                    </div>
                    <div class="form-group">
                        <label for="start_time">Select Time (required):</label>
                        <input type="time" id="start_time" name="start_time" required <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="party_size">Party Size (required):</label>
                        <input type="number" id="party_size" name="party_size" min="1" required <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>
                    </div>
                    <div class="form-group">
                        <label for="table_id">Select Table (required):</label>
                        <select id="table_id" name="table_id" required <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>
                            <option value="">-- Choose a table --</option>
                            <?php foreach ($all_tables as $table): ?>
                                <option value="<?= htmlspecialchars($table['table_id']) ?>">
                                    Table <?= htmlspecialchars($table['table_id']) ?> (Capacity: <?= htmlspecialchars($table['capacity']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <p class="error-small">Please log in to make a reservation.</p>
                <?php endif; ?>
                <button type="submit" name="submit_reservation" class="btn submit-reservation-btn" <?= !isset($_SESSION['user_id']) ? 'disabled' : '' ?>>Reserve Table</button>
            </form>
        </div>

        <!-- Active Reservations Tab -->
        <div id="active-reservations-tab" class="tab-content card">
            <h2>My Upcoming Reservations 📅</h2>
            <div class="order-list">
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <p class="empty-state">Please log in to view your reservations.</p>
                <?php elseif (empty($active_reservations)): ?>
                    <p class="empty-state">You have no upcoming reservations.</p>
                <?php else: ?>
                    <?php foreach ($active_reservations as $reservation): ?>
                        <?php 
                        $status = strtolower($reservation['status'] ?? 'pending');
                        $badge_class = 'badge-pending';
                        if ($status === 'confirmed' || $status === 'accepted') {
                            $badge_class = 'badge-confirmed';
                        } elseif ($status === 'cancelled' || $status === 'rejected') {
                            $badge_class = 'badge-cancelled';
                        }
                        ?>
                        <div class="order-item reservation-item">
                            <h3>Reservation #<?= htmlspecialchars($reservation['reservation_id'] ?? 'N/A') ?></h3>
                            <p><strong>Table:</strong> <?= htmlspecialchars($reservation['table_id'] ?? 'N/A') ?> (Capacity: <?= htmlspecialchars($reservation['table_capacity'] ?? 'N/A') ?>)</p>
                            <p><strong>Date:</strong> <?= htmlspecialchars($reservation['reservation_date'] ?? 'N/A') ?></p>
                            <p><strong>Time:</strong> <?= !empty($reservation['reservation_time']) ? date('g:i A', strtotime($reservation['reservation_time'])) : 'N/A' ?></p>
                            <p><strong>Party Size:</strong> <?= htmlspecialchars($reservation['party_size'] ?? 'N/A') ?></p>
                            <p><strong>Status:</strong> <span class="badge <?= $badge_class ?>"><?= htmlspecialchars(ucfirst($status)) ?></span></p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Payment History & Ordered Items Tab (FIXED) -->
        <div id="payment-history-tab" class="tab-content card">
            <h2>💰 Payment History & Ordered Items</h2>
            
            <div class="payment-history-container">
                <!-- Payment Summary Cards -->
                <div class="payment-summary">
                    <div class="summary-stat">
                        <div class="stat-value">NPR <?= number_format($total_spent, 2) ?></div>
                        <div class="stat-label">Total Spent</div>
                    </div>
                    <div class="summary-stat">
                        <div class="stat-value"><?= $total_transactions ?></div>
                        <div class="stat-label">Transactions</div>
                    </div>
                    <div class="summary-stat">
                        <div class="stat-value"><?= $completed_count ?></div>
                        <div class="stat-label">Completed</div>
                    </div>
                    <div class="summary-stat">
                        <div class="stat-value"><?= $pending_count ?></div>
                        <div class="stat-label">Pending</div>
                    </div>
                </div>
                
                <!-- Filter Buttons -->
                <div class="payment-filters">
                    <button class="payment-filter-btn active" data-payment-filter="all">All</button>
                    <button class="payment-filter-btn" data-payment-filter="completed">Completed ✅</button>
                    <button class="payment-filter-btn" data-payment-filter="pending">Pending ⏳</button>
                </div>
                
                <?php if (empty($payment_history)): ?>
                    <div class="empty-state-payment">
                        <p>No payment history found.</p>
                        <p style="margin-top: 10px;">Place an order and complete payment to see your history here.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($payment_history as $payment): ?>
                        <div class="payment-card" data-payment-status="<?= $payment['payment_status'] ?>">
                            <div class="payment-header">
                                <div>
                                    <h4>Payment #<?= $payment['payment_id'] ?></h4>
                                    <small style="opacity: 0.8;"><?= date('Y-m-d H:i A', strtotime($payment['payment_date'])) ?></small>
                                </div>
                                <span class="payment-badge badge-<?= $payment['payment_status'] ?>">
                                    <?php if ($payment['payment_status'] == 'completed'): ?>
                                        ✅ Completed
                                    <?php else: ?>
                                        ⏳ Pending Payment
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="payment-body">
                                <div style="margin-bottom: 15px;">
                                    <strong>💰 Amount:</strong> <span style="color: #28a745; font-size: 18px;">NPR <?= number_format($payment['amount'], 2) ?></span><br>
                                    <strong>💳 Method:</strong> <?= ucfirst($payment['payment_method'] ?? 'N/A') ?><br>
                                    <?php if ($payment['transaction_id']): ?>
                                        <strong>🆔 Transaction:</strong> <code><?= htmlspecialchars($payment['transaction_id']) ?></code>
                                    <?php endif; ?>
                                </div>
                                
                                <hr>
                                
                                <h4>📋 Order Details (<?= count($payment['orders_data']) ?> order(s))</h4>
                                
                                <?php foreach ($payment['orders_data'] as $order): ?>
                                    <div class="order-detail" style="border-left: 4px solid <?= $order['order_payment_status'] == 'paid' ? '#28a745' : '#dc3545' ?>;">
                                        <div class="order-header">
                                            <div>
                                                <span class="order-id">Order #<?= $order['order_id'] ?></span>
                                                <?php if ($order['order_payment_status'] == 'paid'): ?>
                                                    <span style="background: #d4edda; color: #155724; padding: 2px 8px; border-radius: 12px; font-size: 11px; margin-left: 8px;">✓ Paid</span>
                                                <?php else: ?>
                                                    <span style="background: #fff3cd; color: #856404; padding: 2px 8px; border-radius: 12px; font-size: 11px; margin-left: 8px;">⚠️ Unpaid</span>
                                                <?php endif; ?>
                                            </div>
                                            <span class="order-type <?= $order['order_type'] ?>"><?= ucfirst($order['order_type']) ?></span>
                                        </div>
                                        
                                        <p style="margin: 5px 0; font-size: 12px; color: #666;">
                                            📅 <?= date('Y-m-d H:i A', strtotime($order['order_time'])) ?>
                                        </p>
                                        
                                        <?php if ($order['delivery_address']): ?>
                                            <div class="delivery-info">
                                                <strong>📍 Delivery Address:</strong> <?= htmlspecialchars($order['delivery_address']) ?><br>
                                                <strong>🚚 Delivery Status:</strong> 
                                                <?php
                                                $delivery_status = $order['delivery_status'] ?? 'pending';
                                                $status_icon = $delivery_status == 'delivered' ? '✅' : ($delivery_status == 'out_for_delivery' ? '🚚' : '⏳');
                                                ?>
                                                <span><?= $status_icon ?> <?= ucfirst(str_replace('_', ' ', $delivery_status)) ?></span>
                                                <?php if ($order['delivery_charge'] > 0): ?>
                                                    <br><strong>🚚 Delivery Charge:</strong> NPR <?= number_format($order['delivery_charge'], 2) ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <table class="items-table">
                                            <thead>
                                                <tr>
                                                    <th>Item Name</th>
                                                    <th style="text-align: center;">Qty</th>
                                                    <th style="text-align: right;">Price</th>
                                                    <th style="text-align: right;">Subtotal</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($order['items'] as $item): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($item['name']) ?></td>
                                                        <td style="text-align: center;"><?= $item['quantity'] ?></td>
                                                        <td style="text-align: right;">NPR <?= number_format($item['price'], 2) ?></td>
                                                        <td style="text-align: right;">NPR <?= number_format($item['item_total'], 2) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <tfoot>
                                                <tr style="background: #f8f9fa;">
                                                    <td colspan="3" style="text-align: right;"><strong>Subtotal:</strong></td>
                                                    <td style="text-align: right;"><strong>NPR <?= number_format($order['subtotal'], 2) ?></strong></td>
                                                </tr>
                                                <?php if ($order['delivery_charge'] > 0): ?>
                                                <tr style="background: #f8f9fa;">
                                                    <td colspan="3" style="text-align: right;"><strong>Delivery Charge:</strong></td>
                                                    <td style="text-align: right;"><strong>NPR <?= number_format($order['delivery_charge'], 2) ?></strong></td>
                                                </tr>
                                                <?php endif; ?>
                                                <tr style="background: #e9ecef;">
                                                    <td colspan="3" style="text-align: right;"><strong>Order Total:</strong></td>
                                                    <td style="text-align: right;">
                                                        <strong style="color: #28a745; font-size: 16px;">
                                                            NPR <?= number_format($order['total'], 2) ?>
                                                        </strong>
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="scripts/customer-dashboard_.js"></script>
    <!-- Payment History Tab JS - Only for this tab -->
    <script src="scripts/payment-history.js"></script>
    <script>
        // Payment history filter (fallback if external JS not loaded)
        document.addEventListener('DOMContentLoaded', function() {
            const paymentFilterBtns = document.querySelectorAll('.payment-filter-btn');
            const paymentCards = document.querySelectorAll('.payment-card');
            
            if (paymentFilterBtns.length > 0) {
                paymentFilterBtns.forEach(btn => {
                    btn.addEventListener('click', function() {
                        paymentFilterBtns.forEach(b => b.classList.remove('active'));
                        this.classList.add('active');
                        
                        const filterValue = this.getAttribute('data-payment-filter');
                        
                        paymentCards.forEach(card => {
                            const cardStatus = card.getAttribute('data-payment-status');
                            if (filterValue === 'all') {
                                card.style.display = 'block';
                            } else if (cardStatus === filterValue) {
                                card.style.display = 'block';
                            } else {
                                card.style.display = 'none';
                            }
                        });
                    });
                });
            }
        });
    </script>
</body>
</html>