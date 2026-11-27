<?php

session_start();

require_once "../config/database.php";
require_once "../includes/send_email.php";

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


// Get booking ID
$booking_id = filter_input(INPUT_GET, "booking_id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $booking_id = filter_input(INPUT_POST, "booking_id", FILTER_VALIDATE_INT);
}

if (!$booking_id || $booking_id < 1) {
    die("Invalid booking application.");
}


// Verify booking belongs to this administrator
$sql = "SELECT
            b.booking_id,
            b.booking_status,

            u.full_name AS student_name,
            u.email AS student_email,
            u.phone AS student_phone,

            r.room_number,
            r.room_type,
            r.price,

            h.hostel_id,
            h.hostel_name,
            h.administrator_id

        FROM booking_applications b

        INNER JOIN users u
            ON b.student_id = u.user_id

        INNER JOIN rooms r
            ON b.room_id = r.room_id

        INNER JOIN hostels h
            ON r.hostel_id = h.hostel_id

        WHERE b.booking_id = ?
        AND h.administrator_id = ?
        AND h.hostel_status = 'approved'";

$stmt = $conn->prepare($sql);
$stmt->execute([$booking_id, $admin_id]);

$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    die("Booking application not found or you are not authorized to manage it.");
}

if ($booking["booking_status"] !== "approved") {
    die("Only approved bookings can be confirmed.");
}


// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";


// Process payment confirmation
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        die("Invalid security token. Please return and try again.");
    }

    $payment_reference = trim($_POST["payment_reference"] ?? "");

    if (strlen($payment_reference) > 100) {
        $error = "Payment reference must not exceed 100 characters.";
    } else {

        try {

            $conn->beginTransaction();

            // Lock booking and verify status and ownership again
            $sql = "SELECT
                        b.booking_id,
                        b.booking_status,
                        r.price,
                        h.hostel_id

                    FROM booking_applications b

                    INNER JOIN rooms r
                        ON b.room_id = r.room_id

                    INNER JOIN hostels h
                        ON r.hostel_id = h.hostel_id

                    WHERE b.booking_id = ?
                    AND h.administrator_id = ?
                    AND h.hostel_status = 'approved'

                    FOR UPDATE";

            $stmt = $conn->prepare($sql);
            $stmt->execute([$booking_id, $admin_id]);

            $current_booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$current_booking ||
                $current_booking["booking_status"] !== "approved"
            ) {
                throw new Exception(
                    "This booking is no longer eligible for confirmation."
                );
            }

            // Ensure a payment record does not already exist
            $stmt = $conn->prepare(
                "SELECT payment_id
                 FROM physical_payment_records
                 WHERE booking_id = ?"
            );

            $stmt->execute([$booking_id]);

            if ($stmt->fetch()) {
                throw new Exception(
                    "A payment record already exists for this booking."
                );
            }

            // Record physical payment
            $sql = "INSERT INTO physical_payment_records
                    (
                        booking_id,
                        amount,
                        payment_date,
                        payment_reference,
                        recorded_by
                    )

                    VALUES (?, ?, NOW(), ?, ?)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $booking_id,
                $current_booking["price"],
                $payment_reference !== "" ? $payment_reference : null,
                $admin_id
            ]);

            // Update booking status
            $sql = "UPDATE booking_applications
                    SET booking_status = 'confirmed'
                    WHERE booking_id = ?
                    AND booking_status = 'approved'";

            $stmt = $conn->prepare($sql);
            $stmt->execute([$booking_id]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception("Booking confirmation failed.");
            }

            // Save payment and booking confirmation
            $conn->commit();


            // Send confirmation email to student
            try {

                $payment_amount = (float) $current_booking["price"];

                $subject = "Your Hostel Booking Is Now Confirmed";

                $referenceText = $payment_reference !== ""
                    ? htmlspecialchars($payment_reference)
                    : "Not provided";

                $htmlBody = "
                    <h2>Hostel Booking Confirmed</h2>

                    <p>Hello " . htmlspecialchars($booking["student_name"]) . ",</p>

                    <p>Your physical payment has been recorded successfully, and your hostel booking is now confirmed.</p>

                    <h3>Booking Details</h3>

                    <p><strong>Booking ID:</strong> " . (int)$booking["booking_id"] . "</p>

                    <p><strong>Hostel:</strong> " . htmlspecialchars($booking["hostel_name"]) . "</p>

                    <p><strong>Room Number:</strong> " . htmlspecialchars($booking["room_number"]) . "</p>

                    <p><strong>Room Type:</strong> " . htmlspecialchars($booking["room_type"]) . "</p>

                    <h3>Payment Details</h3>

                    <p><strong>Amount Paid:</strong> GH₵" . number_format($payment_amount, 2) . "</p>

                    <p><strong>Payment Reference:</strong> " . $referenceText . "</p>

                    <p><strong>Booking Status:</strong> Confirmed</p>

                    <p>Thank you for using the Hostel Booking System. We wish you a pleasant stay.</p>
                ";

                $plainText = "
Hello " . $booking["student_name"] . ",

Your physical payment has been recorded successfully, and your hostel booking is now confirmed.

Booking Details:

Booking ID: " . $booking["booking_id"] . "
Hostel: " . $booking["hostel_name"] . "
Room Number: " . $booking["room_number"] . "
Room Type: " . $booking["room_type"] . "

Payment Details:

Amount Paid: GH₵" . number_format($payment_amount, 2) . "
Payment Reference: " . ($payment_reference !== "" ? $payment_reference : "Not provided") . "

Booking Status: Confirmed

Thank you for using the Hostel Booking System. We wish you a pleasant stay.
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
                        "Booking confirmation email sent to: " .
                        $booking["student_email"]
                    );

                } else {

                    error_log(
                        "Booking confirmation email failed for: " .
                        $booking["student_email"]
                    );

                }

            } catch (Throwable $emailError) {

                error_log(
                    "Booking confirmation email error: " .
                    $emailError->getMessage()
                );

            }


            header(
                "Location: booking_applications.php?hostel_id=" .
                (int)$current_booking["hostel_id"] .
                "&message=confirmed"
            );

            exit();

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = $e->getMessage();

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Confirm Booking | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .confirmation-container {
            max-width: 650px;
            margin: 40px auto;
            padding: 25px;
            background: #ffffff;
            border: 1px solid #ddd;
            border-radius: 8px;
        }

        .confirmation-container h1 {
            color: #142B4A;
        }

        .confirmation-container label {
            display: block;
            margin-top: 15px;
            margin-bottom: 7px;
        }

        .confirmation-container input {
            width: 100%;
            padding: 12px;
            box-sizing: border-box;
        }

        .confirm-button {
            background: #142B4A;
            color: white;
            padding: 12px 18px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 20px;
        }

        .error-message {
            background: #f8d7da;
            padding: 12px;
            margin-bottom: 15px;
        }

    </style>

</head>

<body>

<div class="confirmation-container">

    <h1>Confirm Booking</h1>

    <p>
        <strong>Booking ID:</strong>
        <?php echo (int)$booking["booking_id"]; ?>
    </p>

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
        <?php echo htmlspecialchars($booking["student_phone"]); ?>
    </p>

    <hr>

    <p>
        <strong>Hostel:</strong>
        <?php echo htmlspecialchars($booking["hostel_name"]); ?>
    </p>

    <p>
        <strong>Room:</strong>
        <?php echo htmlspecialchars($booking["room_number"]); ?>
    </p>

    <p>
        <strong>Room Type:</strong>
        <?php echo htmlspecialchars($booking["room_type"]); ?>
    </p>

    <p>
        <strong>Payment Amount:</strong>

        GH₵<?php echo number_format((float)$booking["price"], 2); ?>
    </p>

    <hr>

    <p>
        Only continue after the student has physically inspected the room
        and you have verified that payment has been received.
    </p>

    <?php if (!empty($error)): ?>

        <div class="error-message">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>

    <form method="POST" action="confirm_booking.php">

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

        <label for="payment_reference">
            Payment Reference (Optional)
        </label>

        <input
            type="text"
            id="payment_reference"
            name="payment_reference"
            maxlength="100"
            placeholder="Enter payment receipt/reference number"
        >

        <button
            type="submit"
            class="confirm-button"
            onclick="return confirm('Have you physically verified the payment? Confirm this booking?');"
        >
            Record Payment and Confirm Booking
        </button>

    </form>

    <br>

    <a href="booking_applications.php?hostel_id=<?php echo (int)$booking["hostel_id"]; ?>">
        Back to Booking Applications
    </a>

</div>

</body>

</html>