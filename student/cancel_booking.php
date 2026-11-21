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

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: my_bookings.php");
    exit();
}

// Validate CSRF token
if (
    !isset($_POST["csrf_token"]) ||
    !isset($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
) {
    die("Invalid request. Please return to your bookings and try again.");
}

// Validate booking ID
$booking_id = filter_input(
    INPUT_POST,
    "booking_id",
    FILTER_VALIDATE_INT
);

if (!$booking_id || $booking_id < 1) {
    die("Invalid booking application.");
}

// Cancel only the student's own Pending or Approved application
$sql = "UPDATE booking_applications

        SET booking_status = 'cancelled'

        WHERE booking_id = ?
        AND student_id = ?
        AND booking_status IN ('pending', 'approved')";

$stmt = $conn->prepare($sql);

$stmt->execute([
    $booking_id,
    $_SESSION["user_id"]
]);

if ($stmt->rowCount() > 0) {

    header("Location: my_bookings.php?cancelled=1");
    exit();

} else {

    header("Location: my_bookings.php");
    exit();

}

?>