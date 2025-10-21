<?php
/**
 * Installation Script for Noddy Game
 * Run this once to set up the database
 * DELETE THIS FILE after installation for security!
 */

// Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root'); // Change this
define('DB_PASS', ''); // Change this
define('DB_NAME', 'noddy_game');

echo "<!DOCTYPE html>
<html>
<head>
    <title>Noddy Game - Installation</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 { color: #FF6B6B; }
        .success { color: #27ae60; padding: 10px; background: #e8f5e9; border-radius: 5px; margin: 10px 0; }
        .error { color: #c0392b; padding: 10px; background: #ffebee; border-radius: 5px; margin: 10px 0; }
        .info { color: #2980b9; padding: 10px; background: #e3f2fd; border-radius: 5px; margin: 10px 0; }
        .warning { color: #d35400; padding: 10px; background: #fff3e0; border-radius: 5px; margin: 10px 0; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>Noddy Game - Installation</h1>";

try {
    // Connect to MySQL server
    $pdo = new PDO("mysql:host=" . DB_HOST, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "<div class='success'>✓ Connected to MySQL server</div>";

    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "<div class='success'>✓ Database created/verified: " . DB_NAME . "</div>";

    // Select database
    $pdo->exec("USE " . DB_NAME);

    // Read and execute schema
    $schema = file_get_contents(__DIR__ . '/database/schema.sql');

    // Remove CREATE DATABASE statements from schema file
    $schema = preg_replace('/CREATE DATABASE.*?;/i', '', $schema);
    $schema = preg_replace('/USE.*?;/i', '', $schema);

    // Split into individual statements
    $statements = array_filter(array_map('trim', explode(';', $schema)));

    foreach ($statements as $statement) {
        if (!empty($statement)) {
            $pdo->exec($statement);
        }
    }

    echo "<div class='success'>✓ Database tables created successfully</div>";

    echo "<div class='info'>
        <strong>Installation Complete!</strong><br><br>
        Next steps:<br>
        1. Update database credentials in <code>config/database.php</code> if needed<br>
        2. Configure your web server to point to this directory<br>
        3. <strong>DELETE this install.php file for security!</strong><br>
        4. Visit <a href='/index.php'>your site</a> and create an account
    </div>";

    echo "<div class='warning'>
        <strong>IMPORTANT:</strong> Delete this install.php file now for security!
    </div>";

} catch (PDOException $e) {
    echo "<div class='error'>✗ Installation failed: " . htmlspecialchars($e->getMessage()) . "</div>";
    echo "<div class='info'>
        Please check:<br>
        1. MySQL is running<br>
        2. Database credentials are correct in this file<br>
        3. MySQL user has permission to create databases
    </div>";
}

echo "</div></body></html>";
?>
