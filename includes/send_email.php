<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load PHPMailer and Brevo configuration
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/email.php';

function sendEmail(
    string $recipientEmail,
    string $recipientName,
    string $subject,
    string $htmlBody,
    string $plainText = ''
): bool {

    $mail = new PHPMailer(true);

    try {

        // SMTP configuration
        $mail->isSMTP();
        $mail->Host = BREVO_SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = BREVO_SMTP_USERNAME;
        $mail->Password = BREVO_SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = BREVO_SMTP_PORT;

        $mail->Timeout = 30;
        $mail->SMTPKeepAlive = false;

        // Sender details
        $mail->setFrom(
            BREVO_SENDER_EMAIL,
            BREVO_SENDER_NAME
        );

        // Recipient details
        $mail->addAddress(
            $recipientEmail,
            $recipientName
        );

        // Email content
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;

        // Plain-text alternative
        $mail->AltBody = !empty($plainText)
            ? $plainText
            : strip_tags($htmlBody);

        // Send email
        $mail->send();

        error_log(
            'Hostel Booking System: Email sent successfully to ' .
            $recipientEmail
        );

        return true;

    } catch (Throwable $e) {

        // Record the actual error in the PHP error log
        error_log(
            'Hostel Booking System email failed. ' .
            'Recipient: ' . $recipientEmail .
            ' | Error: ' . $e->getMessage() .
            ' | PHPMailer: ' . $mail->ErrorInfo
        );

        return false;
    }
}

?>