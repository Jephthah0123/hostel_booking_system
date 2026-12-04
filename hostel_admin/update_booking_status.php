<?php

session_start();

require_once "../config/database.php";
require_once "../includes/send_email.php";
require_once "../includes/BookingCapacity.php";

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

$booking = null;

try {

    $conn->beginTransaction();

    // Get booking details, student details and verify hostel ownership
    $sql = "SELECT
                b.booking_id,
                b.booking_status,
                b.room_id,

                r.capacity,
                r.availability_status,
                r.hostel_id,
                r.room_number,
                r.room_type,
                r.price,

                h.hostel_name,
                h.hostel_status,
                h.administrator_id,

                u.full_name AS student_name,
                u.email AS student_email

            FROM booking_applications b

            INNER JOIN rooms r
                ON b.room_id = r.room_id

            INNER JOIN hostels h
                ON r.hostel_id = h.hostel_id

            INNER JOIN users u
                ON b.student_id = u.user_id

            WHERE b.booking_id = ?

            FOR UPDATE";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$booking_id]);

    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$booking ||
        (int)$booking["administrator_id"] !== $admin_id
    ) {
        throw new Exception(
            "Booking application not found or you are not authorized to manage it."
        );
    }

    if ($booking["booking_status"] !== "pending") {
        throw new Exception(
            "Only pending applications can be approved or rejected."
        );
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

        // Check available spaces using the shared helper
        if (!BookingCapacity::hasAvailableSpace(
            $capacity,
            $occupied_spaces
        )) {
            throw new Exception(
                "This room is already full. The application cannot be approved."
            );
        }

        // Approve booking
        $sql = "UPDATE booking_applications
                SET booking_status = 'approved'
                WHERE booking_id = ?
                AND booking_status = 'pending'";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$booking_id]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception(
                "The booking status could not be updated."
            );
        }

        $conn->commit();

        // Send approval email to student
        try {

            $subject = "Your Hostel Booking Application Has Been Approved";

            $htmlBody = "
                <h2>Booking Application Approved</h2>

                <p>Hello " . htmlspecialchars($booking["student_name"]) . ",</p>

                <p>Good news! Your hostel booking application has been approved.</p>

                <h3>Booking Details</h3>

                <p><strong>Hostel:</strong> " . htmlspecialchars($booking["hostel_name"]) . "</p>

                <p><strong>Room Number:</strong> " . htmlspecialchars($booking["room_number"]) . "</p>

                <p><strong>Room Type:</strong> " . htmlspecialchars($booking["room_type"]) . "</p>

                <p><strong>Room Price:</strong> GH₵" . number_format((float)$booking["price"], 2) . "</p>

                <p><strong>Booking Status:</strong> Approved</p>

                <p>Please visit the hostel physically to complete your payment and booking confirmation.</p>

                <p>Thank you for using the Hostel Booking System.</p>
            ";

            $plainText = "
Hello " . $booking["student_name"] . ",

Your hostel booking application has been approved.

Hostel: " . $booking["hostel_name"] . "
Room Number: " . $booking["room_number"] . "
Room Type: " . $booking["room_type"] . "
Room Price: GH₵" . number_format((float)$booking["price"], 2) . "

Booking Status: Approved

Please visit the hostel physically to complete your payment and booking confirmation.

Thank you for using the Hostel Booking System.
            ";

            $emailSent = sendEmail(
                $booking["student_email"],
                $booking["student_name"],
                $subject,
                $htmlBody,
                $plainText
            );

            if ($emailSent) {
                error_log(
                    "Booking approval email sent to: " .
                    $booking["student_email"]
                );
            } else {
                error_log(
                    "Booking approval email failed for: " .
                    $booking["student_email"]
                );
            }

        } catch (Throwable $emailError) {

            error_log(
                "Booking approval email error: " .
                $emailError->getMessage()
            );

        }

        header(
            "Location: booking_applications.php?hostel_id=" .
            (int)$booking["hostel_id"] .
            "&message=approved"
        );

        exit();
    }

    if ($action === "reject") {

        // Reject booking
        $sql = "UPDATE booking_applications
                SET booking_status = 'rejected'
                WHERE booking_id = ?
                AND booking_status = 'pending'";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$booking_id]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception(
                "The booking status could not be updated."
            );
        }

        $conn->commit();

        // Send rejection email to student
        try {

            $subject = "Update on Your Hostel Booking Application";

            $htmlBody = "
                <h2>Booking Application Update</h2>

                <p>Hello " . htmlspecialchars($booking["student_name"]) . ",</p>

                <p>We regret to inform you that your hostel booking application was not approved.</p>

                <h3>Application Details</h3>

                <p><strong>Hostel:</strong> " . htmlspecialchars($booking["hostel_name"]) . "</p>

                <p><strong>Room Number:</strong> " . htmlspecialchars($booking["room_number"]) . "</p>

                <p><strong>Room Type:</strong> " . htmlspecialchars($booking["room_type"]) . "</p>

                <p><strong>Booking Status:</strong> Rejected</p>

                <p>You may browse other available hostels and submit another application.</p>

                <p>Thank you for using the Hostel Booking System.</p>
            ";

            $plainText = "
Hello " . $booking["student_name"] . ",

We regret to inform you that your hostel booking application was not approved.

Application Details:

Hostel: " . $booking["hostel_name"] . "
Room Number: " . $booking["room_number"] . "
Room Type: " . $booking["room_type"] . "

Booking Status: Rejected

You may browse other available hostels and submit another application.

Thank you for using the Hostel Booking System.
            ";

            $emailSent = sendEmail(
                $booking["student_email"],
                $booking["student_name"],
                $subject,
                $htmlBody,
                $plainText
            );

            if ($emailSent) {
                error_log(
                    "Booking rejection email sent to: " .
                    $booking["student_email"]
                );
            } else {
                error_log(
                    "Booking rejection email failed for: " .
                    $booking["student_email"]
                );
            }

        } catch (Throwable $emailError) {

            error_log(
                "Booking rejection email error: " .
                $emailError->getMessage()
            );

        }

        header(
            "Location: booking_applications.php?hostel_id=" .
            (int)$booking["hostel_id"] .
            "&message=rejected"
        );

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