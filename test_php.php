<?php

echo "PHP started.<br>";

$connection = new mysqli(
    "127.0.0.1",
    "root",
    "",
    "hostel_booking_system_db",
    3307
);

echo "MySQL connection successful!";

?>