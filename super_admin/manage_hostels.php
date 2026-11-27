<?php

session_start();

require_once "../config/database.php";
require_once "../includes/send_email.php";

// Protect the page
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "super_admin"
) {
    header("Location: login.php");
    exit();
}

// Verify active Super Administrator
$stmt = $conn->prepare(
    "SELECT account_status
     FROM users
     WHERE user_id = ?
     AND role = 'super_admin'"
);

$stmt->execute([$_SESSION["user_id"]]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin["account_status"] !== "active") {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: dashboard.php");
    exit();
}

// Validate CSRF token
if (
    !isset($_POST["csrf_token"]) ||
    !hash_equals(
        $_SESSION["csrf_token"] ?? "",
        $_POST["csrf_token"]
    )
) {
    die("Invalid request.");
}

$hostel_id = filter_input(
    INPUT_POST,
    "hostel_id",
    FILTER_VALIDATE_INT
);

$action = $_POST["action"] ?? "";

try {

    if (!$hostel_id) {
        throw new Exception("Invalid hostel.");
    }

    $conn->beginTransaction();

    // Get hostel and administrator details
    $stmt = $conn->prepare(
        "SELECT
            h.hostel_status,
            h.hostel_name,
            u.full_name,
            u.email
         FROM hostels h
         INNER JOIN users u
            ON h.administrator_id = u.user_id
         WHERE h.hostel_id = ?
         FOR UPDATE"
    );

    $stmt->execute([$hostel_id]);
    $hostel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$hostel || $hostel["hostel_status"] !== "pending") {
        throw new Exception("Hostel listing is not pending.");
    }

    if ($action === "approve") {

        $new_status = "approved";

    } elseif ($action === "reject") {

        $new_status = "rejected";

    } else {

        throw new Exception("Invalid hostel action.");

    }

    // Update hostel listing status
    $stmt = $conn->prepare(
        "UPDATE hostels
         SET hostel_status = ?
         WHERE hostel_id = ?"
    );

    $stmt->execute([$new_status, $hostel_id]);

    // Commit database changes before sending email
    $conn->commit();

    // Prepare notification email
    $safe_name = htmlspecialchars(
        $hostel["full_name"],
        ENT_QUOTES,
        "UTF-8"
    );

    $safe_hostel_name = htmlspecialchars(
        $hostel["hostel_name"],
        ENT_QUOTES,
        "UTF-8"
    );

    if ($new_status === "approved") {

        $subject = "Your Hostel Listing Has Been Approved";

        $htmlBody = "
            <html>
            <body>
                <h2>Hello, {$safe_name}!</h2>

                <p>Your hostel listing has been approved successfully.</p>

                <p><strong>Hostel name:</strong> {$safe_hostel_name}</p>

                <p>Your hostel can now appear among the approved hostels
                available to students on the Hostel Booking System.</p>

                <p>Thank you for using our platform.</p>

                <p><strong>USTED Hostel Booking System</strong></p>
            </body>
            </html>
        ";

        $plainText = "Hello, {$hostel["full_name"]}!

Your hostel listing has been approved successfully.

Hostel name: {$hostel["hostel_name"]}

Your hostel can now appear among the approved hostels available to students on the Hostel Booking System.

Thank you for using our platform.

USTED Hostel Booking System";

    } else {

        $subject = "Update on Your Hostel Listing Application";

        $htmlBody = "
            <html>
            <body>
                <h2>Hello, {$safe_name}!</h2>

                <p>We regret to inform you that your hostel listing
                has not been approved.</p>

                <p><strong>Hostel name:</strong> {$safe_hostel_name}</p>

                <p>Please contact the Super Administrator for further
                information about this decision.</p>

                <p>Thank you for your interest in the
                USTED Hostel Booking System.</p>

                <p><strong>USTED Hostel Booking System</strong></p>
            </body>
            </html>
        ";

        $plainText = "Hello, {$hostel["full_name"]}!

We regret to inform you that your hostel listing has not been approved.

Hostel name: {$hostel["hostel_name"]}

Please contact the Super Administrator for further information about this decision.

Thank you for your interest in the USTED Hostel Booking System.

USTED Hostel Booking System";

    }

    // Send email without reversing the successful database update
    $emailSent = false;

    try {

        $emailSent = sendEmail(
            $hostel["email"],
            $hostel["full_name"],
            $subject,
            $htmlBody,
            $plainText
        );

    } catch (Throwable $emailError) {

        error_log(
            "Hostel listing notification email failed: " .
            $emailError->getMessage()
        );

    }

    if ($emailSent) {

        $_SESSION["management_message"] =
            "Hostel listing " . $new_status .
            " successfully. Notification email sent.";

    } else {

        $_SESSION["management_message"] =
            "Hostel listing " . $new_status .
            " successfully, but the notification email could not be sent.";

    }

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    $_SESSION["management_message"] = $e->getMessage();

}

header("Location: dashboard.php");
exit();

?>