<?php

session_start();

require_once "../config/database.php";

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "hostel_admin"
) {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION["user_id"];

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: dashboard.php");
    exit();
}

// Verify administrator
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

if (!isset($_POST["room_id"]) || !ctype_digit($_POST["room_id"])) {
    die("Invalid room.");
}

$room_id = (int) $_POST["room_id"];

// Verify ownership
$sql = "SELECT r.room_id, r.hostel_id
        FROM rooms r
        INNER JOIN hostels h ON r.hostel_id = h.hostel_id
        WHERE r.room_id = ?
        AND h.administrator_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->execute([$room_id, $admin_id]);

$room = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    die("You are not authorized to delete this room.");
}

// Check whether booking applications exist
$sql = "SELECT COUNT(*)
        FROM booking_applications
        WHERE room_id = ?";

$stmt = $conn->prepare($sql);
$stmt->execute([$room_id]);

$booking_count = $stmt->fetchColumn();

if ($booking_count > 0) {

    header("Location: manage_rooms.php?hostel_id=" . $room["hostel_id"] . "&error=" . urlencode("This room has booking records and cannot be deleted. Mark it unavailable instead."));
    exit();
}

// Delete room
$sql = "DELETE FROM rooms
        WHERE room_id = ?
        AND hostel_id = ?";

$stmt = $conn->prepare($sql);

$stmt->execute([
    $room_id,
    $room["hostel_id"]
]);

header("Location: manage_rooms.php?hostel_id=" . $room["hostel_id"] . "&success=" . urlencode("Room deleted successfully."));
exit();

?>