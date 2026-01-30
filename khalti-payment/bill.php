<?php
session_start();

// Database connection
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'restaurant database';

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Get payment_id parameter
$payment_id = $_GET['payment_id'] ?? $_SESSION['payment_id'] ?? null;

if (!$payment_id) {
    header("Location: ../customer-dashboard.php");
    exit();
}

// Fetch payment details
$payment = getPaymentDetails($conn, $payment_id);

// Get all orders associated with this payment
$orders = getOrdersByPayment($conn, $payment_id, $payment['user_id']);

// Get ALL items from ALL orders
$all_order_items = getAllOrderItems($conn, $orders);

// Get delivery charges for delivery orders
$delivery_charges = getDeliveryCharges($conn, $orders);

$items_by_order = [];
$order_totals = [];
$combined_order_total = 0;

foreach ($all_order_items as $item) {
    $order_id = $item['order_id'];
    $item_total = $item['price'] * $item['quantity'];
    
    if (!isset($items_by_order[$order_id])) {
        $items_by_order[$order_id] = [];
        $order_totals[$order_id] = 0;
    }
    
    $item['item_total'] = $item_total;
    $items_by_order[$order_id][] = $item;
    $order_totals[$order_id] += $item_total;
    $combined_order_total += $item_total;
}

// Add delivery charges to combined total
$total_delivery_charge = 0;
foreach ($delivery_charges as $order_id => $charge) {
    $combined_order_total += $charge;
    $total_delivery_charge += $charge;
    if (isset($order_totals[$order_id])) {
        $order_totals[$order_id] += $charge;
    }
}

$_SESSION['last_payment_id'] = $payment_id;

// Functions
function getPaymentDetails($conn, $payment_id) {
    $query = "SELECT p.*, 
             u.firstname, u.lastname, u.username, u.phone, u.address,
             DATE_FORMAT(p.created_at, '%M %d, %Y %h:%i %p') as payment_date_nice
             FROM payments p
             LEFT JOIN users u ON p.user_id = u.user_id
             WHERE p.payment_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $payment_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        header("Location: ../customer-dashboard.php");
        exit();
    }
    
    $payment = $result->fetch_assoc();
    $stmt->close();
    return $payment;
}

function getOrdersByPayment($conn, $payment_id, $user_id) {
    $orders = [];
    $payment_query = "SELECT order_id, order_ids FROM payments WHERE payment_id = ?";
    $stmt = $conn->prepare($payment_query);
    $stmt->bind_param("i", $payment_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $payment = $result->fetch_assoc();
    $stmt->close();
    
    $order_ids_to_fetch = [];
    
    if (!empty($payment['order_ids'])) {
        $order_ids = explode(',', $payment['order_ids']);
        foreach ($order_ids as $order_id) {
            $order_id = trim($order_id);
            if (is_numeric($order_id) && $order_id > 0) {
                $order_ids_to_fetch[] = (int)$order_id;
            }
        }
    }
    
    if (!empty($payment['order_id']) && is_numeric($payment['order_id'])) {
        $order_ids_to_fetch[] = (int)$payment['order_id'];
    }
    
    $order_ids_to_fetch = array_unique($order_ids_to_fetch);
    
    if (!empty($order_ids_to_fetch)) {
        $placeholders = str_repeat('?,', count($order_ids_to_fetch) - 1) . '?';
        $query = "SELECT o.* FROM orders o WHERE o.order_id IN ($placeholders)";
        $stmt = $conn->prepare($query);
        $types = str_repeat('i', count($order_ids_to_fetch));
        $stmt->bind_param($types, ...$order_ids_to_fetch);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while($order = $result->fetch_assoc()) {
            $orders[] = $order;
        }
        $stmt->close();
    }
    
    return $orders;
}

function getAllOrderItems($conn, $orders) {
    $all_items = [];
    
    if (empty($orders)) return $all_items;
    
    $order_ids = array_column($orders, 'order_id');
    $placeholders = str_repeat('?,', count($order_ids) - 1) . '?';
    
    $query = "SELECT oi.order_id, oi.item_id, oi.quantity, 
             mi.name, mi.price, mi.category
             FROM order_items oi
             JOIN menu_item mi ON oi.item_id = mi.item_id
             WHERE oi.order_id IN ($placeholders)
             ORDER BY oi.order_id, mi.category, mi.name";
    
    $stmt = $conn->prepare($query);
    $types = str_repeat('i', count($order_ids));
    $stmt->bind_param($types, ...$order_ids);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while($item = $result->fetch_assoc()) {
        $all_items[] = $item;
    }
    $stmt->close();
    
    return $all_items;
}

function getDeliveryCharges($conn, $orders) {
    $delivery_charges = [];
    
    if (empty($orders)) return $delivery_charges;
    
    $order_ids = array_column($orders, 'order_id');
    $placeholders = str_repeat('?,', count($order_ids) - 1) . '?';
    
    // Get delivery charges for delivery orders
    $query = "SELECT do.order_id, do.delivery_charge 
              FROM delivery_orders do 
              WHERE do.order_id IN ($placeholders) 
              AND do.delivery_charge > 0";
    
    $stmt = $conn->prepare($query);
    $types = str_repeat('i', count($order_ids));
    $stmt->bind_param($types, ...$order_ids);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while($row = $result->fetch_assoc()) {
        $delivery_charges[$row['order_id']] = floatval($row['delivery_charge']);
    }
    $stmt->close();
    
    return $delivery_charges;
}

// Calculate totals
$subtotal = 0;
$total_quantity = 0;
foreach ($all_order_items as $item) {
    $subtotal += ($item['price'] * $item['quantity']);
    $total_quantity += $item['quantity'];
}

// Calculate final total including delivery charges
$final_total = $subtotal + $total_delivery_charge;
$balance = $final_total - $payment['amount'];

// Check which orders are delivery orders for display
$delivery_order_ids = array_keys($delivery_charges);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - Bhojan Bazaar</title>
    <link rel="stylesheet" href="styles/receipt.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="wide-receipt">
        <!-- Top Bar -->
        <div class="receipt-top-bar">
            <div>
                <div class="restaurant-name">BHOJAN BAZAAR</div>
                <div class="tagline">Authentic Nepali Cuisine</div>
            </div>
            <div class="receipt-title">
                PAYMENT RECEIPT
                <span class="status-badge"><?php echo strtoupper($payment['status']); ?></span>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="receipt-content">
            <!-- Left Column -->
            <div class="left-column">
                <!-- Customer Info -->
                <div class="customer-info">
                    <div class="section-heading">
                        <i class="fas fa-user"></i>
                        CUSTOMER
                    </div>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Name:</span>
                            <span class="info-value"><?php echo $payment['firstname'] . ' ' . $payment['lastname']; ?></span>
                        </div>
                        <?php if ($payment['phone']): ?>
                        <div class="info-item">
                            <span class="info-label">Phone:</span>
                            <span class="info-value"><?php echo $payment['phone']; ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($payment['address']): ?>
                        <div class="info-item">
                            <span class="info-label">Address:</span>
                            <span class="info-value"><?php echo substr($payment['address'], 0, 25) . '...'; ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Payment Info -->
                <div class="payment-info">
                    <div class="section-heading">
                        <i class="fas fa-credit-card"></i>
                        PAYMENT
                    </div>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Receipt #:</span>
                            <span class="info-value">#<?php echo $payment['payment_id']; ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Date & Time:</span>
                            <span class="info-value"><?php echo date('d/m/Y H:i', strtotime($payment['created_at'])); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Method:</span>
                            <span class="info-value"><?php echo ucfirst($payment['payment_method']); ?></span>
                        </div>
                        <?php if ($payment['pidx']): ?>
                        <div class="info-item">
                            <span class="info-label">Txn ID:</span>
                            <span class="info-value" style="font-size: 11px;"><?php echo substr($payment['pidx'], 0, 15) . '...'; ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Order Info -->
                <div class="order-info">
                    <div class="section-heading">
                        <i class="fas fa-shopping-bag"></i>
                        ORDER SUMMARY
                    </div>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Orders Paid:</span>
                            <span class="info-value"><?php echo count($orders); ?> order(s)</span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Total Items:</span>
                            <span class="info-value"><?php echo $total_quantity; ?> item(s)</span>
                        </div>
                        <?php if (!empty($delivery_order_ids)): ?>
                        <div class="info-item">
                            <span class="info-label">Delivery Orders:</span>
                            <span class="info-value"><?php echo count($delivery_order_ids); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Right Column -->
            <div class="right-column">
                <!-- Items Table -->
                <div class="items-section">
                    <div class="section-heading">
                        <i class="fas fa-list"></i>
                        ORDER ITEMS
                    </div>
                    <?php if (!empty($all_order_items)): ?>
                    <table class="items-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th class="item-qty">Qty</th>
                                <th class="item-price">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $current_order_id = null;
                            foreach ($all_order_items as $item): 
                                if ($current_order_id !== $item['order_id']):
                                    $current_order_id = $item['order_id'];
                                    // Check if this order has delivery charge
                                    $has_delivery = isset($delivery_charges[$current_order_id]) && $delivery_charges[$current_order_id] > 0;
                            ?>
                                <tr class="order-header-row">
                                    <td colspan="3" class="order-header">
                                        Order #<?php echo $current_order_id; ?>
                                        <?php if ($has_delivery): ?>
                                            <span class="delivery-tag">(Delivery Order)</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <td class="item-name"><?php echo $item['name']; ?></td>
                                <td class="item-qty">×<?php echo $item['quantity']; ?></td>
                                <td class="item-price">₹<?php echo number_format($item['price'] * $item['quantity'], 0); ?></td>
                            </tr>
                            <?php 
                                // Add delivery charge row after the last item of each delivery order
                                if ($has_delivery && ($item === end($all_order_items) || $item['order_id'] !== $all_order_items[array_search($item, $all_order_items) + 1]['order_id'] ?? null)):
                            ?>
                                <tr class="delivery-charge-row">
                                    <td colspan="2" class="delivery-label">Delivery Charge (Birtamode Area)</td>
                                    <td class="delivery-price">₹<?php echo number_format($delivery_charges[$current_order_id], 0); ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="no-items">No items found</div>
                    <?php endif; ?>
                </div>
                
                <!-- Summary -->
                <div class="summary-section">
                    <div class="summary-row">
                        <span class="summary-label">Subtotal (<?php echo count($all_order_items); ?> items):</span>
                        <span class="summary-value">₹<?php echo number_format($subtotal, 0); ?></span>
                    </div>
                    
                    <?php if ($total_delivery_charge > 0): ?>
                    <div class="summary-row delivery-summary">
                        <span class="summary-label">Delivery Charges:</span>
                        <span class="summary-value">₹<?php echo number_format($total_delivery_charge, 0); ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <div class="summary-row grand-total">
                        <span class="summary-label">GRAND TOTAL:</span>
                        <span class="summary-value">₹<?php echo number_format($final_total, 0); ?></span>
                    </div>
                    
                    <div class="amount-paid">
                        <span class="amount-paid-label">AMOUNT PAID</span>
                        <span class="amount-paid-value">₹<?php echo number_format($payment['amount'], 0); ?></span>
                    </div>
                    
                    <?php if (abs($balance) > 0.01): ?>
                    <div class="status-indicator" style="background: <?php echo $balance > 0 ? '#fff3cd' : '#d4edda'; ?>; color: <?php echo $balance > 0 ? '#856404' : '#155724'; ?>;">
                        <span><?php echo $balance > 0 ? 'BALANCE DUE' : 'OVERPAID'; ?></span>
                        <span><?php echo $balance > 0 ? '+' : '-'; ?>₹<?php echo number_format(abs($balance), 0); ?></span>
                    </div>
                    <?php else: ?>
                    <div class="status-indicator">
                        <span>PAYMENT STATUS</span>
                        <span class="checkmark">FULLY PAID ✓</span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="receipt-footer">
            <div class="contact-info">
                <span><i class="fas fa-map-marker-alt"></i> Address: Birtamode-5, City Center, Jhapa</span>
                <span><i class="fas fa-phone"></i> Contact: +977-9804989691</span>
                <?php if ($total_delivery_charge > 0): ?>
                <span><i class="fas fa-truck"></i> Delivery: Rs. 200 applied for Birtamode area</span>
                <?php endif; ?>
            </div>
            
            <div class="action-buttons no-print">
                <button onclick="window.print()" class="btn btn-print">
                    <i class="fas fa-print"></i> Print
                </button>
                <a href="../customer-dashboard.php" class="btn btn-home">
                    <i class="fas fa-home"></i> Dashboard
                </a>
            </div>
        </div>
    </div>
</body>
</html>