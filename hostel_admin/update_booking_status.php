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

// Verify administrator account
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

// Only POST requests are allowed
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Invalid request method.");
}

// Verify CSRF token
if (
    !isset($_POST["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
) {
    die("Invalid security token. Please return and try again.");
}

$booking_id = filter_input(INPUT_POST, "booking_id", FILTER_VALIDATE_INT);

$action = $_POST["action"] ?? "";

if (!$booking_id || $booking_id < 1) {
    die("Invalid booking application.");
}

if (!in_array($action, ["approve", "reject"], true)) {
    die("Invalid action.");
}

try {

    $conn->beginTransaction();

    // Get booking and verify hostel ownership
    $sql = "SELECT
                b.booking_id,
                b.booking_status,
                b.room_id,

                r.capacity,
                r.availability_status,
                r.hostel_id,

                h.hostel_status,
                h.administrator_id

            FROM booking_applications b

            INNER JOIN rooms r
                ON b.room_id = r.room_id

            INNER JOIN hostels h
                ON r.hostel_id = h.hostel_id

            WHERE b.booking_id = ?

            FOR UPDATE";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$booking_id]);

    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$booking ||
        (int)$booking["administrator_id"] !== $admin_id
    ) {
        throw new Exception("Booking application not found or you are not authorized to manage it.");
    }

    if ($booking["booking_status"] !== "pending") {
        throw new Exception("Only pending applications can be approved or rejected.");
    }


    if ($action === "approve") {

        // Hostel must be approved
        if ($booking["hostel_status"] !== "approved") {
            throw new Exception("This hostel has not been approved.");
        }

        // Room must be available
        if ($booking["availability_status"] !== "available") {
            throw new Exception("This room is currently unavailable.");
        }

        // Lock the room to prevent simultaneous overbooking
        $stmt = $conn->prepare(
            "SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE"
        );

        $stmt->execute([$booking["room_id"]]);

        // Count approved and confirmed bookings
        $sql = "SELECT COUNT(*)
                FROM booking_applications
                WHERE room_id = ?
                AND booking_status IN ('approved', 'confirmed')";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$booking["room_id"]]);

        $occupied_spaces = (int)$stmt->fetchColumn();

        $capacity = (int)$booking["capacity"];

        if ($occupied_spaces >= $capacity) {
            throw new Exception("This room is already full. The application cannot be approved.");
        }

        // Approve booking
        $sql = "UPDATE booking_applications
                SET booking_status = 'approved'
                WHERE booking_id = ?
                AND booking_status = 'pending'";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$booking_id]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception("The booking status could not be updated.");
        }

        $conn->commit();

        header("Location: booking_applications.php?hostel_id=" . (int)$booking["hostel_id"] . "&message=approved");
        exit();

    }


    if ($action === "reject") {

        $sql = "UPDATE booking_applications
                SET booking_status = 'rejected'
                WHERE booking_id = ?
                AND booking_status = 'pending'";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$booking_id]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception("The booking status could not be updated.");
        }

        $conn->commit();

        header("Location: booking_applications.php?hostel_id=" . (int)$booking["hostel_id"] . "&message=rejected");
        exit();

    }

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    header(
        "Location: booking_applications.php?hostel_id=" .
        (int)($booking["hostel_id"] ?? 0) .
        "&error=" . urlencode($e->getMessage())
    );

    exit();

}

?>