<?php

session_start();

require_once "../config/database.php";
require_once "../includes/send_email.php";
require_once "../includes/BookingCapacity.php";

// Ensure the user is logged in as a student
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "student"
) {
    header("Location: login.php");
    exit();
}

$message = "";

$room_id = filter_input(INPUT_GET, "room_id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $room_id = filter_input(INPUT_POST, "room_id", FILTER_VALIDATE_INT);
}

if (!$room_id || $room_id < 1) {
    die("Invalid room selection.");
}

// Create CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Process booking application
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please refresh the page and try again.");
    }

    try {

        $conn->beginTransaction();

        // Lock the room and retrieve hostel administrator details
        $sql = "SELECT
                    r.room_id,
                    r.room_number,
                    r.room_type,
                    r.price,
                    r.capacity,
                    r.availability_status,
                    h.hostel_name,
                    h.hostel_status,
                    u.full_name AS admin_name,
                    u.email AS admin_email

                FROM rooms r

                INNER JOIN hostels h
                    ON r.hostel_id = h.hostel_id

                INNER JOIN users u
                    ON h.administrator_id = u.user_id

                WHERE r.room_id = ?

                FOR UPDATE";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$room_id]);

        $room = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$room ||
            $room["hostel_status"] !== "approved" ||
            $room["availability_status"] !== "available"
        ) {
            throw new Exception("This room is no longer available.");
        }

        // Check whether the student already has an active application
        $sql = "SELECT COUNT(*)
                FROM booking_applications
                WHERE student_id = ?
                AND room_id = ?
                AND booking_status IN ('pending', 'approved', 'confirmed')";

        $stmt = $conn->prepare($sql);
        $stmt->execute([
            $_SESSION["user_id"],
            $room_id
        ]);

        $existing_booking = (int)$stmt->fetchColumn();

        if ($existing_booking > 0) {
            throw new Exception(
                "You already have an active application for this room."
            );
        }

        // Count occupied spaces
        $sql = "SELECT COUNT(*)
                FROM booking_applications
                WHERE room_id = ?
                AND booking_status IN ('approved', 'confirmed')";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$room_id]);

        $occupied = (int)$stmt->fetchColumn();

        // Calculate available spaces using the shared helper
        $available = BookingCapacity::calculateAvailableSpaces(
            (int)$room["capacity"],
            $occupied
        );

        if (!BookingCapacity::hasAvailableSpace(
            (int)$room["capacity"],
            $occupied
        )) {
            throw new Exception("Sorry, this room is fully occupied.");
        }

        // Retrieve student details
        $sql = "SELECT full_name, email
                FROM users
                WHERE user_id = ?";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$_SESSION["user_id"]]);

        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            throw new Exception("Student account could not be found.");
        }

        // Submit booking application
        $sql = "INSERT INTO booking_applications
                (student_id, room_id, booking_status)
                VALUES (?, ?, 'pending')";

        $stmt = $conn->prepare($sql);

        $stmt->execute([
            $_SESSION["user_id"],
            $room_id
        ]);

        // Commit booking before sending notification
        $conn->commit();

        // Send notification to the responsible Hostel Admin
        try {

            $adminEmail = trim($room["admin_email"]);
            $adminName = $room["admin_name"];

            if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {

                error_log(
                    "Booking notification failed: Invalid administrator email address. " .
                    "Room ID: " . $room_id
                );

            } else {

                $subject = "New Hostel Booking Application Received";

                $htmlBody = "
                    <h2>New Booking Application</h2>

                    <p>Hello " . htmlspecialchars($adminName) . ",</p>

                    <p>A student has submitted a new booking application for your hostel.</p>

                    <h3>Student Details</h3>
                    <p><strong>Name:</strong> " . htmlspecialchars($student["full_name"]) . "</p>
                    <p><strong>Email:</strong> " . htmlspecialchars($student["email"]) . "</p>

                    <h3>Booking Details</h3>
                    <p><strong>Hostel:</strong> " . htmlspecialchars($room["hostel_name"]) . "</p>
                    <p><strong>Room Number:</strong> " . htmlspecialchars($room["room_number"]) . "</p>
                    <p><strong>Room Type:</strong> " . htmlspecialchars($room["room_type"]) . "</p>
                    <p><strong>Room Price:</strong> GH₵" . number_format((float)$room["price"], 2) . "</p>
                    <p><strong>Status:</strong> Pending</p>

                    <p>Please log in to your dashboard to review this application.</p>
                ";

                $plainText = "
New Booking Application

Hello " . $adminName . ",

A student has submitted a new booking application.

Student Name: " . $student["full_name"] . "
Student Email: " . $student["email"] . "

Hostel: " . $room["hostel_name"] . "
Room Number: " . $room["room_number"] . "
Room Type: " . $room["room_type"] . "
Room Price: GH₵" . number_format((float)$room["price"], 2) . "

Status: Pending

Please log in to your dashboard to review this application.
                ";

                $emailSent = sendEmail(
                    $adminEmail,
                    $adminName,
                    $subject,
                    $htmlBody,
                    $plainText
                );

                if ($emailSent) {

                    error_log(
                        "Booking notification accepted by email server. " .
                        "Recipient: " . $adminEmail .
                        " | Room ID: " . $room_id
                    );

                } else {

                    error_log(
                        "Booking notification failed. " .
                        "Recipient: " . $adminEmail .
                        " | Room ID: " . $room_id
                    );

                }
            }

        } catch (Throwable $emailError) {

            error_log(
                "Booking notification error: " .
                $emailError->getMessage()
            );

        }

        // Clear remembered room selection
        unset($_SESSION["selected_room_id"]);

        header("Location: my_bookings.php?success=1");
        exit();

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        error_log(
            "Booking application error: " .
            $e->getMessage()
        );

        $message = $e instanceof Exception
            ? $e->getMessage()
            : "An unexpected error occurred. Please try again.";

    }

}


// Retrieve room information for display
// Only approved hostel listings can be viewed by students.
$sql = "SELECT
            r.room_id,
            r.room_number,
            r.room_type,
            r.price,
            r.capacity,
            r.availability_status,
            h.hostel_name,
            h.location,
            h.hostel_status,

            (
                SELECT COUNT(*)
                FROM booking_applications b
                WHERE b.room_id = r.room_id
                AND b.booking_status IN ('approved', 'confirmed')
            ) AS occupied_spaces

        FROM rooms r

        INNER JOIN hostels h
            ON r.hostel_id = h.hostel_id

        WHERE r.room_id = ?
        AND h.hostel_status = 'approved'";

$stmt = $conn->prepare($sql);
$stmt->execute([$room_id]);

$room = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    die("Room not found or this hostel is not available for booking.");
}

// Calculate available spaces using the shared helper
$available = BookingCapacity::calculateAvailableSpaces(
    (int)$room["capacity"],
    (int)$room["occupied_spaces"]
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Apply for Hostel Space</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<div class="register-container">

    <div class="register-card">

        <h1>Booking Application</h1>

        <p class="subtitle">
            Review your selected room before applying.
        </p>

        <?php if (!empty($message)): ?>

            <div class="message error">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>

        <p>
            <strong>Hostel:</strong>
            <?php echo htmlspecialchars($room["hostel_name"]); ?>
        </p>

        <p>
            <strong>Location:</strong>
            <?php echo htmlspecialchars($room["location"]); ?>
        </p>

        <p>
            <strong>Room Number:</strong>
            <?php echo htmlspecialchars($room["room_number"]); ?>
        </p>

        <p>
            <strong>Room Type:</strong>
            <?php echo htmlspecialchars($room["room_type"]); ?>
        </p>

        <p>
            <strong>Price:</strong>
            GH₵<?php echo number_format((float)$room["price"], 2); ?>
        </p>

        <p>
            <strong>Total Capacity:</strong>
            <?php echo (int)$room["capacity"]; ?>
        </p>

        <p>
            <strong>Occupied Spaces:</strong>
            <?php echo (int)$room["occupied_spaces"]; ?>
        </p>

        <p>
            <strong>Available Spaces:</strong>
            <?php echo $available; ?>
        </p>

        <br>

        <?php if (
            $room["hostel_status"] !== "approved" ||
            $room["availability_status"] !== "available" ||
            $available <= 0
        ): ?>

            <div class="message error">
                This room is currently unavailable for booking.
            </div>

        <?php else: ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="room_id"
                    value="<?php echo (int)$room["room_id"]; ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                >

                <p>
                    By submitting, you are applying for one space
                    in this room.
                </p>

                <button type="submit" class="register-btn">
                    Submit Booking Application
                </button>

            </form>

        <?php endif; ?>

        <br>

        <a href="hostels.php">Back to Hostels</a>

        <br><br>

        <a href="dashboard.php">Student Dashboard</a>

    </div>

</div>

</body>

</html>