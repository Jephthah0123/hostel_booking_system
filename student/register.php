<?php

require_once "../config/database.php";
require_once "../includes/send_email.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $full_name = trim($_POST["full_name"]);
    $email = trim($_POST["email"]);
    $phone = trim($_POST["phone"]);
    $password = $_POST["password"];
    $confirm_password = $_POST["confirm_password"];

    if (empty($full_name) || empty($email) || empty($phone) || empty($password)) {

        $message = "All fields are required.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $message_type = "error";

    } else {

        try {

            $check = $conn->prepare(
                "SELECT user_id FROM users WHERE email = ?"
            );

            $check->execute([$email]);

            if ($check->rowCount() > 0) {

                $message = "This email address is already registered.";
                $message_type = "error";

            } else {

                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $sql = "INSERT INTO users
                        (full_name, email, phone, password, role, account_status)
                        VALUES (?, ?, ?, ?, 'student', 'active')";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $full_name,
                    $email,
                    $phone,
                    $hashed_password
                ]);

                // Send welcome email after successful registration
                $subject = "Welcome to the USTED Hostel Booking System";

                $htmlBody = "
                    <html>
                    <body>
                        <h2>Welcome, " . htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') . "!</h2>

                        <p>Your student account has been created successfully.</p>

                        <p>You can now log in to the USTED Hostel Booking System
                        to browse available hostels and submit booking applications.</p>

                        <p>Thank you for using our platform.</p>

                        <p><strong>USTED Hostel Booking System</strong></p>
                    </body>
                    </html>
                ";

                $plainText = "Welcome, $full_name!

Your student account has been created successfully.

You can now log in to the USTED Hostel Booking System to browse available hostels and submit booking applications.

Thank you for using our platform.

USTED Hostel Booking System";

                $emailSent = sendEmail(
                    $email,
                    $full_name,
                    $subject,
                    $htmlBody,
                    $plainText
                );

                if ($emailSent) {

                    $message = "Registration successful! A welcome email has been sent to your email address. You can now log in.";
                    $message_type = "success";

                } else {

                    $message = "Your account was created successfully, but we could not send the welcome email. You can still log in.";
                    $message_type = "success";

                }

            }

        } catch (PDOException $e) {

            $message = "Registration could not be completed. Please try again.";
            $message_type = "error";

        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Registration | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

    <div class="register-container">

        <div class="register-card">

            <h1>Hostel Booking System</h1>

            <p class="subtitle">Create Your Student Account</p>

            <?php if (!empty($message)): ?>

                <div class="message <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>

            <?php endif; ?>

            <form method="POST" action="">

                <div class="form-group">

                    <label>Full Name</label>

                    <input
                        type="text"
                        name="full_name"
                        placeholder="Enter your full name"
                        value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter your email"
                        value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Phone Number</label>

                    <input
                        type="tel"
                        name="phone"
                        placeholder="Enter your phone number"
                        value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Password</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Create a password"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Confirm Password</label>

                    <input
                        type="password"
                        name="confirm_password"
                        placeholder="Confirm your password"
                        required
                    >

                </div>

                <button type="submit" class="register-btn">
                    Create Account
                </button>

            </form>

            <p class="login-link">
                Already have an account?
                <a href="login.php">Login</a>
            </p>

        </div>

    </div>

</body>

</html>