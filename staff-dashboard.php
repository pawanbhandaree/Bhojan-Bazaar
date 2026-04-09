<?php
session_start();
require_once "connection.php";
require_once "delivery_optimizer.php";

// Security check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header("Location: login.php");
    exit;
}

$staff_id = $_SESSION['user_id'];

// Get staff name
$staff_name = "Staff";
$stmt = $conn->prepare("SELECT firstname FROM users WHERE user_id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$stmt->bind_result($firstname);
if ($stmt->fetch()) $staff_name = $firstname;
$stmt->close();

$current_tab = isset($_GET['tab']) ? $_GET['tab'] : 'kitchen';
$optimizer = new DeliveryRouteOptimizer($conn);

// Handle delivery update
if (isset($_POST['update_delivery'])) {
    $stmt = $conn->prepare("UPDATE delivery_orders SET delivery_status = ? WHERE delivery_id = ?");
    $stmt->bind_param("si", $_POST['new_status'], $_POST['delivery_id']);
    $stmt->execute();
    $stmt->close();
    header("Location: staff-dashboard.php?tab=delivery");
    exit;
}

// Handle kitchen update
if (isset($_POST['update_kitchen'])) {
    $stmt = $conn->prepare("UPDATE orders SET kitchen_status = ? WHERE order_id = ?");
    $stmt->bind_param("si", $_POST['kitchen_status'], $_POST['order_id']);
    $stmt->execute();
    $stmt->close();
    header("Location: staff-dashboard.php?tab=kitchen");
    exit;
}

// Handle feedback
$feedback_sent = false;
if (isset($_POST['send_feedback'])) {
    $message = trim($_POST['message']);
    if (!empty($message)) {
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, sender_role, receiver_role, message) VALUES (?, 'staff', 'admin', ?)");
        $stmt->bind_param("is", $staff_id, $message);
        if ($stmt->execute()) $feedback_sent = true;
        $stmt->close();
    }
}

// Get deliveries
$deliveries = [];
$stmt = $conn->prepare("SELECT delivery_id, order_id, delivery_address, delivery_status FROM delivery_orders WHERE user_id = ? ORDER BY delivery_status = 'delivered', delivery_time ASC");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) $deliveries[] = $row;
$stmt->close();

// Pending deliveries for Dijkstra
$pending = array_filter($deliveries, fn($d) => $d['delivery_status'] !== 'delivered');
$pending = array_values($pending);
$optimized = $optimizer->optimizeRoute($pending);

// Get kitchen orders
$kitchenOrders = [];
$query = "SELECT o.order_id, u.firstname, u.lastname, o.order_type, o.table_id, o.kitchen_status, o.order_time,
          COALESCE(SUM(oi.quantity * m.price), 0) as total,
          GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.name) SEPARATOR ', ') as items
          FROM orders o
          LEFT JOIN users u ON o.user_id = u.user_id
          LEFT JOIN order_items oi ON o.order_id = oi.order_id
          LEFT JOIN menu_item m ON oi.item_id = m.item_id
          WHERE o.kitchen_status IN ('accepted', 'preparing', 'dispatched')
          GROUP BY o.order_id
          ORDER BY FIELD(o.kitchen_status, 'accepted', 'preparing', 'dispatched'), o.order_time";
$result = $conn->query($query);
while ($row = $result->fetch_assoc()) {
    if ($row['order_type'] == 'delivery') {
        $addr = $conn->prepare("SELECT delivery_address FROM delivery_orders WHERE order_id = ?");
        $addr->bind_param("i", $row['order_id']);
        $addr->execute();
        $addrRes = $addr->get_result();
        if ($a = $addrRes->fetch_assoc()) $row['address'] = $a['delivery_address'];
        $addr->close();
    }
    $kitchenOrders[] = $row;
}

// Get messages
$messages = [];
$msgQuery = "SELECT sender_role, message, created_at FROM messages WHERE (sender_role='admin' AND receiver_role='staff') OR (sender_id=? AND sender_role='staff') ORDER BY created_at DESC LIMIT 20";
$stmt = $conn->prepare($msgQuery);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$msgResult = $stmt->get_result();
while ($row = $msgResult->fetch_assoc()) $messages[] = $row;
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - BhojanBazaar</title>
    <link rel="stylesheet" href="styles/staff-dashboard_.css">
</head>
<body>

<header class="page-header">
    <h1>BhojanBazaar Staff Dashboard</h1>
    <div class="user-info">
        <span>Welcome, <?= htmlspecialchars($staff_name) ?>!</span>
        <a href="logout.php" class="logout-btn">Logout</a>
    </div>
</header>

<div class="dashboard-container">
    <!-- Sidebar Navigation -->
    <aside class="sidebar">
        <nav class="sidebar-nav">
            <a href="?tab=kitchen" class="<?= $current_tab == 'kitchen' ? 'active' : '' ?>">🍳 Kitchen Orders</a>
            <a href="?tab=delivery" class="<?= $current_tab == 'delivery' ? 'active' : '' ?>">🚚 My Deliveries</a>
            <a href="?tab=messages" class="<?= $current_tab == 'messages' ? 'active' : '' ?>">💬 Messages</a>
        </nav>
    </aside>

    <main class="main-content">
        <div class="dashboard-content">
            
            <?php if ($feedback_sent): ?>
                <div class="alert-success">✅ Message sent to admin successfully!</div>
            <?php endif; ?>
            
            <!-- ========== KITCHEN ORDERS TAB ========== -->
            <?php if ($current_tab == 'kitchen'): ?>
                <h2>🍳 Active Kitchen Orders</h2>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Items</th>
                                <th>Type</th>
                                <th>Location</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Action</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($kitchenOrders)): ?>
                                <tr><td colspan="9" class="empty-state">No active orders found<?= '  --' ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($kitchenOrders as $order): ?>
                                <tr>
                                    <td><strong>#<?= $order['order_id'] ?></strong></td>
                                    <td><?= htmlspecialchars($order['firstname'] ?? $order['lastname'] ?? 'Guest') ?></td>
                                    <td style="max-width: 200px;"><?= $order['items'] ?? '—' ?></td>
                                    <td><span class="badge <?= $order['order_type'] == 'delivery' ? 'badge-delivery' : 'badge-dinein' ?>"><?= $order['order_type'] == 'delivery' ? 'Delivery' : 'Dine-in' ?></span></td>
                                    <td><?= $order['order_type'] == 'delivery' ? (isset($order['address']) ? substr($order['address'], 0, 25) : '—') : 'Table ' . ($order['table_id'] ?? '—') ?></td>
                                    <td>रू <?= number_format($order['total'] ?? 0, 2) ?></td>
                                    <td><span class="badge badge-<?= $order['kitchen_status'] ?? 'accepted' ?>"><?= ucfirst($order['kitchen_status'] ?? 'Accepted') ?></span></td>
                                    <td>
                                        <form method="POST" style="display: flex; gap: 0.4rem;">
                                            <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                            <select name="kitchen_status" style="padding: 0.3rem; border-radius: 6px;">
                                                <option value="accepted" <?= ($order['kitchen_status'] ?? '') == 'accepted' ? 'selected' : '' ?>>Accepted</option>
                                                <option value="preparing" <?= ($order['kitchen_status'] ?? '') == 'preparing' ? 'selected' : '' ?>>Preparing</option>
                                                <option value="dispatched" <?= ($order['kitchen_status'] ?? '') == 'dispatched' ? 'selected' : '' ?>>Dispatched</option>
                                            </select>
                                            <button type="submit" name="update_kitchen" class="btn-primary" style="padding: 0.3rem 0.7rem;">Update</button>
                                        </form>
                                    </td>
                                    <td style="font-size: 0.7rem;"><?= date('d M H:i', strtotime($order['order_time'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            
            <!-- ========== DELIVERY TAB ========== -->
            <?php if ($current_tab == 'delivery'): ?>
                <h2>🚚 My Deliveries</h2>
                
                <!-- Dijkstra Optimization Card -->
                <?php if ($optimized && count($pending) >= 2): ?>
                <div class="dijkstra-card">
                    <div class="dijkstra-header">
                        <div>
                            <div class="dijkstra-title">🚀 Dijkstra Shortest Path Algorithm</div>
                            <div style="font-size: 0.7rem; color: #166534;">Optimized delivery route calculation</div>
                        </div>
                        <div class="dijkstra-badge">O((V+E) log V)</div>
                    </div>
                    
                    <div class="stats-row">
                        <div class="stat-card">
                            <div class="stat-number green"><?= $optimized['stops'] ?></div>
                            <div class="stat-label">Delivery Stops</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number blue"><?= $optimized['total_distance'] ?> km</div>
                            <div class="stat-label">Optimized Distance</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number blue"><?= round($optimized['total_distance'] * 3) ?> min</div>
                            <div class="stat-label">Est. Time</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number orange"><?= round($optimized['traditional_distance'] - $optimized['total_distance'], 1) ?> km</div>
                            <div class="stat-label">Saved</div>
                        </div>
                    </div>
                    
                    <div class="route-list">
                        <div class="route-item">
                            <div class="route-icon start">🏪</div>
                            <div class="route-info">
                                <div class="route-order">Restaurant (Start)</div>
                                <div class="route-address">Birtamode Center</div>
                            </div>
                            <div class="route-distance">0 km</div>
                        </div>
                        
                        <?php 
                        $cumulative = 0;
                        foreach ($optimized['route'] as $idx => $stop): 
                            $cumulative += $stop['dist_from_prev'];
                        ?>
                        <div class="route-arrow">↓</div>
                        <div class="route-item">
                            <div class="route-icon"><?= $idx + 1 ?></div>
                            <div class="route-info">
                                <div class="route-order">Order #<?= $stop['order_id'] ?></div>
                                <div class="route-address">📍 <?= htmlspecialchars(substr($stop['address'], 0, 35)) ?>...</div>
                            </div>
                            <div class="route-distance">
                                +<?= $stop['dist_from_prev'] ?> km
                                <div style="font-size: 0.6rem; color: #94a3b8;"><?= $cumulative ?> km</div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        
                        <div class="route-arrow">↓</div>
                        <div class="route-item">
                            <div class="route-icon return">🏪</div>
                            <div class="route-info">
                                <div class="route-order">Return to Restaurant</div>
                                <div class="route-address">End of route</div>
                            </div>
                            <div class="route-distance">+<?= $optimized['return_distance'] ?> km</div>
                        </div>
                    </div>
                    
                    <div class="summary-info">
                        <div class="summary-line">
                            <span>Total Optimized Distance:</span>
                            <span style="font-weight: 600; color: #16a34a;"><?= $optimized['total_distance'] ?> km</span>
                        </div>
                        <div class="summary-line">
                            <span>Traditional Route:</span>
                            <span style="text-decoration: line-through; color: #94a3b8;"><?= $optimized['traditional_distance'] ?> km</span>
                        </div>
                        <div class="summary-line">
                            <span>Fuel Savings:</span>
                            <span style="font-weight: 600; color: #ea580c;"><?= round($optimized['traditional_distance'] - $optimized['total_distance'], 1) ?> km (<?= round((($optimized['traditional_distance'] - $optimized['total_distance']) / $optimized['traditional_distance']) * 100) ?>% less)</span>
                        </div>
                    </div>
                </div>
                <?php elseif (count($pending) == 1): ?>
                <div class="alert-info">📌 Only 1 pending delivery — Dijkstra algorithm is optimal for 2+ delivery points.</div>
                <?php endif; ?>
                
                <!-- Deliveries List -->
                <?php if (empty($deliveries)): ?>
                    <div class="empty-state">No deliveries assigned yet.</div>
                <?php else: ?>
                    <div class="delivery-grid">
                        <?php foreach ($deliveries as $del): ?>
                        <div class="delivery-card">
                            <div class="delivery-header">
                                <span class="delivery-order">Order #<?= $del['order_id'] ?></span>
                                <span class="badge badge-<?= $del['delivery_status'] ?>"><?= ucfirst(str_replace('_', ' ', $del['delivery_status'])) ?></span>
                            </div>
                            <div class="delivery-address">📍 <?= htmlspecialchars($del['delivery_address']) ?></div>
                            <?php if ($del['delivery_status'] != 'delivered'): ?>
                            <form method="POST">
                                <input type="hidden" name="delivery_id" value="<?= $del['delivery_id'] ?>">
                                <select name="new_status" style="width: 100%; margin-bottom: 0.5rem; padding: 0.5rem; border-radius: 6px;">
                                    <option value="out_for_delivery">🚚 Out for Delivery</option>
                                    <option value="delivered">✅ Delivered</option>
                                </select>
                                <button type="submit" name="update_delivery" class="btn-primary" style="width: 100%;">Update Status</button>
                            </form>
                            <?php else: ?>
                            <div style="text-align: center; padding: 0.5rem; color: #10b981;">✓ Delivery Completed</div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            
            <!-- ========== MESSAGES TAB ========== -->
            <?php if ($current_tab == 'messages'): ?>
                <div class="messages-section">
                    <h2>💬 Messages</h2>
                    <div class="messages-grid">
                        <!-- Inbox -->
                        <div>
                            <h3 style="margin-bottom: 1rem;">📩 Messages from Admin</h3>
                            <?php 
                            $adminMsgs = array_filter($messages, fn($m) => $m['sender_role'] == 'admin');
                            if (empty($adminMsgs)): ?>
                                <div class="empty-state">No messages from admin yet.</div>
                            <?php else: ?>
                                <?php foreach ($adminMsgs as $msg): ?>
                                <div class="message-box admin">
                                    <div class="message-sender">📢 Admin</div>
                                    <div class="message-text"><?= htmlspecialchars($msg['message']) ?></div>
                                    <div class="message-time"><?= date('Y-m-d H:i', strtotime($msg['created_at'])) ?></div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Send Feedback -->
                        <div>
                            <h3 style="margin-bottom: 1rem;">✍️ Send Feedback to Admin</h3>
                            <form method="POST" class="feedback-form">
                                <textarea name="message" rows="5" placeholder="Write your feedback, suggestion, or report here..." required></textarea>
                                <button type="submit" name="send_feedback" class="btn-primary" style="width: 100%;">📤 Send Message</button>
                            </form>
                            
                            <div style="margin-top: 2rem;">
                                <h3 style="margin-bottom: 1rem;">📤 Your Sent Messages</h3>
                                <?php 
                                $staffMsgs = array_filter($messages, fn($m) => $m['sender_role'] == 'staff');
                                if (empty($staffMsgs)): ?>
                                    <div class="empty-state">No messages sent yet.</div>
                                <?php else: ?>
                                    <?php foreach ($staffMsgs as $msg): ?>
                                    <div class="message-box staff">
                                        <div class="message-sender">👤 You</div>
                                        <div class="message-text"><?= htmlspecialchars($msg['message']) ?></div>
                                        <div class="message-time"><?= date('Y-m-d H:i', strtotime($msg['created_at'])) ?></div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
        </div>
    </main>
</div>

</body>
</html>