<?php
session_start();
include_once '../connection.php';

/* ---- AUTH CHECK ---- */
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

/* ---- RECEIVE POST ---- */
$post_order_id  = $_POST['order_id'] ?? null;
$post_amount_rs = $_POST['total_amount'] ?? null;

if (!$post_order_id || !$post_amount_rs) {
    header("Location: ../customer-dashboard.php");
    exit();
}

/* ---- SINGLE vs BULK ---- */
$is_bulk   = false;
$order_ids = [];

if (strpos($post_order_id, 'ALL:') === 0) {
    $is_bulk = true;
    $clean = trim(str_replace('ALL:', '', $post_order_id));
    $order_ids = array_map('intval', explode(',', $clean));

    // Khalti needs ONE order ID
    $khalti_order_id = $order_ids[0];
} else {
    $khalti_order_id = (int)$post_order_id;
    $order_ids = [$khalti_order_id];
}

/* ---- STORE FOR PAYMENT RESPONSE ---- */
$_SESSION['khalti_order_ids']   = $order_ids;                   // array
$_SESSION['khalti_order_ids_str'] = implode(',', $order_ids);   // string
$_SESSION['khalti_amount_rs']   = (float)$post_amount_rs;       // rupees
$_SESSION['khalti_amount_paisa'] = (int)($post_amount_rs * 100);
$_SESSION['is_bulk_payment']    = $is_bulk;

/* ---- USER INFO ---- */
$stmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$username = $user['username'] ?? 'Customer';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Khalti Checkout</title>
   
    <link rel ="stylesheet" href="styles/checkout_.css">
</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="card mx-auto shadow" style="max-width:500px;">
        <div class="card-header bg-primary text-white text-center">
            <h4>Confirm Payment</h4>
        </div>
        <div class="card-body">

            <?php if ($is_bulk): ?>
                <div class="alert alert-info">
                    Paying for <strong><?= count($order_ids) ?></strong> orders
                </div>
            <?php endif; ?>

            <p><strong>Order(s):</strong> <?= htmlspecialchars($post_order_id) ?></p>
            <p><strong>Total Amount:</strong> Rs. <?= number_format($post_amount_rs, 2) ?></p>

            <form action="payment-request.php" method="POST">
                <!-- Khalti requires PAISA -->
                <input type="hidden" name="inputAmount4"
                       value="<?= $_SESSION['khalti_amount_paisa'] ?>">

                <!-- Khalti requires ONE order id -->
                <input type="hidden" name="inputPurchasedOrderId4"
                       value="<?= $khalti_order_id ?>">

                <input type="hidden" name="inputPurchasedOrderName"
                       value="Food Order Payment">

                <div class="mb-3">
                    <label>Customer</label>
                    <input type="text" class="form-control"
                           name="inputName"
                           value="<?= htmlspecialchars($username) ?>"
                           readonly>
                </div>

                <div class="mb-3">
                    <label>Email (optional)</label>
                    <input type="email" class="form-control" name="inputEmail">
                </div>

                <div class="mb-3">
                    <label>Khalti Phone</label>
                    <input type="text" class="form-control"
                           name="inputPhone"
                           required
                           pattern="98\d{8}"
                           placeholder="98XXXXXXXX">
                </div>

                <button type="submit" name="submit"
                        class="btn btn-primary w-100">
                    Proceed to Khalti
                </button>

                <a href="../customer-dashboard.php"
                   class="btn btn-outline-secondary w-100 mt-2">
                    Cancel
                </a>
            </form>

        </div>
    </div>
</div>

</body>
</html>
