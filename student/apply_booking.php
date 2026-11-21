<?php

session_start();

require_once "../config/database.php";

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
$success = false;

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

        // Lock the room while checking available spaces
        $sql = "SELECT
                    r.room_id,
                    r.room_number,
                    r.room_type,
                    r.price,
                    r.capacity,
                    r.availability_status,
                    h.hostel_name,
                    h.hostel_status

                FROM rooms r

                INNER JOIN hostels h
                    ON r.hostel_id = h.hostel_id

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
        $stmt->execute([$_SESSION["user_id"], $room_id]);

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

        $available = (int)$room["capacity"] - $occupied;

        if ($available <= 0) {

            throw new Exception("Sorry, this room is fully occupied.");

        }

        // Submit application
        $sql = "INSERT INTO booking_applications
                (student_id, room_id, booking_status)
                VALUES (?, ?, 'pending')";

        $stmt = $conn->prepare($sql);

        $stmt->execute([
            $_SESSION["user_id"],
            $room_id
        ]);

        $conn->commit();

        // Clear remembered room selection
        unset($_SESSION["selected_room_id"]);

        header("Location: my_bookings.php?success=1");
        exit();

    } catch (Exception $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $message = $e->getMessage();

    }

}

// Retrieve room information for display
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

        WHERE r.room_id = ?";

$stmt = $conn->prepare($sql);
$stmt->execute([$room_id]);

$room = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    die("Room not found.");
}

$available = max(
    0,
    (int)$room["capacity"] - (int)$room["occupied_spaces"]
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