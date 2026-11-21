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

// Validate room ID
if (!isset($_GET["room_id"]) || !ctype_digit($_GET["room_id"])) {
    die("Invalid room selected.");
}

$room_id = (int) $_GET["room_id"];

// Retrieve room only if it belongs to this administrator
$sql = "SELECT r.*
        FROM rooms r
        INNER JOIN hostels h ON r.hostel_id = h.hostel_id
        WHERE r.room_id = ?
        AND h.administrator_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->execute([$room_id, $admin_id]);

$room = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    die("You are not authorized to edit this room.");
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $room_number = trim($_POST["room_number"] ?? "");
    $room_type = trim($_POST["room_type"] ?? "");
    $price = $_POST["price"] ?? "";
    $capacity = $_POST["capacity"] ?? "";

    if (
        $room_number === "" ||
        $room_type === "" ||
        !is_numeric($price) ||
        !is_numeric($capacity) ||
        (float)$price < 0 ||
        (int)$capacity < 1 ||
        (string)(int)$capacity !== (string)$capacity
    ) {

        $error = "Please enter valid room information.";

    } else {

        try {

            $sql = "UPDATE rooms
                    SET room_number = ?,
                        room_type = ?,
                        price = ?,
                        capacity = ?
                    WHERE room_id = ?
                    AND hostel_id = ?";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $room_number,
                $room_type,
                $price,
                $capacity,
                $room_id,
                $room["hostel_id"]
            ]);

            header("Location: manage_rooms.php?hostel_id=" . $room["hostel_id"] . "&success=" . urlencode("Room updated successfully."));
            exit();

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $error = "That room number already exists in this hostel.";
            } else {
                $error = "Unable to update room.";
            }

        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Room</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<div class="admin-dashboard-container">

    <h1>Edit Room</h1>

    <?php if ($error !== ""): ?>

        <p class="pending-message">
            <?php echo htmlspecialchars($error); ?>
        </p>

    <?php endif; ?>

    <form method="POST">

        <label>Room Number</label>

        <input type="text" name="room_number"
               value="<?php echo htmlspecialchars($room["room_number"]); ?>"
               maxlength="30" required>

        <label>Room Type</label>

        <select name="room_type" required>

            <?php
            $types = ["Single", "Double", "Shared", "Suite"];
            foreach ($types as $type):
            ?>

                <option value="<?php echo $type; ?>"
                    <?php echo ($room["room_type"] === $type) ? "selected" : ""; ?>>
                    <?php echo $type; ?>
                </option>

            <?php endforeach; ?>

        </select>

        <label>Price (GH₵)</label>

        <input type="number" name="price"
               value="<?php echo htmlspecialchars($room["price"]); ?>"
               min="0" step="0.01" required>

        <label>Capacity</label>

        <input type="number" name="capacity"
               value="<?php echo (int)$room["capacity"]; ?>"
               min="1" step="1" required>

        <br><br>

        <button type="submit">Save Changes</button>

    </form>

    <br>

    <a href="manage_rooms.php?hostel_id=<?php echo (int)$room["hostel_id"]; ?>">
        Back to Rooms
    </a>

</div>

</body>
</html>