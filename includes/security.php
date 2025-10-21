<?php
// Security helper functions

// Start secure session
function startSecureSession() {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
        session_start();
    }
}

// Generate CSRF token
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verify CSRF token
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Sanitize output to prevent XSS
function sanitizeOutput($data) {
    if (is_array($data)) {
        return array_map('sanitizeOutput', $data);
    }
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

// Validate email format
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Validate username (alphanumeric and underscore, 3-50 chars)
function isValidUsername($username) {
    return preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username);
}

// Hash password securely
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

// Verify password
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Generate random token
function generateRandomToken($length = 32) {
    return bin2hex(random_bytes($length));
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Require login
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: /login.php');
        exit;
    }
}

// Get current user ID
function getCurrentUserId() {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

// Get current username
function getCurrentUsername() {
    return isset($_SESSION['username']) ? $_SESSION['username'] : null;
}

// Check for offensive words
function containsOffensiveWords($text) {
    $offensiveWords = [
        'damn', 'hell', 'crap', 'ass', 'bastard', 'bitch', 'shit', 'fuck',
        'penis', 'vagina', 'cock', 'dick', 'pussy', 'cunt', 'whore', 'slut'
        // Add more as needed
    ];

    $text = strtolower($text);
    foreach ($offensiveWords as $word) {
        if (strpos($text, $word) !== false) {
            return true;
        }
    }
    return false;
}

// Validate Noddy title
function validateNoddyTitle($title) {
    $words = explode(' ', trim($title));
    $wordCount = count($words);

    // Check word count (2-7 words)
    if ($wordCount < 2 || $wordCount > 7) {
        return ['valid' => false, 'error' => 'Title must be 2-7 words'];
    }

    // Check if contains "Noddy"
    $hasNoddy = false;
    foreach ($words as $word) {
        if (stripos($word, 'noddy') !== false) {
            $hasNoddy = true;
            break;
        }
    }

    if (!$hasNoddy) {
        return ['valid' => false, 'error' => 'Title must contain "Noddy"'];
    }

    // Check for offensive words
    if (containsOffensiveWords($title)) {
        return ['valid' => false, 'error' => 'Title contains inappropriate words'];
    }

    return ['valid' => true];
}

// Get initials from title
function getInitials($title) {
    $words = explode(' ', trim($title));
    $initials = [];
    foreach ($words as $word) {
        $initials[] = strtoupper(substr($word, 0, 1));
    }
    return $initials;
}

// Rate limiting helper
function checkRateLimit($key, $maxAttempts = 5, $timeWindow = 300) {
    if (!isset($_SESSION['rate_limit'])) {
        $_SESSION['rate_limit'] = [];
    }

    $now = time();
    if (!isset($_SESSION['rate_limit'][$key])) {
        $_SESSION['rate_limit'][$key] = ['count' => 1, 'start' => $now];
        return true;
    }

    $data = $_SESSION['rate_limit'][$key];

    // Reset if time window has passed
    if ($now - $data['start'] > $timeWindow) {
        $_SESSION['rate_limit'][$key] = ['count' => 1, 'start' => $now];
        return true;
    }

    // Check if limit exceeded
    if ($data['count'] >= $maxAttempts) {
        return false;
    }

    // Increment counter
    $_SESSION['rate_limit'][$key]['count']++;
    return true;
}
