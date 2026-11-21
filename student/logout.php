<?php

session_start();

// Clear all session variables
$_SESSION = [];

// Destroy the student's session
session_destroy();

// Redirect to student login
header("Location: login.php");
exit();

?>