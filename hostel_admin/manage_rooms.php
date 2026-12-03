<?php

session_start();

require_once "../config/database.php";

// Protect the page
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "hostel_admin"
) {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION["user_id"];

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

// Check hostel ID
if (!isset($_GET["hostel_id"]) || !ctype_digit($_GET["hostel_id"])) {
    die("Invalid hostel selected.");
}

$hostel_id = (int) $_GET["hostel_id"];

// Verify that the hostel belongs to this administrator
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

// Retrieve rooms
$sql = "SELECT *
        FROM rooms
        WHERE hostel_id = ?
        ORDER BY room_number ASC";

$stmt = $conn->prepare($sql);
$stmt->execute([$hostel_id]);

$rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Rooms</title>

    <link rel="stylesheet" href="../assets/css/style.css?v=3">

</head>

<body>

    <header class="admin-dashboard-header">

        <h2>Hostel Booking System</h2>

        <nav>
            <a href="dashboard.php">Dashboard</a>
            <a href="logout.php">Logout</a>
        </nav>

    </header>

    <div class="admin-dashboard-container">

        <h1>Manage Rooms</h1>

        <h2>
            <?php echo htmlspecialchars($hostel["hostel_name"]); ?>
        </h2>

        <p>
            Location:
            <?php echo htmlspecialchars($hostel["location"]); ?>
        </p>

        <a
            href="add_room.php?hostel_id=<?php echo $hostel_id; ?>"
            class="manage-rooms-button"
        >
            + Add New Room
        </a>

        <br><br>

        <?php if (isset($_GET["success"])): ?>

            <p class="approved-message">
                <?php echo htmlspecialchars($_GET["success"]); ?>
            </p>

        <?php endif; ?>

        <?php if (isset($_GET["error"])): ?>

            <p class="pending-message">
                <?php echo htmlspecialchars($_GET["error"]); ?>
            </p>

        <?php endif; ?>

        <h2>Room List</h2>

        <?php if (count($rooms) > 0): ?>

            <div class="table-container">

                <table>

                    <thead>

                        <tr>
                            <th>Room Number</th>
                            <th>Room Type</th>
                            <th>Price</th>
                            <th>Capacity</th>
                            <th>Availability</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($rooms as $room): ?>

                            <tr>

                                <td>
                                    <?php echo htmlspecialchars($room["room_number"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($room["room_type"]); ?>
                                </td>

                                <td>
                                    GH₵<?php echo number_format((float)$room["price"], 2); ?>
                                </td>

                                <td>
                                    <?php echo (int)$room["capacity"]; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars(ucfirst($room["availability_status"])); ?>
                                </td>

                                <td>

                                    <a href="edit_room.php?room_id=<?php echo (int)$room["room_id"]; ?>">
                                        Edit
                                    </a>

                                    <br><br>

                                    <form method="POST" action="update_availability.php">

                                        <input
                                            type="hidden"
                                            name="room_id"
                                            value="<?php echo (int)$room["room_id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="toggle_availability"
                                            class="change-availability-button"
                                        >
                                            Change Availability
                                        </button>

                                    </form>

                                    <br>

                                    <form
                                        method="POST"
                                        action="delete_room.php"
                                        onsubmit="return confirm('Are you sure you want to delete this room?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="room_id"
                                            value="<?php echo (int)$room["room_id"]; ?>"
                                        >

                                        <button type="submit" class="reject-button">
                                            Delete
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p>No rooms have been added to this hostel yet.</p>

        <?php endif; ?>

        <br>

        <a href="dashboard.php">Back to Dashboard</a>

    </div>

</body>
</html>