<?php

session_start();

require_once "../config/database.php";

// Protect the dashboard
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "super_admin"
) {
    header("Location: login.php");
    exit();
}

// Verify the Super Administrator account is active
$sql = "SELECT account_status
        FROM users
        WHERE user_id = ?
        AND role = 'super_admin'
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->execute([$_SESSION["user_id"]]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin["account_status"] !== "active") {
    $_SESSION = [];
    session_destroy();

    header("Location: login.php");
    exit();
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Retrieve management feedback
$management_message = $_SESSION["management_message"] ?? "";
unset($_SESSION["management_message"]);

// Count students
$sql = "SELECT COUNT(*) FROM users WHERE role = 'student'";
$student_count = $conn->query($sql)->fetchColumn();

// Count hostel administrators
$sql = "SELECT COUNT(*) FROM users WHERE role = 'hostel_admin'";
$hostel_admin_count = $conn->query($sql)->fetchColumn();

// Count pending administrator applications
$sql = "SELECT COUNT(*)
        FROM administrator_applications
        WHERE application_status = 'pending'";

$pending_admin_count = $conn->query($sql)->fetchColumn();

// Count pending hostel listings
$sql = "SELECT COUNT(*)
        FROM hostels
        WHERE hostel_status = 'pending'";

$pending_hostel_count = $conn->query($sql)->fetchColumn();

// Retrieve pending administrator applications
$sql = "SELECT
            a.application_id,
            a.user_id,
            a.authorization_document,
            a.created_at,
            u.full_name,
            u.email,
            u.phone
        FROM administrator_applications a
        INNER JOIN users u
        ON a.user_id = u.user_id
        WHERE a.application_status = 'pending'
        ORDER BY a.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute();

$pending_applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve pending hostel listings
$sql = "SELECT
            h.hostel_id,
            h.hostel_name,
            h.location,
            h.contact_number,
            h.created_at,
            u.full_name AS administrator_name
        FROM hostels h
        INNER JOIN users u
        ON h.administrator_id = u.user_id
        WHERE h.hostel_status = 'pending'
        ORDER BY h.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute();

$pending_hostels = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve active hostel administrators
$sql = "SELECT
            user_id,
            full_name,
            email,
            phone
        FROM users
        WHERE role = 'hostel_admin'
        AND account_status = 'active'
        ORDER BY full_name";

$stmt = $conn->prepare($sql);
$stmt->execute();

$active_administrators = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve suspended hostel administrators
$sql = "SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.phone
        FROM users u
        WHERE u.role = 'hostel_admin'
        AND u.account_status = 'suspended'
        AND EXISTS (
            SELECT 1
            FROM administrator_applications aa
            WHERE aa.user_id = u.user_id
            AND aa.application_status = 'approved'
        )
        ORDER BY u.full_name";

$stmt = $conn->prepare($sql);
$stmt->execute();

$suspended_administrators = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Super Administrator Dashboard</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<header class="super-admin-header">

    <h2>Hostel Booking System</h2>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="logout.php">Logout</a>
    </nav>

</header>


<div class="super-admin-container">

    <h1>
        Welcome,
        <?php echo htmlspecialchars($_SESSION["full_name"]); ?>!
    </h1>

    <p>Super Administrator Dashboard</p>


    <!-- MANAGEMENT FEEDBACK -->

    <?php if (!empty($management_message)): ?>

        <div class="management-feedback">
            <?php echo htmlspecialchars($management_message); ?>
        </div>

    <?php endif; ?>


    <!-- DASHBOARD STATISTICS -->

    <div class="super-admin-stats">

        <div class="stat-card">
            <h3>Total Students</h3>
            <p><?php echo $student_count; ?></p>
        </div>

        <div class="stat-card">
            <h3>Hostel Administrators</h3>
            <p><?php echo $hostel_admin_count; ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending Administrator Applications</h3>
            <p><?php echo $pending_admin_count; ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending Hostel Listings</h3>
            <p><?php echo $pending_hostel_count; ?></p>
        </div>

    </div>


    <!-- PENDING ADMINISTRATOR APPLICATIONS -->

    <section class="super-admin-section">

        <h2>Pending Administrator Applications</h2>

        <?php if (count($pending_applications) > 0): ?>

            <div class="table-container">

                <table>

                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Authorization Document</th>
                            <th>Date Submitted</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($pending_applications as $application): ?>

                            <tr>

                                <td><?php echo htmlspecialchars($application["full_name"]); ?></td>

                                <td><?php echo htmlspecialchars($application["email"]); ?></td>

                                <td><?php echo htmlspecialchars($application["phone"]); ?></td>

                                <td>
                                    <a
                                        href="view_document.php?id=<?php echo (int)$application["application_id"]; ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        View Document
                                    </a>
                                </td>

                                <td><?php echo htmlspecialchars($application["created_at"]); ?></td>

                                <td>

                                    <form
                                        method="POST"
                                        action="manage_applications.php"
                                        class="action-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="application_id"
                                            value="<?php echo (int)$application["application_id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="action"
                                            value="approve"
                                            class="approve-button"
                                            onclick="return confirm('Approve this administrator application?');"
                                        >
                                            Approve
                                        </button>

                                        <button
                                            type="submit"
                                            name="action"
                                            value="reject"
                                            class="reject-button"
                                            onclick="return confirm('Reject this administrator application?');"
                                        >
                                            Reject
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p>No pending administrator applications.</p>

        <?php endif; ?>

    </section>


    <!-- PENDING HOSTEL LISTINGS -->

    <section class="super-admin-section">

        <h2>Pending Hostel Listings</h2>

        <?php if (count($pending_hostels) > 0): ?>

            <div class="table-container">

                <table>

                    <thead>
                        <tr>
                            <th>Hostel Name</th>
                            <th>Location</th>
                            <th>Contact Number</th>
                            <th>Administrator</th>
                            <th>Date Submitted</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($pending_hostels as $hostel): ?>

                            <tr>

                                <td><?php echo htmlspecialchars($hostel["hostel_name"]); ?></td>

                                <td><?php echo htmlspecialchars($hostel["location"]); ?></td>

                                <td><?php echo htmlspecialchars($hostel["contact_number"] ?? "Not provided"); ?></td>

                                <td><?php echo htmlspecialchars($hostel["administrator_name"]); ?></td>

                                <td><?php echo htmlspecialchars($hostel["created_at"]); ?></td>

                                <td>

                                    <form
                                        method="POST"
                                        action="manage_hostels.php"
                                        class="action-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="hostel_id"
                                            value="<?php echo (int)$hostel["hostel_id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="action"
                                            value="approve"
                                            class="approve-button"
                                            onclick="return confirm('Approve this hostel listing?');"
                                        >
                                            Approve
                                        </button>

                                        <button
                                            type="submit"
                                            name="action"
                                            value="reject"
                                            class="reject-button"
                                            onclick="return confirm('Reject this hostel listing?');"
                                        >
                                            Reject
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p>No pending hostel listings.</p>

        <?php endif; ?>

    </section>


    <!-- ACTIVE HOSTEL ADMINISTRATORS -->

    <section class="super-admin-section">

        <h2>Active Hostel Administrators</h2>

        <?php if (count($active_administrators) > 0): ?>

            <div class="table-container">

                <table>

                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($active_administrators as $administrator): ?>

                            <tr>

                                <td><?php echo htmlspecialchars($administrator["full_name"]); ?></td>

                                <td><?php echo htmlspecialchars($administrator["email"]); ?></td>

                                <td><?php echo htmlspecialchars($administrator["phone"]); ?></td>

                                <td>

                                    <form
                                        method="POST"
                                        action="manage_applications.php"
                                        class="action-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="administrator_id"
                                            value="<?php echo (int)$administrator["user_id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="action"
                                            value="suspend"
                                            class="reject-button"
                                            onclick="return confirm('Suspend this administrator account?');"
                                        >
                                            Suspend Account
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p>No active hostel administrators found.</p>

        <?php endif; ?>

    </section>


    <!-- SUSPENDED HOSTEL ADMINISTRATORS -->

    <section class="super-admin-section">

        <h2>Suspended Hostel Administrators</h2>

        <?php if (count($suspended_administrators) > 0): ?>

            <div class="table-container">

                <table>

                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($suspended_administrators as $administrator): ?>

                            <tr>

                                <td><?php echo htmlspecialchars($administrator["full_name"]); ?></td>

                                <td><?php echo htmlspecialchars($administrator["email"]); ?></td>

                                <td><?php echo htmlspecialchars($administrator["phone"]); ?></td>

                                <td>Suspended</td>

                                <td>

                                    <form
                                        method="POST"
                                        action="manage_applications.php"
                                        class="action-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="administrator_id"
                                            value="<?php echo (int)$administrator["user_id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="action"
                                            value="reactivate"
                                            class="approve-button"
                                            onclick="return confirm('Reactivate this administrator account?');"
                                        >
                                            Reactivate Account
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p>No suspended hostel administrators.</p>

        <?php endif; ?>

    </section>


</div>

</body>
</html>