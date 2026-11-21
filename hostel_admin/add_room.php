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

// Validate hostel ID
if (!isset($_GET["hostel_id"]) || !ctype_digit($_GET["hostel_id"])) {
    die("Invalid hostel selected.");
}

$hostel_id = (int) $_GET["hostel_id"];

// Verify hostel ownership
$sql = "SELECT *
        FROM hostels
        WHERE hostel_id = ?
        AND administrator_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->execute([$hostel_id, $admin_id]);

$hostel = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$hostel) {
    die("You are not authorized to manage this hostel.");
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

            $sql = "INSERT INTO rooms
                    (hostel_id, room_number, room_type, price, capacity)
                    VALUES (?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $hostel_id,
                $room_number,
                $room_type,
                $price,
                $capacity
            ]);

            header("Location: manage_rooms.php?hostel_id=" . $hostel_id . "&success=" . urlencode("Room added successfully."));
            exit();

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $error = "This room number already exists in this hostel.";
            } else {
                $error = "Unable to add room. Please try again.";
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

    <title>Add Room</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<div class="admin-dashboard-container">

    <h1>Add New Room</h1>

    <h2><?php echo htmlspecialchars($hostel["hostel_name"]); ?></h2>

    <?php if ($error !== ""): ?>

        <p class="pending-message">
            <?php echo htmlspecialchars($error); ?>
        </p>

    <?php endif; ?>

    <form method="POST">

        <label>Room Number</label>

        <input type="text" name="room_number" required maxlength="30">

        <label>Room Type</label>

        <select name="room_type" required>

            <option value="">Select Room Type</option>
            <option value="Single">Single</option>
            <option value="Double">Double</option>
            <option value="Shared">Shared</option>
            <option value="Suite">Suite</option>

        </select>

        <label>Price (GH₵)</label>

        <input type="number" name="price" min="0" step="0.01" required>

        <label>Capacity</label>

        <input type="number" name="capacity" min="1" step="1" required>

        <br><br>

        <button type="submit">Add Room</button>

    </form>

    <br>

    <a href="manage_rooms.php?hostel_id=<?php echo $hostel_id; ?>">
        Back to Rooms
    </a>

</div>

</body>
</html>