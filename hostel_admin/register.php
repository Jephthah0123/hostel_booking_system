<?php

require_once "../config/database.php";
require_once "../includes/send_email.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    $hostel_name = trim($_POST["hostel_name"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $contact_number = trim($_POST["contact_number"] ?? "");
    $description = trim($_POST["description"] ?? "");

    $document = $_FILES["authorization_document"] ?? null;

    if (
        empty($full_name) ||
        empty($email) ||
        empty($phone) ||
        empty($password) ||
        empty($hostel_name) ||
        empty($location) ||
        empty($contact_number)
    ) {

        $message = "Please complete all required fields.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $message_type = "error";

    } elseif (
        !$document ||
        $document["error"] !== UPLOAD_ERR_OK
    ) {

        $message = "Please upload your authorization document.";
        $message_type = "error";

    } else {

        $allowed_types = [
            "application/pdf" => "pdf",
            "image/jpeg" => "jpg",
            "image/png" => "png"
        ];

        $file_size = $document["size"];
        $file_type = mime_content_type($document["tmp_name"]);

        if (!isset($allowed_types[$file_type])) {

            $message = "Only PDF, JPG and PNG documents are allowed.";
            $message_type = "error";

        } elseif ($file_size > 5 * 1024 * 1024) {

            $message = "The document must not exceed 5MB.";
            $message_type = "error";

        } else {

            $destination = null;

            try {

                // Check whether email already exists
                $check = $conn->prepare(
                    "SELECT user_id FROM users WHERE email = ?"
                );

                $check->execute([$email]);

                if ($check->fetch()) {

                    $message = "This email address is already registered.";
                    $message_type = "error";

                } else {

                    $upload_directory = "../assets/uploads/authorization/";

                    $filename = bin2hex(random_bytes(16))
                              . "." . $allowed_types[$file_type];

                    $destination = $upload_directory . $filename;

                    $conn->beginTransaction();

                    // Create administrator account
                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $sql = "INSERT INTO users
                            (full_name, email, phone, password, role, account_status)
                            VALUES (?, ?, ?, ?, 'hostel_admin', 'pending')";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $full_name,
                        $email,
                        $phone,
                        $hashed_password
                    ]);

                    $user_id = $conn->lastInsertId();

                    // Create administrator application
                    $sql = "INSERT INTO administrator_applications
                            (user_id, authorization_document, application_status)
                            VALUES (?, ?, 'pending')";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $user_id,
                        $filename
                    ]);

                    // Create hostel listing separately
                    $sql = "INSERT INTO hostels
                            (administrator_id, hostel_name, location,
                             contact_number, description, hostel_status)
                            VALUES (?, ?, ?, ?, ?, 'pending')";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $user_id,
                        $hostel_name,
                        $location,
                        $contact_number,
                        $description
                    ]);

                    // Save the uploaded document
                    if (!move_uploaded_file(
                        $document["tmp_name"],
                        $destination
                    )) {

                        throw new Exception("Document upload failed.");

                    }

                    $conn->commit();

                    // Send application confirmation email
                    $subject = "Hostel Administrator Application Received";

                    $safe_name = htmlspecialchars(
                        $full_name,
                        ENT_QUOTES,
                        'UTF-8'
                    );

                    $safe_hostel = htmlspecialchars(
                        $hostel_name,
                        ENT_QUOTES,
                        'UTF-8'
                    );

                    $htmlBody = "
                        <html>
                        <body>
                            <h2>Hello, {$safe_name}!</h2>

                            <p>Your Hostel Administrator application has been
                            submitted successfully.</p>

                            <p><strong>Hostel name:</strong> {$safe_hostel}</p>

                            <p>Your administrator account and hostel listing
                            are currently awaiting Super Administrator review.</p>

                            <p>You will receive another notification when
                            a decision has been made about your application.</p>

                            <p>Thank you for registering with us.</p>

                            <p><strong>USTED Hostel Booking System</strong></p>
                        </body>
                        </html>
                    ";

                    $plainText = "Hello, $full_name!

Your Hostel Administrator application has been submitted successfully.

Hostel name: $hostel_name

Your administrator account and hostel listing are currently awaiting Super Administrator review.

You will receive another notification when a decision has been made about your application.

Thank you for registering with us.

USTED Hostel Booking System";

                    $emailSent = false;

                    try {

                        $emailSent = sendEmail(
                            $email,
                            $full_name,
                            $subject,
                            $htmlBody,
                            $plainText
                        );

                    } catch (Throwable $emailError) {

                        error_log(
                            "Hostel Admin registration email failed: " .
                            $emailError->getMessage()
                        );

                    }

                    if ($emailSent) {

                        $message = "Application submitted successfully! A confirmation email has been sent to your email address. Your account is awaiting Super Administrator approval.";

                    } else {

                        $message = "Application submitted successfully! However, we could not send the confirmation email. Your application is still awaiting Super Administrator approval.";

                    }

                    $message_type = "success";

                }

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                if ($destination && file_exists($destination)) {
                    unlink($destination);
                }

                $message = "Application could not be submitted. Please try again.";
                $message_type = "error";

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

    <title>Hostel Administrator Registration</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

    <div class="admin-register-container">

        <div class="admin-register-card">

            <h1>Hostel Administrator Registration</h1>

            <p class="subtitle">
                Submit your details and hostel information for approval.
            </p>

            <?php if (!empty($message)): ?>

                <div class="message <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>

            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">

                <h3>Personal Information</h3>

                <div class="form-group">

                    <label>Full Name</label>

                    <input type="text" name="full_name" required>

                </div>

                <div class="form-group">

                    <label>Email Address</label>

                    <input type="email" name="email" required>

                </div>

                <div class="form-group">

                    <label>Phone Number</label>

                    <input type="tel" name="phone" required>

                </div>

                <div class="form-group">

                    <label>Password</label>

                    <input type="password" name="password" required>

                </div>

                <div class="form-group">

                    <label>Confirm Password</label>

                    <input type="password" name="confirm_password" required>

                </div>

                <h3>Hostel Information</h3>

                <div class="form-group">

                    <label>Hostel Name</label>

                    <input type="text" name="hostel_name" required>

                </div>

                <div class="form-group">

                    <label>Hostel Location</label>

                    <input type="text" name="location" required>

                </div>

                <div class="form-group">

                    <label>Hostel Contact Number</label>

                    <input type="tel" name="contact_number" required>

                </div>

                <div class="form-group">

                    <label>Hostel Description</label>

                    <textarea name="description" rows="4"></textarea>

                </div>

                <h3>Authorization Evidence</h3>

                <div class="form-group">

                    <label>Upload Authorization Document</label>

                    <input
                        type="file"
                        name="authorization_document"
                        accept=".pdf,.jpg,.jpeg,.png"
                        required
                    >

                    <small>
                        Accepted formats: PDF, JPG and PNG. Maximum size: 5MB.
                    </small>

                </div>

                <button type="submit" class="register-btn">
                    Submit Application
                </button>

            </form>

            <p class="login-link">
                Already registered?
                <a href="login.php">Login</a>
            </p>

        </div>

    </div>

</body>

</html>