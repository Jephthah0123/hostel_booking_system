<?php

session_start();

require_once "../config/database.php";

$message = "";

// Remember the room selected before login
$room_id = 0;

if (isset($_GET["room_id"])) {
    $room_id = filter_var($_GET["room_id"], FILTER_VALIDATE_INT);
}

if (isset($_POST["room_id"])) {
    $posted_room_id = filter_var($_POST["room_id"], FILTER_VALIDATE_INT);

    if ($posted_room_id !== false && $posted_room_id > 0) {
        $room_id = $posted_room_id;
    }
}

if ($room_id === false || $room_id < 1) {
    $room_id = 0;
}


// Process login
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($email) || empty($password)) {

        $message = "Please enter your email and password.";

    } else {

        $sql = "SELECT * FROM users
                WHERE email = ? AND role = 'student'
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user["password"])) {

            if ($user["account_status"] !== "active") {

                $message = "Your account is not active.";

            } else {

                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["user_id"];
                $_SESSION["full_name"] = $user["full_name"];
                $_SESSION["role"] = $user["role"];

                // Remember the selected room
                if ($room_id > 0) {
                    $_SESSION["selected_room_id"] = $room_id;
                }

                header("Location: dashboard.php");
                exit();

            }

        } else {

            $message = "Invalid email address or password.";

        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Login | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

    <div class="register-container">

        <div class="register-card">

            <h1>Hostel Booking System</h1>

            <p class="subtitle">Student Login</p>

            <?php if (!empty($message)): ?>

                <div class="message error">
                    <?php echo htmlspecialchars($message); ?>
                </div>

            <?php endif; ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="room_id"
                    value="<?php echo (int)$room_id; ?>"
                >

                <div class="form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter your email"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Password</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                    >

                </div>

                <button type="submit" class="register-btn">
                    Login
                </button>

            </form>

            <p class="login-link">
                Don't have an account?
                <a href="register.php">Register</a>
            </p>

        </div>

    </div>

</body>

</html>