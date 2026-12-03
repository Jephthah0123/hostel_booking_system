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

$admin_id = (int) $_SESSION["user_id"];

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

// Validate hostel ID
if (
    !isset($_GET["hostel_id"]) ||
    !ctype_digit((string) $_GET["hostel_id"])
) {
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

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// Keep submitted values available if validation fails
$form_hostel_name = $hostel["hostel_name"];
$form_location = $hostel["location"];
$form_contact_number = $hostel["contact_number"];
$form_description = $hostel["description"] ?? "";
$form_hostel_rules = $hostel["hostel_rules"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $form_hostel_name = trim($_POST["hostel_name"] ?? "");
    $form_location = trim($_POST["location"] ?? "");
    $form_contact_number = trim($_POST["contact_number"] ?? "");
    $form_description = trim($_POST["description"] ?? "");
    $form_hostel_rules = trim($_POST["hostel_rules"] ?? "");

    $action = $_POST["action"] ?? "";

    if (!in_array($action, ["save_draft", "submit"], true)) {

        $error = "Invalid action.";

    } elseif (
        $form_hostel_name === "" ||
        $form_location === "" ||
        $form_contact_number === ""
    ) {

        $error = "Hostel name, location and contact number are required.";

    } elseif (
        strlen($form_hostel_name) > 180 ||
        strlen($form_location) > 255 ||
        strlen($form_contact_number) > 30
    ) {

        $error = "One or more fields exceed the allowed length.";

    } elseif (
        $form_hostel_name === "Hostel details to be completed" ||
        $form_location === "Not provided" ||
        $form_contact_number === "Not provided"
    ) {

        $error = "Replace the placeholder information with your actual hostel details.";

    } else {

        $uploaded_files = [];

        try {

            $conn->beginTransaction();

            // Count existing hostel photographs
            $sql = "SELECT COUNT(*)
                    FROM hostel_images
                    WHERE hostel_id = ?";

            $stmt = $conn->prepare($sql);
            $stmt->execute([$hostel_id]);

            $existing_image_count = (int) $stmt->fetchColumn();

            // Update hostel information
            $sql = "UPDATE hostels
                    SET hostel_name = ?,
                        location = ?,
                        contact_number = ?,
                        description = ?,
                        hostel_rules = ?
                    WHERE hostel_id = ?
                    AND administrator_id = ?";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $form_hostel_name,
                $form_location,
                $form_contact_number,
                $form_description,
                $form_hostel_rules,
                $hostel_id,
                $admin_id
            ]);

            // Process uploaded photographs
            $new_image_count = 0;

            if (
                isset($_FILES["hostel_images"]) &&
                is_array($_FILES["hostel_images"]["name"])
            ) {

                $selected_count = count($_FILES["hostel_images"]["name"]);

                $allowed_types = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp"
                ];

                $upload_directory = "../assets/uploads/hostel_images/";

                if (!is_dir($upload_directory)) {
                    throw new Exception("The hostel image folder does not exist.");
                }

                if (!is_writable($upload_directory)) {
                    throw new Exception("The hostel image folder is not writable.");
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);

                for ($i = 0; $i < $selected_count; $i++) {

                    $upload_error = $_FILES["hostel_images"]["error"][$i];

                    if ($upload_error === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($upload_error !== UPLOAD_ERR_OK) {
                        throw new Exception("A photograph could not be uploaded. Check its size and try again.");
                    }

                    $temporary_file = $_FILES["hostel_images"]["tmp_name"][$i];

                    if (!is_uploaded_file($temporary_file)) {
                        throw new Exception("An invalid photograph was detected.");
                    }

                    $file_size = (int) $_FILES["hostel_images"]["size"][$i];

                    if ($file_size > 5 * 1024 * 1024) {
                        throw new Exception("Each photograph must be 5MB or smaller.");
                    }

                    $mime_type = $finfo->file($temporary_file);

                    if (!isset($allowed_types[$mime_type])) {
                        throw new Exception("Only JPG, PNG and WEBP photographs are allowed.");
                    }

                    if (($existing_image_count + $new_image_count) >= 10) {
                        throw new Exception("A hostel can have a maximum of 10 photographs.");
                    }

                    $extension = $allowed_types[$mime_type];

                    $filename = bin2hex(random_bytes(16)) . "." . $extension;

                    $destination = $upload_directory . $filename;

                    if (!move_uploaded_file($temporary_file, $destination)) {
                        throw new Exception("Unable to save an uploaded photograph.");
                    }

                    $uploaded_files[] = $destination;

                    // Make the first photograph the primary image
                    $is_primary = (
                        $existing_image_count === 0 &&
                        $new_image_count === 0
                    ) ? 1 : 0;

                    $sql = "INSERT INTO hostel_images
                            (
                                hostel_id,
                                image_path,
                                image_category,
                                is_primary
                            )
                            VALUES (?, ?, 'other', ?)";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $hostel_id,
                        $filename,
                        $is_primary
                    ]);

                    $new_image_count++;
                }
            }

            // Determine listing status
            if ($action === "save_draft") {

                $new_status = "draft";

            } else {

                // Require hostel rules
                if ($form_hostel_rules === "") {
                    throw new Exception("Enter the hostel rules before submitting.");
                }

                // Require at least one room
                $sql = "SELECT COUNT(*)
                        FROM rooms
                        WHERE hostel_id = ?";

                $stmt = $conn->prepare($sql);
                $stmt->execute([$hostel_id]);

                $room_count = (int) $stmt->fetchColumn();

                if ($room_count < 1) {
                    throw new Exception("Add at least one room before submitting.");
                }

                // Require at least one photograph
                $sql = "SELECT COUNT(*)
                        FROM hostel_images
                        WHERE hostel_id = ?";

                $stmt = $conn->prepare($sql);
                $stmt->execute([$hostel_id]);

                $image_count = (int) $stmt->fetchColumn();

                if ($image_count < 1) {
                    throw new Exception("Upload at least one hostel photograph before submitting.");
                }

                $new_status = "pending";
            }

            // Update listing status
            $sql = "UPDATE hostels
                    SET hostel_status = ?
                    WHERE hostel_id = ?
                    AND administrator_id = ?";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $new_status,
                $hostel_id,
                $admin_id
            ]);

            $conn->commit();

            // Redirect after successful save
            if ($action === "submit") {

                header(
                    "Location: dashboard.php?success=" .
                    urlencode("Hostel listing submitted for Super Admin approval.")
                );

            } else {

                header(
                    "Location: manage_hostel.php?hostel_id=" .
                    $hostel_id .
                    "&success=" .
                    urlencode("Hostel information saved as a draft.")
                );

            }

            exit();

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            // Remove uploaded files if the transaction failed
            foreach ($uploaded_files as $file) {

                if (file_exists($file)) {
                    unlink($file);
                }

            }

            error_log(
                "Manage Hostel Error: " . $e->getMessage()
            );

            $error = $e->getMessage();

        }
    }
}

// Retrieve hostel photographs
$sql = "SELECT *
        FROM hostel_images
        WHERE hostel_id = ?
        ORDER BY is_primary DESC, uploaded_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute([$hostel_id]);

$images = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Refresh hostel information
$sql = "SELECT *
        FROM hostels
        WHERE hostel_id = ?
        AND administrator_id = ?";

$stmt = $conn->prepare($sql);
$stmt->execute([$hostel_id, $admin_id]);

$hostel = $stmt->fetch(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Hostel</title>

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

    <h1>Manage Hostel Information</h1>

    <h2>
        <?php echo htmlspecialchars($hostel["hostel_name"]); ?>
    </h2>

    <p>
        Listing Status:
        <strong>
            <?php echo htmlspecialchars(ucfirst($hostel["hostel_status"])); ?>
        </strong>
    </p>

    <?php if (isset($_GET["success"])): ?>

        <p class="approved-message">
            <?php echo htmlspecialchars($_GET["success"]); ?>
        </p>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <p class="pending-message">
            <?php echo htmlspecialchars($error); ?>
        </p>

    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
        >

        <h3>Hostel Details</h3>

        <label>Hostel Name</label>

        <input
            type="text"
            name="hostel_name"
            maxlength="180"
            value="<?php echo htmlspecialchars($form_hostel_name); ?>"
            required
        >

        <label>Hostel Location</label>

        <input
            type="text"
            name="location"
            maxlength="255"
            value="<?php echo htmlspecialchars($form_location); ?>"
            required
        >

        <label>Contact Number</label>

        <input
            type="tel"
            name="contact_number"
            maxlength="30"
            value="<?php echo htmlspecialchars($form_contact_number); ?>"
            required
        >

        <label>Hostel Description</label>

        <textarea
            name="description"
            rows="4"
        ><?php echo htmlspecialchars($form_description); ?></textarea>

        <label>Hostel Rules</label>

        <textarea
            name="hostel_rules"
            rows="6"
            placeholder="Enter the rules students must follow..."
        ><?php echo htmlspecialchars($form_hostel_rules); ?></textarea>

        <h2>Upload Hostel Photographs</h2>

        <p>
            Upload genuine photographs of your hostel, such as
            the exterior, bedrooms, bathrooms, kitchen and facilities.
        </p>

        <p>
            Accepted formats: JPG, PNG and WEBP.
            Maximum size: 5MB per photograph.
            Maximum total: 10 photographs.
        </p>

        <label>Select Photographs</label>

        <input
            type="file"
            name="hostel_images[]"
            accept=".jpg,.jpeg,.png,.webp"
            multiple
        >

        <br><br>

        <h3>Uploaded Photographs</h3>

        <?php if (count($images) > 0): ?>

            <div class="hostel-grid">

                <?php foreach ($images as $image): ?>

                    <div class="hostel-card">

                        <img
                            src="../assets/uploads/hostel_images/<?php echo rawurlencode($image["image_path"]); ?>"
                            alt="Hostel photograph"
                            style="width:100%; height:180px; object-fit:cover;"
                        >

                        <?php if ((int)$image["is_primary"] === 1): ?>

                            <p><strong>Primary Photograph</strong></p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <p>No photographs uploaded yet.</p>

        <?php endif; ?>

        <br>

        <button
            type="submit"
            name="action"
            value="save_draft"
        >
            Save as Draft
        </button>

        <button
            type="submit"
            name="action"
            value="submit"
        >
            Submit for Approval
        </button>

    </form>

    <br>

    <a href="dashboard.php">Back to Dashboard</a>

</div>

</body>

</html>