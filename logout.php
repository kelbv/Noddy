<?php
require_once __DIR__ . '/includes/security.php';

startSecureSession();

// Destroy session and logout
session_unset();
session_destroy();

// Redirect to login
header('Location: /login.php');
exit;
