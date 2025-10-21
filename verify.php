<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';

startSecureSession();

$message = '';
$success = false;

if (isset($_GET['token'])) {
    $token = $_GET['token'];

    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT id, username FROM users WHERE verification_token = ? AND email_verified = 0");
    $stmt->execute([$token]);
    $user = $stmt->fetch();

    if ($user) {
        // Verify the user
        $updateStmt = $pdo->prepare("UPDATE users SET email_verified = 1, verification_token = NULL WHERE id = ?");
        $updateStmt->execute([$user['id']]);

        $message = 'Email verified successfully! You can now login.';
        $success = true;
    } else {
        $message = 'Invalid or expired verification token.';
    }
} else {
    $message = 'No verification token provided.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification - Noddy Game</title>
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Email Verification</h1>

            <div class="alert <?php echo $success ? 'alert-success' : 'alert-error'; ?>">
                <p><?php echo sanitizeOutput($message); ?></p>
            </div>

            <?php if ($success): ?>
                <p class="text-center">
                    <a href="/login.php" class="btn btn-primary btn-large">Login Now</a>
                </p>
            <?php else: ?>
                <p class="text-center">
                    <a href="/signup.php" class="btn btn-secondary">Back to Sign Up</a>
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
