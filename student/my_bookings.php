<?php

session_start();

require_once "../config/database.php";

// Protect the page
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "student"
) {
    header("Location: login.php");
    exit();
}

// Create CSRF token if it does not exist
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Retrieve student's booking applications
$bookings = [];
$error_message = "";

try {

    $sql = "SELECT
                b.booking_id,
                b.application_date,
                b.booking_status,

                r.room_number,
                r.room_type,
                r.price,

                h.hostel_name,
                h.location

            FROM booking_applications b

            INNER JOIN rooms r
                ON b.room_id = r.room_id

            INNER JOIN hostels h
                ON r.hostel_id = h.hostel_id

            WHERE b.student_id = ?

            ORDER BY b.application_date DESC";

    $stmt = $conn->prepare($sql);

    $stmt->execute([$_SESSION["user_id"]]);

    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log("My Bookings Error: " . $e->getMessage());

    $error_message = "Unable to retrieve your bookings at the moment. Please try again later.";
}


// Status messages
$success_message = "";

if (isset($_GET["success"])) {
    $success_message = "Your booking application was submitted successfully!";
}

if (isset($_GET["cancelled"])) {
    $success_message = "Your booking application was cancelled successfully.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Bookings | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<div class="register-container">

    <div class="register-card">

        <h1>My Bookings</h1>

        <p class="subtitle">
            View your hostel booking applications and their statuses.
        </p>


        <?php if (!empty($success_message)): ?>

            <div class="message">
                <?php echo htmlspecialchars($success_message); ?>
            </div>

        <?php endif; ?>


        <?php if (!empty($error_message)): ?>

            <div class="message">
                <?php echo htmlspecialchars($error_message); ?>
            </div>

        <?php elseif (count($bookings) > 0): ?>

            <?php foreach ($bookings as $booking): ?>

                <div class="room-item">

                    <h3>
                        <?php echo htmlspecialchars($booking["hostel_name"]); ?>
                    </h3>

                    <p>
                        <strong>Location:</strong>
                        <?php echo htmlspecialchars($booking["location"]); ?>
                    </p>

                    <p>
                        <strong>Room Number:</strong>
                        <?php echo htmlspecialchars($booking["room_number"]); ?>
                    </p>

                    <p>
                        <strong>Room Type:</strong>
                        <?php echo htmlspecialchars($booking["room_type"]); ?>
                    </p>

                    <p>
                        <strong>Price:</strong>
                        GH₵<?php echo number_format((float)$booking["price"], 2); ?>
                    </p>

                    <p>
                        <strong>Application Date:</strong>
                        <?php
                        echo htmlspecialchars(
                            date("d M Y, h:i A", strtotime($booking["application_date"]))
                        );
                        ?>
                    </p>

                    <p>
                        <strong>Status:</strong>
                        <?php
                        echo htmlspecialchars(
                            ucfirst($booking["booking_status"])
                        );
                        ?>
                    </p>


                    <?php if (
                        in_array(
                            $booking["booking_status"],
                            ["pending", "approved"],
                            true
                        )
                    ): ?>

                        <form
                            method="POST"
                            action="cancel_booking.php"
                            onsubmit="return confirm('Are you sure you want to cancel this application?');"
                        >

                            <input
                                type="hidden"
                                name="booking_id"
                                value="<?php echo (int)$booking["booking_id"]; ?>"
                            >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                            >

                            <button
                                type="submit"
                                class="register-btn dashboard-logout"
                            >
                                Cancel Application
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <br>

            <?php endforeach; ?>

        <?php else: ?>

            <p>You have not submitted any booking applications yet.</p>

        <?php endif; ?>


        <br>

        <a href="hostels.php">Browse Hostels</a>

        <br><br>

        <a href="dashboard.php">Student Dashboard</a>

        <br><br>

        <a href="logout.php" class="register-btn dashboard-logout">
            Logout
        </a>

    </div>

</div>

</body>

</html>