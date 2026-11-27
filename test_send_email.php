<?php

require_once __DIR__ . '/includes/send_email.php';

$sent = sendEmail(
    'jephthahadjabengmensah@gmail.com',
    'Test Recipient',
    'Hostel Booking System - Email Function Test',
    '<h2>Reusable Email Function Works!</h2>
     <p>Your system can now send emails using its reusable email function.</p>',
    'Your reusable email function is working successfully.'
);

if ($sent) {
    echo "SUCCESS: Reusable email function is working!";
} else {
    echo "ERROR: Email could not be sent. Check your server error log.";
}

?>