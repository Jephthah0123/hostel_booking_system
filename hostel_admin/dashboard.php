<?php

session_start();

require_once "../config/database.php";

// Protect the dashboard
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "hostel_admin"
) {
    header("Location: login.php");
    exit();
}

$admin_id = (int) $_SESSION["user_id"];

// Verify that the administrator is still approved and active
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

// Get the administrator's hostels and pending booking counts
$sql = "SELECT
            h.*,

            (
                SELECT COUNT(*)
                FROM booking_applications b
                INNER JOIN rooms r
                    ON b.room_id = r.room_id
                WHERE r.hostel_id = h.hostel_id
                AND b.booking_status = 'pending'
            ) AS pending_bookings

        FROM hostels h

        WHERE h.administrator_id = ?

        ORDER BY h.hostel_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute([$admin_id]);

$hostels = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hostel Administrator Dashboard</title>

    <link rel="stylesheet" href="../assets/css/style.css">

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

    <h1>
        Welcome,
        <?php echo htmlspecialchars($_SESSION["full_name"]); ?>!
    </h1>

    <p>Welcome to your Hostel Administrator Dashboard.</p>


    <?php if (isset($_GET["success"])): ?>

        <p class="approved-message">
            <?php echo htmlspecialchars($_GET["success"]); ?>
        </p>

    <?php endif; ?>


    <h2>Your Hostels</h2>

    <?php if (count($hostels) > 0): ?>

        <div class="hostel-list">

            <?php foreach ($hostels as $hostel): ?>

                <div class="hostel-card">

                    <h3>
                        <?php echo htmlspecialchars($hostel["hostel_name"]); ?>
                    </h3>

                    <p>
                        <strong>Location:</strong>
                        <?php echo htmlspecialchars($hostel["location"]); ?>
                    </p>

                    <p>
                        <strong>Contact:</strong>

                        <?php echo htmlspecialchars(
                            $hostel["contact_number"] ?? "Not provided"
                        ); ?>
                    </p>

                    <p>
                        <strong>Listing Status:</strong>

                        <?php echo htmlspecialchars(
                            ucfirst($hostel["hostel_status"])
                        ); ?>
                    </p>


                    <?php if ($hostel["hostel_status"] === "approved"): ?>

                        <p class="approved-message">
                            Your hostel listing has been approved.
                        </p>

                    <?php elseif ($hostel["hostel_status"] === "pending"): ?>

                        <p class="pending-message">
                            Your hostel listing is awaiting Super Admin approval.
                        </p>

                    <?php elseif ($hostel["hostel_status"] === "draft"): ?>

                        <p class="pending-message">
                            Your hostel listing is saved as a draft.
                            Complete your information and submit it for approval.
                        </p>

                    <?php elseif ($hostel["hostel_status"] === "rejected"): ?>

                        <p class="pending-message">
                            Your hostel listing has been rejected.
                            You can update the information and submit it again.
                        </p>

                    <?php endif; ?>


                    <div class="hostel-management-actions">

                        <a
                            href="manage_hostel.php?hostel_id=<?php echo (int)$hostel["hostel_id"]; ?>"
                            class="manage-rooms-button"
                        >
                            Manage Hostel
                        </a>


                        <a
                            href="manage_rooms.php?hostel_id=<?php echo (int)$hostel["hostel_id"]; ?>"
                            class="manage-rooms-button"
                        >
                            Manage Rooms
                        </a>


                        <a
                            href="booking_applications.php?hostel_id=<?php echo (int)$hostel["hostel_id"]; ?>"
                            class="manage-rooms-button"
                        >
                            Booking Applications
                            (<?php echo (int)$hostel["pending_bookings"]; ?> Pending)
                        </a>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <p>You do not have any hostel listings yet.</p>

    <?php endif; ?>

</div>

</body>

</html>