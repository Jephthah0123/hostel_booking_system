<?php

session_start();

require_once "../config/database.php";

// Protect document access
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "super_admin"
) {
    http_response_code(403);
    exit("Access denied.");
}

// Verify account is active
$stmt = $conn->prepare(
    "SELECT account_status
     FROM users
     WHERE user_id = ?
     AND role = 'super_admin'"
);

$stmt->execute([$_SESSION["user_id"]]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin["account_status"] !== "active") {
    http_response_code(403);
    exit("Access denied.");
}

// Get application ID
$application_id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$application_id) {
    http_response_code(400);
    exit("Invalid application.");
}

// Retrieve document filename
$stmt = $conn->prepare(
    "SELECT authorization_document
     FROM administrator_applications
     WHERE application_id = ?"
);

$stmt->execute([$application_id]);
$application = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$application) {
    http_response_code(404);
    exit("Application not found.");
}

// Accept only safe filenames
$filename = basename($application["authorization_document"]);

$upload_directory = realpath(
    "../assets/uploads/authorization"
);

$file_path = $upload_directory
    ? realpath($upload_directory . DIRECTORY_SEPARATOR . $filename)
    : false;

// Ensure the resolved file is inside the authorization directory
if (
    !$upload_directory ||
    !$file_path ||
    dirname($file_path) !== $upload_directory ||
    !is_file($file_path)
) {
    http_response_code(404);
    exit("Authorization document not found.");
}

// Determine MIME type
$mime = mime_content_type($file_path);

$allowed_types = [
    "application/pdf",
    "image/jpeg",
    "image/png"
];

if (!in_array($mime, $allowed_types, true)) {
    http_response_code(415);
    exit("Unsupported document type.");
}

// Display document
header("Content-Type: " . $mime);
header("Content-Disposition: inline; filename=\"" . $filename . "\"");
header("X-Content-Type-Options: nosniff");
header("Cache-Control: no-store");

readfile($file_path);
exit();

?>