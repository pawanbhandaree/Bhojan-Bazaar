<?php
session_start();

// User must be logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

// Must come from checkout submit
if (!isset($_POST['submit'])) {
    header("Location: ../customer-dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| RECEIVE DATA FROM checkout.php
|--------------------------------------------------------------------------
*/

// Amount must be in PAISA
$amount = (int) $_POST['inputAmount4'];

$order_id   = $_POST['inputPurchasedOrderId4'] ?? '';
$order_name = $_POST['inputPurchasedOrderName'] ?? 'Food Order Payment';

$name  = $_POST['inputName'] ?? '';
$email = $_POST['inputEmail'] ?? '';
$phone = $_POST['inputPhone'] ?? '';

// Basic validation
if ($amount <= 0 || empty($order_id) || empty($name) || empty($phone)) {
    die("Invalid checkout data");
}

/*
|--------------------------------------------------------------------------
| PREPARE KHALTI PAYLOAD
|--------------------------------------------------------------------------
*/

$data = [
    "return_url" => "http://localhost/restaurant/khalti-payment/payment-response.php",
    "website_url" => "http://localhost/restaurant/",
    "amount" => $amount,
    "purchase_order_id" => (string)$order_id,
    "purchase_order_name" => $order_name,
    "customer_info" => [
        "name"  => $name,
        "email" => $email,
        "phone" => $phone
    ],
    "merchant_extra" => "USER_ID:$user_id"
];

// ✅ THIS WAS THE MAIN BUG (NOW FIXED)
$jsonData = json_encode($data);

/*
|--------------------------------------------------------------------------
| CALL KHALTI API
|--------------------------------------------------------------------------
*/

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => "https://a.khalti.com/api/v2/epayment/initiate/",
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => "POST",
    CURLOPT_POSTFIELDS => $jsonData,
    CURLOPT_HTTPHEADER => [
        "Authorization: key live_secret_key_68791341fdd94846a146f0457ff7b455",
        "Content-Type: application/json"
    ],
]);

$response = curl_exec($curl);
$error = curl_error($curl);

curl_close($curl);

if ($error) {
    die("cURL Error: " . $error);
}

$res = json_decode($response, true);

// Debug if Khalti fails
if (!isset($res['payment_url'])) {
    echo "<pre>Khalti Error:\n";
    print_r($res);
    echo "</pre>";
    exit();
}

// Redirect to Khalti payment page
header("Location: " . $res['payment_url']);
exit();
