<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';

startSecureSession();

$errors = [];
$success = '';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: /lobby.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Validate inputs
        if (empty($username)) {
            $errors[] = 'Username is required';
        } elseif (!isValidUsername($username)) {
            $errors[] = 'Username must be 3-50 characters (letters, numbers, underscore only)';
        }

        if (empty($email)) {
            $errors[] = 'Email is required';
        } elseif (!isValidEmail($email)) {
            $errors[] = 'Invalid email format';
        }

        if (empty($password)) {
            $errors[] = 'Password is required';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters';
        }

        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match';
        }

        // Check if username or email already exists
        if (empty($errors)) {
            $pdo = getDBConnection();

            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            if ($stmt->fetch()) {
                $errors[] = 'Username or email already exists';
            }
        }

        // Create user if no errors
        if (empty($errors)) {
            $passwordHash = hashPassword($password);
            $verificationToken = generateRandomToken();

            $stmt = $pdo->prepare(
                "INSERT INTO users (username, email, password_hash, verification_token) VALUES (?, ?, ?, ?)"
            );

            if ($stmt->execute([$username, $email, $passwordHash, $verificationToken])) {
                // Send verification email
                $verificationLink = "http://" . $_SERVER['HTTP_HOST'] . "/verify.php?token=" . $verificationToken;
                $subject = "Verify your Noddy Game account";
                $message = "Hello $username,\n\nPlease click the link below to verify your email:\n\n$verificationLink\n\nThank you!";
                $headers = "From: noreply@noddygame.com";

                mail($email, $subject, $message, $headers);

                $success = 'Registration successful! Please check your email to verify your account.';
            } else {
                $errors[] = 'Registration failed. Please try again.';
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
    <title>Sign Up - Noddy Game</title>
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Join the Noddy Game!</h1>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                        <p><?php echo sanitizeOutput($error); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <p><?php echo sanitizeOutput($success); ?></p>
                    <p><a href="/login.php" class="btn btn-primary">Go to Login</a></p>
                </div>
            <?php else: ?>
                <form method="POST" action="/signup.php" class="form">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                    <div class="form-group">
                        <label for="username">Username:</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            required
                            value="<?php echo sanitizeOutput($_POST['username'] ?? ''); ?>"
                            placeholder="Enter your username"
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Email:</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            required
                            value="<?php echo sanitizeOutput($_POST['email'] ?? ''); ?>"
                            placeholder="your@email.com"
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">Password:</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            required
                            placeholder="At least 8 characters"
                        >
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password:</label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            required
                            placeholder="Re-enter password"
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-large">Sign Up</button>
                </form>

                <p class="text-center">
                    Already have an account? <a href="/login.php">Login here</a>
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
