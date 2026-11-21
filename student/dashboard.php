<?php

session_start();

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "student"
) {
    header("Location: login.php");
    exit();
}

$selected_room_id = $_SESSION["selected_room_id"] ?? null;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Dashboard | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

    <div class="register-container">

        <div class="register-card">

            <h1>Student Dashboard</h1>

            <p class="subtitle">

                Welcome,
                <?php echo htmlspecialchars($_SESSION["full_name"]); ?>!

            </p>

            <p>
                You have successfully logged into the Hostel Booking System.
            </p>

            <br>

            <?php if (!empty($selected_room_id)): ?>

                <div class="message">

                    <p>
                        You selected Room ID:

                        <strong>
                            <?php echo (int)$selected_room_id; ?>
                        </strong>
                    </p>

                    <p>
                        Your room selection has been remembered.
                    </p>

                </div>

                <br>

                <a
                    href="apply_booking.php?room_id=<?php echo (int)$selected_room_id; ?>"
                    class="register-btn"
                >
                    Continue Booking Application
                </a>

                <br><br>

            <?php endif; ?>


            <a href="my_bookings.php" class="register-btn">
                My Bookings
            </a>

            <br><br>


            <a href="hostels.php" class="register-btn">
                Browse Hostels
            </a>

            <br><br>


            <a href="logout.php" class="register-btn dashboard-logout">
                Logout
            </a>

        </div>

    </div>

</body>

</html>