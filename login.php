<?php
// Start a session to store user login information
session_start();

// Include the database connection file
include_once 'connection.php';

$message = '';

// Check if the form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    // Server-side check for empty fields (as a fallback, though JS handles this)
    if (empty($username) || empty($password)) {
        // This block should ideally not be hit if JavaScript works, but handles disabled JS.
        $message = "Username and password are required to login.";
    } else {
        // SQL query to fetch the user by username
        $sql = "SELECT user_id, password, role FROM users WHERE username = ?";

        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows == 1) {
                $stmt->bind_result($user_id, $hashed_password, $role);
                $stmt->fetch();

                // Verify the entered password against the hashed password
                if (password_verify($password, $hashed_password)) {
                    // Password is correct, set session variables
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['username'] = $username;
                    $_SESSION['role'] = $role;

                    // Redirect based on the user's role
                    if ($role == 'admin') {
                        header("Location: admin-dashboard.php");
                        exit();
                    } elseif ($role == 'staff') {
                        header("Location: staff-dashboard.php");
                        exit();
                    } else { // 'customer' or any other user role
                        header("Location: customer-dashboard.php");
                        exit();
                    }
                } else {
                    // Invalid password (Server-side generic error)
                    $message = "Invalid username or password. Please try again.";
                }
            } else {
                // No account found (Server-side generic error)
                $message = "Invalid username or password. Please try again.";
            }
            $stmt->close();
        } else {
            $message = "Error preparing statement: " . $conn->error;
        }
    }
}

// Close the database connection
if (isset($conn)) $conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Login</title>
    <link rel="stylesheet" href="styles/log-in.css">
   
</head>
<body>
    <div class="page-header">
        <h1>BhojanBazaar Admin, Customer & Staff Login Dashboard</h1>
    </div>
    <div class="login-container">
        <h2>Login to Your Account</h2>
        <?php if (!empty($message)): ?>
            <p class="message error">
                <?= htmlspecialchars($message) ?>
            </p>
        <?php endif; ?>
        <form id="loginForm" action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>" method="post" novalidate>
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
            <button type="submit">Login</button>
            <p class="login-link">Not registered yet? <a href="register.php">Register here</a></p>
        </form>
    </div>

    <script src="scripts/login-panel.js">
       
    </script>
</body>
</html>