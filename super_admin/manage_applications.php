<?php

session_start();

require_once "../config/database.php";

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
    "SELECT account_status FROM users
     WHERE user_id = ? AND role = 'super_admin'"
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

    try {

        $conn->beginTransaction();

        // APPROVE ADMINISTRATOR
        if ($action === "approve" && $application_id) {

            $stmt = $conn->prepare(
                "SELECT user_id, application_status
                 FROM administrator_applications
                 WHERE application_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$application_id]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$application || $application["application_status"] !== "pending") {
                throw new Exception("This application is no longer pending.");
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

            $message = "Administrator application approved successfully.";

        }

        // REJECT ADMINISTRATOR
        elseif ($action === "reject" && $application_id) {

            $stmt = $conn->prepare(
                "SELECT user_id, application_status
                 FROM administrator_applications
                 WHERE application_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$application_id]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$application || $application["application_status"] !== "pending") {
                throw new Exception("This application is no longer pending.");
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

            $message = "Administrator application rejected.";

        }

        // SUSPEND ADMINISTRATOR
        elseif ($action === "suspend" && $administrator_id) {

            if ($administrator_id === (int) $_SESSION["user_id"]) {
                throw new Exception("You cannot suspend your own account.");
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
                throw new Exception("Administrator not found or is not active.");
            }

            $stmt = $conn->prepare(
                "UPDATE users
                 SET account_status = 'suspended'
                 WHERE user_id = ?"
            );

            $stmt->execute([$administrator_id]);

            $message = "Administrator account suspended successfully.";

        }

        else {

            throw new Exception("Invalid management action.");

        }

        $conn->commit();

    } catch (Exception $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $message = $e->getMessage();

    }

    $_SESSION["management_message"] = $message;

    header("Location: dashboard.php");
    exit();
}

?>