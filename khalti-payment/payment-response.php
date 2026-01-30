<?php
session_start();
include_once '../connection.php';

$pidx = $_GET['pidx'] ?? null;

if (!$pidx) {
    $_SESSION['transaction_msg'] = "Payment ID missing.";
    header("Location: ../customer-dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'] ?? 0;

/*
|--------------------------------------------------------------------------
| 1. VERIFY PAYMENT WITH KHALTI
|--------------------------------------------------------------------------
*/
$payload = json_encode(['pidx' => $pidx]);

$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL => 'https://a.khalti.com/api/v2/epayment/lookup/',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'Authorization: key live_secret_key_68791341fdd94846a146f0457ff7b455',
        'Content-Type: application/json',
    ],
]);

$response = curl_exec($curl);
$curl_error = curl_error($curl);
curl_close($curl);

if ($curl_error) {
    die("Curl Error: " . $curl_error);
}

$data = json_decode($response, true);

/* 🔴 LOG EVERYTHING (VERY IMPORTANT FOR DEBUG) */
error_log("Khalti Lookup Response: " . print_r($data, true));

/*
|--------------------------------------------------------------------------
| 2. HANDLE KHALTI ERRORS PROPERLY
|--------------------------------------------------------------------------
*/
if (isset($data['detail'])) {
    die("Khalti Auth Error: " . $data['detail']);
}

if (!isset($data['status'])) {
    die("Invalid Khalti response: " . $response);
}

$status = strtolower($data['status']);
$amount = isset($data['total_amount']) ? ($data['total_amount'] / 100) : 0;

/*
|--------------------------------------------------------------------------
| 3. PREVENT DUPLICATE PAYMENT
|--------------------------------------------------------------------------
*/
$check = $conn->prepare("SELECT payment_id FROM payments WHERE pidx = ?");
$check->bind_param("s", $pidx);
$check->execute();
$exists = $check->get_result()->num_rows;
$check->close();

if ($exists > 0) {
    header("Location: bill.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| 4. GET BULK ORDER IDS FROM SESSION
|--------------------------------------------------------------------------
*/
$order_ids = $_SESSION['khalti_order_ids'] ?? [];

$order_ids_csv = !empty($order_ids)
    ? implode(',', array_map('intval', $order_ids))
    : null;

/*
|--------------------------------------------------------------------------
| 5. SAVE PAYMENT
|--------------------------------------------------------------------------
*/
$insert = $conn->prepare(
    "INSERT INTO payments (user_id, order_ids, amount, payment_method, pidx, status)
     VALUES (?, ?, ?, 'khalti', ?, ?)"
);
$insert->bind_param("isdss", $user_id, $order_ids_csv, $amount, $pidx, $status);
$insert->execute();
$payment_id = $insert->insert_id;
$insert->close();

/*
|--------------------------------------------------------------------------
| 6. UPDATE ORDERS IF COMPLETED
|--------------------------------------------------------------------------
*/
if ($status === 'completed' && !empty($order_ids)) {

    $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
    $types = str_repeat('i', count($order_ids));

    $sql = "UPDATE orders SET status = 'served' WHERE order_id IN ($placeholders)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$order_ids);
    $stmt->execute();
    $stmt->close();

    $_SESSION['transaction_msg'] =
        "✅ Payment successful for " . count($order_ids) . " orders.";
} else {
    $_SESSION['transaction_msg'] =
        "⚠️ Payment status: " . ucfirst($status);
}

$_SESSION['payment_id'] = $payment_id;
$_SESSION['payment_success'] = ($status === 'completed');

/*
|--------------------------------------------------------------------------
| 7. CLEAN SESSION
|--------------------------------------------------------------------------
*/
unset($_SESSION['khalti_order_ids']);
unset($_SESSION['khalti_amount']);
unset($_SESSION['is_bulk_payment']);

header("Location: bill.php?payment_id=$payment_id");
exit();
