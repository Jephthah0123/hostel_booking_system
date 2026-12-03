<?php

session_start();

require_once "../config/database.php";

// Protect the page
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "hostel_admin"
) {
    header("Location: login.php");
    exit();
}

$admin_id = (int) $_SESSION["user_id"];

// Verify administrator account and application status
try {

    $sql = "SELECT u.account_status, a.application_status
            FROM users u
            INNER JOIN administrator_applications a
                ON u.user_id = a.user_id
            WHERE u.user_id = ?
            ORDER BY a.application_id DESC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$admin_id]);

    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log("Booking Applications Admin Check Error: " . $e->getMessage());

    die("Unable to verify your administrator account. Please try again later.");
}

if (
    !$admin ||
    $admin["account_status"] !== "active" ||
    $admin["application_status"] !== "approved"
) {
    $_SESSION = [];
    session_destroy();

    header("Location: login.php");
    exit();
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Validate hostel ID
$hostel_id = filter_input(INPUT_GET, "hostel_id", FILTER_VALIDATE_INT);

if (!$hostel_id || $hostel_id < 1) {
    die("Invalid hostel selected.");
}

// Verify that this hostel belongs to the logged-in administrator
try {

    $sql = "SELECT *
            FROM hostels
            WHERE hostel_id = ?
            AND administrator_id = ?
            AND hostel_status = 'approved'";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$hostel_id, $admin_id]);

    $hostel = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log("Booking Applications Hostel Check Error: " . $e->getMessage());

    die("Unable to retrieve hostel details. Please try again later.");
}

if (!$hostel) {
    die("Hostel not found, not approved, or you are not authorized to manage it.");
}

// Get all booking applications for this hostel
$bookings = [];
$pending_count = 0;
$error_message = "";

try {

    $sql = "SELECT
                b.booking_id,
                b.application_date,
                b.booking_status,

                u.full_name AS student_name,
                u.email AS student_email,
                u.phone AS student_phone,

                r.room_number,
                r.room_type,
                r.price,
                r.capacity,

                (
                    SELECT COUNT(*)
                    FROM booking_applications occupied
                    WHERE occupied.room_id = r.room_id
                    AND occupied.booking_status IN ('approved', 'confirmed')
                ) AS occupied_spaces

            FROM booking_applications b

            INNER JOIN users u
                ON b.student_id = u.user_id

            INNER JOIN rooms r
                ON b.room_id = r.room_id

            WHERE r.hostel_id = ?

            ORDER BY
                CASE b.booking_status
                    WHEN 'pending' THEN 1
                    WHEN 'approved' THEN 2
                    WHEN 'confirmed' THEN 3
                    WHEN 'rejected' THEN 4
                    WHEN 'cancelled' THEN 5
                    ELSE 6
                END,
                b.application_date DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$hostel_id]);

    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Count pending applications
    foreach ($bookings as $booking) {

        if ($booking["booking_status"] === "pending") {
            $pending_count++;
        }

    }

} catch (Throwable $e) {

    error_log("Booking Applications Retrieval Error: " . $e->getMessage());

    $error_message = "Unable to retrieve booking applications at the moment.";
}

// Status messages
$message = $_GET["message"] ?? "";
$error = $_GET["error"] ?? "";

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Booking Applications | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .booking-container {
            max-width: 1100px;
            margin: 30px auto;
            padding: 20px;
        }

        .booking-card {
            background: #ffffff;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
            border: 1px solid #ddd;
        }

        .booking-card h3 {
            color: #142B4A;
        }

        .booking-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }

        .action-button {
            display: inline-block;
            padding: 10px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            color: white;
            text-decoration: none;
        }

        .approve-button {
            background: #198754;
        }

        .reject-button {
            background: #dc3545;
        }

        .confirm-button {
            background: #142B4A;
        }

        .status {
            font-weight: bold;
        }

        .success-message {
            background: #d1e7dd;
            color: #0f5132;
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 5px;
        }

        .error-message {
            background: #f8d7da;
            color: #842029;
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 5px;
        }

    </style>

</head>

<body>

<div class="booking-container">

    <h1>Booking Applications</h1>

    <h2>
        <?php echo htmlspecialchars($hostel["hostel_name"]); ?>
    </h2>

    <p>
        Location:
        <?php echo htmlspecialchars($hostel["location"]); ?>
    </p>

    <p>
        Pending Applications:
        <strong><?php echo (int)$pending_count; ?></strong>
    </p>

    <p>
        <a href="dashboard.php">Back to Dashboard</a>
    </p>


    <?php if ($message === "approved"): ?>

        <div class="success-message">
            Booking application approved successfully.
        </div>

    <?php elseif ($message === "rejected"): ?>

        <div class="success-message">
            Booking application rejected successfully.
        </div>

    <?php elseif ($message === "confirmed"): ?>

        <div class="success-message">
            Payment recorded and booking confirmed successfully.
        </div>

    <?php endif; ?>


    <?php if (!empty($error_message)): ?>

        <div class="error-message">
            <?php echo htmlspecialchars($error_message); ?>
        </div>

    <?php endif; ?>


    <?php if (!empty($error)): ?>

        <div class="error-message">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>


    <h2>Applications</h2>


    <?php if (count($bookings) > 0): ?>

        <?php foreach ($bookings as $booking): ?>

            <div class="booking-card">

                <h3>
                    Booking Application #<?php echo (int)$booking["booking_id"]; ?>
                </h3>

                <p>
                    <strong>Student:</strong>
                    <?php echo htmlspecialchars($booking["student_name"]); ?>
                </p>

                <p>
                    <strong>Email:</strong>
                    <?php echo htmlspecialchars($booking["student_email"]); ?>
                </p>

                <p>
                    <strong>Phone:</strong>
                    <?php echo htmlspecialchars((string)($booking["student_phone"] ?? "")); ?>
                </p>

                <hr>

                <p>
                    <strong>Room:</strong>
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
                    <strong>Room Capacity:</strong>
                    <?php echo (int)$booking["capacity"]; ?>
                </p>

                <p>
                    <strong>Occupied Spaces:</strong>
                    <?php echo (int)$booking["occupied_spaces"]; ?>
                </p>

                <p>
                    <strong>Application Date:</strong>
                    <?php echo htmlspecialchars($booking["application_date"]); ?>
                </p>

                <p>
                    <strong>Status:</strong>

                    <span class="status">
                        <?php echo htmlspecialchars(ucfirst($booking["booking_status"])); ?>
                    </span>

                </p>


                <div class="booking-actions">


                    <?php if ($booking["booking_status"] === "pending"): ?>

                        <form
                            action="update_booking_status.php"
                            method="POST"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                            >

                            <input
                                type="hidden"
                                name="booking_id"
                                value="<?php echo (int)$booking["booking_id"]; ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="approve"
                            >

                            <button
                                type="submit"
                                class="action-button approve-button"
                                onclick="return confirm('Approve this booking application?');"
                            >
                                Approve
                            </button>

                        </form>


                        <form
                            action="update_booking_status.php"
                            method="POST"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                            >

                            <input
                                type="hidden"
                                name="booking_id"
                                value="<?php echo (int)$booking["booking_id"]; ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="reject"
                            >

                            <button
                                type="submit"
                                class="action-button reject-button"
                                onclick="return confirm('Reject this booking application?');"
                            >
                                Reject
                            </button>

                        </form>


                    <?php elseif ($booking["booking_status"] === "approved"): ?>

                        <a
                            href="confirm_booking.php?booking_id=<?php echo (int)$booking["booking_id"]; ?>"
                            class="action-button confirm-button"
                        >
                            Record Payment & Confirm
                        </a>

                    <?php endif; ?>


                </div>

            </div>

        <?php endforeach; ?>

    <?php elseif (empty($error_message)): ?>

        <p>No booking applications have been submitted for this hostel yet.</p>

    <?php endif; ?>

</div>

</body>

</html>