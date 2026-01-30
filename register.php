<?php
// Include the database connection file
include_once 'connection.php';

// FIX: Disable MySQLi exception reporting to allow standard error handling (mysqli_stmt->execute() returning false)
if (defined('MYSQLI_REPORT_OFF')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

// Define a secret key for admin registration.
define('SECRET_ADMIN_KEY', 'my-super-secret-key-123');

$message = ''; // Server-side error message

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get all form data
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $firstname = $_POST['firstname'] ?? '';
    $lastname = $_POST['lastname'] ?? '';
    $role = $_POST['role'] ?? '';

    $phone = NULL;
    $address = NULL;
    $secret_key = $_POST['secret_key'] ?? '';
    
    // Assign conditional fields based on role
    if ($role === 'staff' || $role === 'customer') {
        $phone = $_POST['phone'] ?? NULL;
        $address = $_POST['address'] ?? NULL;
    }

    // Server-Side Security Check: Validate the secret key for admin
    if ($role === 'admin' && $secret_key !== SECRET_ADMIN_KEY) {
        $message = "Error: Invalid secret admin key.";
    }
    
    // Server-Side Safety Check: Ensure the role is one of the accepted values
    $allowed_roles = ['admin', 'staff', 'customer'];
    if (!in_array($role, $allowed_roles)) {
         $message = "Error: Invalid role selected.";
    }


    // Only proceed to DB insertion if server-side security checks pass
    if (empty($message)) { 
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $sql = "INSERT INTO users (username, password, role, firstname, lastname, phone, address) VALUES (?, ?, ?, ?, ?, ?, ?)";
        
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("sssssss", $username, $hashed_password, $role, $firstname, $lastname, $phone, $address);
            
            if ($stmt->execute()) {
                header("Location: login.php?registered=success");
                exit();
            } else {
                // If execute() returns false (due to the report setting), check the connection error number
                if ($conn->errno == 1062) {
                    $message = "Error: Username already exists. Please choose another one.";
                } else {
                    $message = "Error: Database error (" . $conn->errno . "): " . $stmt->error;
                }
            }
            
            $stmt->close();
        } else {
            $message = "Error preparing statement: " . $conn->error;
        }
    }
}

// NOTE: This variable tells JavaScript if the form was previously submitted.
$form_was_posted = ($_SERVER["REQUEST_METHOD"] == "POST") ? 'true' : 'false';

if (isset($conn)) $conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BhojanBazaar Registration</title>
    <link rel="stylesheet" href="styles/registration.css">
    <style>
        /* CSS to style the invalid state and error messages */
        .form-group.invalid input {
            border-color: #dc3545 !important;
            box-shadow: 0 0 3px rgba(220, 53, 69, 0.5);
        }
        .error-message {
            color: #dc3545; /* Red color for errors */
            font-size: 0.9rem;
            margin-top: 4px;
            display: block;
            min-height: 1.2rem; /* Reserve space for error to prevent jumpiness */
        }
        /* Style for the new clear button to fit the layout */
        .form-actions {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
        }
        .form-actions button {
            width: 48%; /* Adjust to fit side-by-side */
        }
        #clearButton {
            background-color: #6c757d; /* Grey color for clear */
            border-color: #6c757d;
        }
        #clearButton:hover {
            background-color: #5a6268;
            border-color: #545b62;
        }
    </style>
</head>
<body>
    <div class="page-header">
        <h1>BhojanBazaar Registration Portal</h1>
    </div>
    <div class="register-container">
        <h2>Register New User</h2>
        <?php if (!empty($message)): ?>
            <p class="message <?= (strpos($message, 'Error') !== false) ? 'error' : '' ?>">
                <?= htmlspecialchars($message) ?>
            </p>
        <?php endif; ?>
        
        <form id="registerForm" action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>" method="post" novalidate>
            
            <div class="form-group">
                <label for="firstname">First Name:</label>
                <input type="text" id="firstname" name="firstname" value="<?= htmlspecialchars($_POST['firstname'] ?? '') ?>">
                <small id="fnameError" class="error-message"></small>
            </div>

            <div class="form-group">
                <label for="lastname">Last Name:</label>
                <input type="text" id="lastname" name="lastname" value="<?= htmlspecialchars($_POST['lastname'] ?? '') ?>">
                <small id="lnameError" class="error-message"></small>
            </div>

            <div class="form-group">
                <label for="role">Role:</label>
                <select id="role" name="role">
                    <?php $selected_role = $_POST['role'] ?? 'customer'; ?>
                    <option value="customer" <?= $selected_role === 'customer' ? 'selected' : '' ?>>Customer</option>
                    <option value="staff" <?= $selected_role === 'staff' ? 'selected' : '' ?>>Staff</option>
                    <option value="admin" <?= $selected_role === 'admin' ? 'selected' : '' ?>>Admin</option>
                </select>
            </div>

            <div class="form-group">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                <small id="userError" class="error-message"></small>
            </div>

            <div class="form-group">
                <label for="password">Password:</label>
                <input type="password" id="password" name="password">
                <small id="passError" class="error-message"></small>
            </div>

            <div id="staff-fields" style="display:block;">
                <div class="form-group">
                    <label for="phone">Phone Number:</label>
                    <input type="tel" id="phone" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                    <small id="phoneError" class="error-message"></small>
                </div>
                <div class="form-group">
                    <label for="address">Address:</label>
                    <input type="text" id="address" name="address" value="<?= htmlspecialchars($_POST['address'] ?? '') ?>">
                    <small id="addrError" class="error-message"></small>
                </div>
            </div>

            <div class="form-group" id="admin-key-field" style="display:none;">
                <label for="secret_key">Secret Admin Key:</label>
                <input type="password" id="secret_key" name="secret_key" placeholder="Enter key for admin access">
                <small id="keyError" class="error-message"></small>
            </div>
            
            <div class="form-actions">
                <button type="submit">Register</button>
                <button type="button" id="clearButton">Clear Form</button>
            </div>

            <p class="login-link">Already have an account? <a href="login.php">Login here</a></p>
        </form>
    </div>

 <script src="scripts/registration.js"></script>
