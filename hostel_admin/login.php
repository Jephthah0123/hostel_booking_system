<?php
session_start();

require_once "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($email) || empty($password)) {

        $error = "Please enter your email and password.";

    } else {

        $sql = "SELECT * FROM users
                WHERE email = ?
                AND role = 'hostel_admin'
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$email]);

        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin || !password_verify($password, $admin["password"])) {

            $error = "Invalid email or password.";

        } elseif ($admin["account_status"] !== "active") {

            $error = "Your account is not active. Please wait for Super Administrator approval.";

        } else {

            $sql = "SELECT application_status
                    FROM administrator_applications
                    WHERE user_id = ?
                    ORDER BY application_id DESC
                    LIMIT 1";

            $stmt = $conn->prepare($sql);
            $stmt->execute([$admin["user_id"]]);

            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$application || $application["application_status"] !== "approved") {

                $error = "Your administrator application has not been approved yet.";

            } else {

                session_regenerate_id(true);

                $_SESSION["user_id"] = $admin["user_id"];
                $_SESSION["full_name"] = $admin["full_name"];
                $_SESSION["role"] = $admin["role"];

                header("Location: dashboard.php");
                exit();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hostel Administrator Login</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<div class="admin-login-container">

    <div class="admin-login-card">

        <h2>Hostel Administrator Login</h2>

        <p>Login to manage your hostel.</p>

        <?php if (!empty($error)): ?>

            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <label>Email Address</label>

            <input
                type="email"
                name="email"
                placeholder="Enter your email"
                required
            >

            <label>Password</label>

            <input
                type="password"
                name="password"
                placeholder="Enter your password"
                required
            >

            <button type="submit">Login</button>

        </form>

        <p class="register-link">
            Don't have an account?
            <a href="register.php">Register here</a>
        </p>

    </div>

</div>

</body>
</html>