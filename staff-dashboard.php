<?php
session_start();
require_once "connection.php";

/* 1. SECURITY CHECK */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header("Location: login.php");
    exit;
}

$staff_id = $_SESSION['user_id'];

/* 2. FETCH STAFF NAME DIRECTLY FROM DATABASE */
// We query the database to ensure we have the most up-to-date name
$staff_name = "Staff Member"; // Default fallback
$name_query = "SELECT firstname FROM users WHERE user_id = ?";
if ($name_stmt = $conn->prepare($name_query)) {
    $name_stmt->bind_param("i", $staff_id);
    $name_stmt->execute();
    $name_stmt->bind_result($db_firstname);
    if ($name_stmt->fetch()) {
        $staff_name = $db_firstname;
    }
    $name_stmt->close();
}

/* 3. FETCH ASSIGNED DELIVERIES */
$sql = "SELECT 
            d.delivery_id,
            d.order_id,
            d.delivery_address,
            d.delivery_status,
            d.delivery_time
        FROM delivery_orders d
        WHERE d.user_id = ?
        ORDER BY d.delivery_time DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $staff_id); 
$stmt->execute();
$result = $stmt->get_result();

/* 4. HANDLE FEEDBACK SUBMISSION */
$feedback_success = false;
if (isset($_POST['send_feedback'])) {
    $message = trim($_POST['message']);
    if (!empty($message)) {
        $stmt_msg = $conn->prepare("INSERT INTO messages (sender_id, sender_role, receiver_role, message) VALUES (?, 'staff', 'admin', ?)");
        $stmt_msg->bind_param("is", $staff_id, $message);
        if ($stmt_msg->execute()) {
            $feedback_success = true;
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Staff Delivery Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel ="stylesheet" href="styles/staff-dashboard.css">
</head>

<body class="bg-gray-100 min-h-screen">

<header>
    <div class="header-container">
        <div class="dashboard-title">
            <h1>Delivery Staff Dashboard</h1>
        </div>
        <div class="user-info-section">
            <div class="welcome-message">
                Hello, <span class="username"><?= htmlspecialchars($staff_name) ?></span>!
            </div>
            <div class="logout">
                <a href="logout.php">Logout</a>
            </div>
        </div>
    </div>
</header>

<h2 class="text-xl font-semibold mt-8 mb-4">Messages from Admin</h2>

<div class="bg-white p-6 rounded shadow max-w-lg">
<?php
$messages_res = $conn->prepare("
    SELECT sender_role, message, created_at
    FROM messages
    WHERE (sender_role='admin' AND receiver_role='staff')
       OR (sender_id=? AND sender_role='staff')
    ORDER BY created_at DESC
    LIMIT 10
");
$messages_res->bind_param("i", $staff_id);
$messages_res->execute();
$msg_result = $messages_res->get_result();

if ($msg_result->num_rows === 0) {
    echo "<p class='text-gray-500'>No messages yet.</p>";
} else {
    while ($msg = $msg_result->fetch_assoc()):
?>
    <div class="mb-4 p-3 rounded border <?php 
        echo $msg['sender_role'] === 'admin' ? 'bg-gray-100' : 'bg-indigo-100'; 
    ?>">
        <p class="font-semibold text-sm"><?= ucfirst($msg['sender_role']) ?></p>
        <p><?= htmlspecialchars($msg['message']) ?></p>
        <small class="text-gray-400"><?= $msg['created_at'] ?></small>
    </div>
<?php endwhile; } ?>
</div>

<div class="max-w-6xl mx-auto p-6">
<h2 class="text-xl font-semibold mt-8 mb-4">Send Feedback / Message to Admin</h2>

<form method="POST" class="bg-white p-6 rounded shadow max-w-lg">
    <textarea name="message" class="w-full border rounded p-3 mb-4" rows="4" placeholder="Type your message to admin..." required></textarea>
    <button type="submit" name="send_feedback" class="bg-indigo-600 text-white py-2 px-4 rounded hover:bg-indigo-700">
        Send Message
    </button>
</form>


<h2 class="text-xl font-semibold mb-4">My Assigned Deliveries</h2>

<?php if ($result->num_rows === 0): ?>
    <div class="bg-white p-6 rounded shadow text-center text-gray-600">
        No deliveries assigned yet.
    </div>
<?php endif; ?>

<div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
<?php while ($row = $result->fetch_assoc()): ?>

<div class="bg-white rounded-xl shadow p-6 border">
    <div class="flex justify-between mb-3">
        <h3 class="font-bold text-lg">
            Order #<?= $row['order_id'] ?>
        </h3>

        <span class="px-3 py-1 rounded-full text-sm font-semibold
            <?php
            if ($row['delivery_status'] === 'pending') echo 'bg-yellow-100 text-yellow-700';
            elseif ($row['delivery_status'] === 'out_for_delivery') echo 'bg-blue-100 text-blue-700';
            elseif ($row['delivery_status'] === 'delivered') echo 'bg-green-100 text-green-700';
            ?>">
            <?= ucfirst(str_replace('_',' ',$row['delivery_status'])) ?>
        </span>
    </div>

    <p class="text-gray-600 mb-2">📍 <?= $row['delivery_address'] ?></p>
    <p class="text-sm text-gray-500 mb-4">⏰ <?= $row['delivery_time'] ?></p>

    <?php if ($row['delivery_status'] !== 'delivered'): ?>
        <form method="POST" action="update_delivery_status.php">
            <input type="hidden" name="delivery_id" value="<?= $row['delivery_id'] ?>">

            <select name="new_status" class="w-full border rounded px-3 py-2 mb-3">
                <option value="out_for_delivery">Out for Delivery</option>
                <option value="delivered">Delivered</option>
            </select>

            <button class="w-full bg-indigo-600 text-white py-2 rounded hover:bg-indigo-700">
                Update Status
            </button>
        </form>
    <?php else: ?>
        <div class="text-center text-green-600 font-semibold">
            ✔ Delivery Completed
        </div>
    <?php endif; ?>
</div>

<?php endwhile; ?>
</div>
</div>

</body>
</html>
