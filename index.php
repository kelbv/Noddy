<?php
require_once __DIR__ . '/includes/security.php';

startSecureSession();

// Redirect to lobby if logged in, otherwise to login page
if (isLoggedIn()) {
    header('Location: /lobby.php');
} else {
    header('Location: /login.php');
}
exit;
