<?php
// =========================================================================
// PHP LOGIC: SESSION, CONNECTION, DATA FETCH, AND UPDATE
// =========================================================================
session_start();

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// NOTE: Assumes 'connection.php' exists and provides the $conn object.
// If you don't have this file, replace the line below with your direct connection code:
// $conn = new mysqli("localhost", "your_username", "your_password", "restaurant");
include_once 'connection.php'; 

$user_id = $_SESSION['user_id'];
$message = '';
$user_data = [];

// 1. FETCH CURRENT USER DATA (Removed 'role' for customer view)
if ($stmt = $conn->prepare("SELECT username, firstname, lastname, phone, address FROM users WHERE user_id = ?")) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user_data = $result->fetch_assoc();
    } else {
        $message = "Error: User profile not found.";
        // Optionally, destroy session and redirect if user data is critical
    }
    $stmt->close();
} else {
    $message = "Database error fetching profile.";
}

// 2. HANDLE PROFILE UPDATE (POST REQUEST)
if ($_SERVER["REQUEST_METHOD"] == "POST" && !empty($user_data)) {
    // Sanitize input
    $firstname = trim($_POST['firstname']);
    $lastname = trim($_POST['lastname']);
    // Using NULL for empty strings helps database maintain data integrity if columns are nullable
    $phone = trim($_POST['phone']) ?: NULL; 
    $address = trim($_POST['address']) ?: NULL;
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    $update_fields = [];
    $update_types = "";
    $update_values = [];

    // Always update name and contact details
    $update_fields[] = "firstname = ?";
    $update_values[] = $firstname;
    $update_types .= "s";

    $update_fields[] = "lastname = ?";
    $update_values[] = $lastname;
    $update_types .= "s";

    $update_fields[] = "phone = ?";
    $update_values[] = $phone;
    $update_types .= "s";

    $update_fields[] = "address = ?";
    $update_values[] = $address;
    $update_types .= "s";

    // Handle Password Change
    if (!empty($new_password)) {
        if ($new_password !== $confirm_password) {
            $message = "Error: New password and confirm password do not match.";
        } else {
            // Hash the new password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_fields[] = "password = ?";
            $update_values[] = $hashed_password;
            $update_types .= "s";
        }
    }

    // Only proceed if no error occurred (especially from password mismatch)
    if (empty($message)) {
        $sql = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE user_id = ?";
        
        // Add user_id to the end of the update values array
        $update_values[] = $user_id;
        $update_types .= "i"; // 'i' for integer user_id

        if ($stmt = $conn->prepare($sql)) {
            // Use call_user_func_array to bind the dynamic number of parameters
            // Note: This dynamic binding approach is required for variable number of arguments
            $bind_params = array_merge([$update_types], $update_values);
            // We need to pass arguments by reference for bind_param, so we map them first
            $refs = [];
            foreach ($bind_params as $key => $value) {
                $refs[$key] = &$bind_params[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $refs);

            if ($stmt->execute()) {
                $message = "Profile updated successfully! " . (!empty($new_password) ? "Password changed." : "");
                
                // Re-fetch data to update form values immediately 
                if ($stmt_re_fetch = $conn->prepare("SELECT username, firstname, lastname, phone, address FROM users WHERE user_id = ?")) {
                    $stmt_re_fetch->bind_param("i", $user_id);
                    $stmt_re_fetch->execute();
                    $result_re_fetch = $stmt_re_fetch->get_result();
                    $user_data = $result_re_fetch->fetch_assoc();
                    $stmt_re_fetch->close();
                }

                // Update session name if applicable
                $_SESSION['username'] = $user_data['username'];

            } else {
                $message = "Error updating profile: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $message = "Error preparing update statement: " . $conn->error;
        }
    }
}

// Close the database connection
if (isset($conn) && $conn) {
    $conn->close();
}

// Set up variables for HTML form
$firstname_val = htmlspecialchars($user_data['firstname'] ?? '');
$lastname_val = htmlspecialchars($user_data['lastname'] ?? '');
$phone_val = htmlspecialchars($user_data['phone'] ?? '');
$address_val = htmlspecialchars($user_data['address'] ?? '');
$username_val = htmlspecialchars($user_data['username'] ?? 'N/A');

// Get the current username from session or fetched data for the header
$loggedInUsername = $_SESSION['username'] ?? $username_val; 

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile - BhojanBazaar</title>
    <link rel="stylesheet" href="styles/admin-dashboard.css"> 
    <style>
        /* Specific form container styling for the Edit Profile page */
        .edit-container {
            max-width: 600px;
            margin: 50px auto;
            padding: 30px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
        }
        .edit-container h2 {
            color: var(--primary-blue, #0d6efd);
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 15px;
            margin-bottom: 25px;
            font-size: 28px;
        }
        .form-group label {
            font-weight: 600;
        }
        .form-group input[type="text"],
        .form-group input[type="tel"],
        .form-group input[type="password"] {
            width: calc(100% - 22px);
            padding: 10px;
            margin-top: 5px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-size: 16px;
        }
        .read-only-field {
            background-color: #e9ecef;
            color: #6c757d;
            cursor: not-allowed;
        }
        .edit-container button[type="submit"] {
            background-color: var(--primary-blue, #0d6efd);
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            margin-top: 20px;
            transition: background-color 0.3s;
        }
        .edit-container button[type="submit"]:hover {
            background-color: #0056b3;
        }
        .message {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 4px;
            font-weight: 600;
        }
        .message.error {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }
        .message.success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }
        .user-info a.dashboard-btn {
            background-color: green; 
            color: white; 
            text-decoration: none;
            padding: 8px 12px;
            border-radius: 5px;
            margin-left: 10px;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <header class="page-header">
        <h1>BhojanBazaar Edit Profile</h1>
        <div class="user-info">
            <span>Logged in as: <?= htmlspecialchars($loggedInUsername) ?>  </span>
            <a href="customer-dashboard.php" class="dashboard-btn">Back to Dashboard</a> 
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>
    </header>

    <div class="edit-container">
        <h2>Edit Profile</h2>
        
        <?php if (!empty($message)): ?>
            <p class="message <?= (strpos($message, 'Error') !== false) ? 'error' : 'success' ?>">
                <?= htmlspecialchars($message) ?>
            </p>
        <?php endif; ?>

        <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>" method="post">
            
            <div class="form-group">
                <label for="username">Username:</label>
                <input type="text" id="username" value="<?= $username_val ?>" class="read-only-field" readonly>
            </div>

            <div class="form-group">
                <label for="firstname">First Name:</label>
                <input type="text" id="firstname" name="firstname" value="<?= $firstname_val ?>" required>
            </div>

            <div class="form-group">
                <label for="lastname">Last Name:</label>
                <input type="text" id="lastname" name="lastname" value="<?= $lastname_val ?>" required>
            </div>

            <div class="form-group">
                <label for="phone">Phone Number:</label>
                <input type="tel" id="phone" name="phone" value="<?= $phone_val ?>" placeholder="Optional">
            </div>

            <div class="form-group">
                <label for="address">Address:</label>
                <input type="text" id="address" name="address" value="<?= $address_val ?>" placeholder="Optional">
            </div>

            <h3>Change Password (Optional)</h3>

            <div class="form-group">
                <label for="new_password">New Password:</label>
                <input type="password" id="new_password" name="new_password" placeholder="Leave blank to keep current password">
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm New Password:</label>
                <input type="password" id="confirm_password" name="confirm_password">
            </div>
            
            <button type="submit">Save Changes</button>
        </form>
        <a href="delete_profile.php" style="display:block; text-align:center; margin-top: 15px; color: #dc3545; text-decoration: none;">Delete My Account</a>
    </div>
</body>
</html>