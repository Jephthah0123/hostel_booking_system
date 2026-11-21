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

    $stmt = $conn->prepare(
        "SELECT hostel_status
         FROM hostels
         WHERE hostel_id = ?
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

    $stmt = $conn->prepare(
        "UPDATE hostels
         SET hostel_status = ?
         WHERE hostel_id = ?"
    );

    $stmt->execute([$new_status, $hostel_id]);

    $conn->commit();

    $_SESSION["management_message"] =
        "Hostel listing " . $new_status . " successfully.";

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    $_SESSION["management_message"] = $e->getMessage();

}

header("Location: dashboard.php");
exit();

?>