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

// Verify Super Administrator is active
$stmt = $conn->prepare(
    "SELECT account_status
     FROM users
     WHERE user_id = ?
     AND role = 'super_admin'
     LIMIT 1"
);

$stmt->execute([$_SESSION["user_id"]]);
$super_admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$super_admin || $super_admin["account_status"] !== "active") {
    $_SESSION = [];
    session_destroy();

    header("Location: login.php");
    exit();
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$email_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please return to the dashboard.");
    }

    $action = $_POST["action"] ?? "";

    $application_id = filter_input(
        INPUT_POST,
        "application_id",
        FILTER_VALIDATE_INT
    );

    $administrator_id = filter_input(
        INPUT_POST,
        "administrator_id",
        FILTER_VALIDATE_INT
    );

    $administrator_email = "";
    $administrator_name = "";
    $send_notification = false;

    try {

        $conn->beginTransaction();

        // APPROVE ADMINISTRATOR
        if ($action === "approve" && $application_id) {

            $stmt = $conn->prepare(
                "SELECT
                    aa.user_id,
                    aa.application_status,
                    u.full_name,
                    u.email
                 FROM administrator_applications aa
                 INNER JOIN users u
                    ON aa.user_id = u.user_id
                 WHERE aa.application_id = ?
                 AND u.role = 'hostel_admin'
                 FOR UPDATE"
            );

            $stmt->execute([$application_id]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$application ||
                $application["application_status"] !== "pending"
            ) {
                throw new Exception(
                    "This application is no longer pending."
                );
            }

            $stmt = $conn->prepare(
                "UPDATE administrator_applications
                 SET application_status = 'approved',
                     reviewed_by = ?,
                     review_date = NOW()
                 WHERE application_id = ?"
            );

            $stmt->execute([
                $_SESSION["user_id"],
                $application_id
            ]);

            $stmt = $conn->prepare(
                "UPDATE users
                 SET account_status = 'active'
                 WHERE user_id = ?
                 AND role = 'hostel_admin'"
            );

            $stmt->execute([$application["user_id"]]);

            $administrator_email = $application["email"];
            $administrator_name = $application["full_name"];

            $send_notification = true;

            $message = "Administrator application approved successfully.";
        }

        // REJECT ADMINISTRATOR
        elseif ($action === "reject" && $application_id) {

            $stmt = $conn->prepare(
                "SELECT
                    aa.user_id,
                    aa.application_status,
                    u.full_name,
                    u.email
                 FROM administrator_applications aa
                 INNER JOIN users u
                    ON aa.user_id = u.user_id
                 WHERE aa.application_id = ?
                 AND u.role = 'hostel_admin'
                 FOR UPDATE"
            );

            $stmt->execute([$application_id]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$application ||
                $application["application_status"] !== "pending"
            ) {
                throw new Exception(
                    "This application is no longer pending."
                );
            }

            $stmt = $conn->prepare(
                "UPDATE administrator_applications
                 SET application_status = 'rejected',
                     reviewed_by = ?,
                     review_date = NOW()
                 WHERE application_id = ?"
            );

            $stmt->execute([
                $_SESSION["user_id"],
                $application_id
            ]);

            $administrator_email = $application["email"];
            $administrator_name = $application["full_name"];

            $send_notification = true;

            $message = "Administrator application rejected.";
        }

        // SUSPEND ADMINISTRATOR
        elseif ($action === "suspend" && $administrator_id) {

            if ($administrator_id === (int) $_SESSION["user_id"]) {
                throw new Exception(
                    "You cannot suspend your own account."
                );
            }

            $stmt = $conn->prepare(
                "SELECT user_id
                 FROM users
                 WHERE user_id = ?
                 AND role = 'hostel_admin'
                 AND account_status = 'active'
                 FOR UPDATE"
            );

            $stmt->execute([$administrator_id]);

            if (!$stmt->fetch()) {
                throw new Exception(
                    "Administrator not found or is not active."
                );
            }

            $stmt = $conn->prepare(
                "UPDATE users
                 SET account_status = 'suspended'
                 WHERE user_id = ?
                 AND role = 'hostel_admin'"
            );

            $stmt->execute([$administrator_id]);

            $message = "Administrator account suspended successfully.";
        }

        // REACTIVATE ADMINISTRATOR
        elseif ($action === "reactivate" && $administrator_id) {

            if ($administrator_id === (int) $_SESSION["user_id"]) {
                throw new Exception(
                    "Invalid administrator account."
                );
            }

            $stmt = $conn->prepare(
                "SELECT
                    u.user_id,
                    u.account_status,
                    u.full_name
                 FROM users u
                 WHERE u.user_id = ?
                 AND u.role = 'hostel_admin'
                 AND u.account_status = 'suspended'
                 AND EXISTS (
                     SELECT 1
                     FROM administrator_applications aa
                     WHERE aa.user_id = u.user_id
                     AND aa.application_status = 'approved'
                 )
                 FOR UPDATE"
            );

            $stmt->execute([$administrator_id]);
            $administrator = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$administrator) {
                throw new Exception(
                    "Administrator cannot be reactivated. Check the account status and approved application."
                );
            }

            $stmt = $conn->prepare(
                "UPDATE users
                 SET account_status = 'active'
                 WHERE user_id = ?
                 AND role = 'hostel_admin'
                 AND account_status = 'suspended'"
            );

            $stmt->execute([$administrator_id]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception(
                    "The administrator account could not be reactivated."
                );
            }

            $message = "Administrator account reactivated successfully. The administrator can now log in again.";
        }

        else {

            throw new Exception("Invalid management action.");
        }

        // Complete database operation first
        $conn->commit();

        // SEND EMAIL AFTER DATABASE TRANSACTION
        if ($send_notification) {

            if ($action === "approve") {

                $subject = "Your Hostel Administrator Application Has Been Approved";

                $htmlBody = "
                    <h2>Application Approved</h2>

                    <p>Dear " . htmlspecialchars($administrator_name, ENT_QUOTES, 'UTF-8') . ",</p>

                    <p>We are pleased to inform you that your Hostel Administrator application has been approved.</p>

                    <p>Your administrator account is now active. You can log in using your registered email address and password.</p>

                    <p>Thank you for joining our platform.</p>

                    <p><strong>Hostel Booking System Administration</strong></p>
                ";

                $plainText = "
                    Dear $administrator_name,

                    Your Hostel Administrator application has been approved.

                    Your administrator account is now active.

                    Thank you.

                    Hostel Booking System Administration
                ";

            } else {

                $subject = "Update on Your Hostel Administrator Application";

                $htmlBody = "
                    <h2>Application Update</h2>

                    <p>Dear " . htmlspecialchars($administrator_name, ENT_QUOTES, 'UTF-8') . ",</p>

                    <p>Thank you for applying to become a Hostel Administrator.</p>

                    <p>After reviewing your application, we regret to inform you that it has not been approved.</p>

                    <p>Thank you for your interest in the Hostel Booking System.</p>

                    <p><strong>Hostel Booking System Administration</strong></p>
                ";

                $plainText = "
                    Dear $administrator_name,

                    Your Hostel Administrator application has not been approved.

                    Thank you for your interest.

                    Hostel Booking System Administration
                ";
            }

            $email_sent = sendEmail(
                $administrator_email,
                $administrator_name,
                $subject,
                $htmlBody,
                $plainText
            );

            if ($email_sent) {
                $email_message = " Notification email sent successfully.";
            } else {
                $email_message = " However, the notification email could not be sent. The database action was still completed.";
            }
        }

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        error_log("Super Admin Management Error: " . $e->getMessage());

        $message = $e instanceof Exception
            ? $e->getMessage()
            : "An unexpected error occurred while processing the request.";
    }

    $_SESSION["management_message"] = $message . $email_message;

    header("Location: dashboard.php");
    exit();
}

?>