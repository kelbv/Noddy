<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';

startSecureSession();

$errors = [];

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: /lobby.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Rate limiting
    if (!checkRateLimit('login', 5, 300)) {
        $errors[] = 'Too many login attempts. Please try again in 5 minutes.';
    } elseif (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            $errors[] = 'Username and password are required';
        } else {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT id, username, password_hash, email_verified FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch();

            if ($user && verifyPassword($password, $user['password_hash'])) {
                if ($user['email_verified'] == 0) {
                    $errors[] = 'Please verify your email before logging in.';
                } else {
                    // Login successful
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];

                    // Update last login
                    $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                    $updateStmt->execute([$user['id']]);

                    header('Location: /lobby.php');
                    exit;
                }
            } else {
                $errors[] = 'Invalid username or password';
            }
        }
    }
}

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Noddy Game</title>
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Welcome to Noddy Game!</h1>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                        <p><?php echo sanitizeOutput($error); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="/login.php" class="form">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div class="form-group">
                    <label for="username">Username or Email:</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        required
                        value="<?php echo sanitizeOutput($_POST['username'] ?? ''); ?>"
                        placeholder="Enter your username or email"
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password:</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        placeholder="Enter your password"
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-large">Login</button>
            </form>

            <p class="text-center">
                Don't have an account? <a href="/signup.php">Sign up here</a>
            </p>
        </div>
    </div>
</body>
</html>
