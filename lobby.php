<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';

startSecureSession();
requireLogin();

$pdo = getDBConnection();
$userId = getCurrentUserId();
$username = getCurrentUsername();
$errors = [];
$success = '';

// Handle create game
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request';
    } else {
        // Generate unique game code
        $gameCode = strtoupper(substr(md5(uniqid()), 0, 6));

        $stmt = $pdo->prepare("INSERT INTO games (game_code, status) VALUES (?, 'waiting')");
        if ($stmt->execute([$gameCode])) {
            $gameId = $pdo->lastInsertId();

            // Add creator as player
            $stmt = $pdo->prepare("INSERT INTO game_players (game_id, user_id) VALUES (?, ?)");
            $stmt->execute([$gameId, $userId]);

            header("Location: /game.php?code=$gameCode");
            exit;
        } else {
            $errors[] = 'Failed to create game';
        }
    }
}

// Handle join game
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'join') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request';
    } else {
        $gameCode = strtoupper(trim($_POST['game_code'] ?? ''));

        // Find game
        $stmt = $pdo->prepare("SELECT id, status FROM games WHERE game_code = ?");
        $stmt->execute([$gameCode]);
        $game = $stmt->fetch();

        if (!$game) {
            $errors[] = 'Game not found';
        } elseif ($game['status'] === 'finished') {
            $errors[] = 'Game has already finished';
        } else {
            // Check if already in game
            $stmt = $pdo->prepare("SELECT id FROM game_players WHERE game_id = ? AND user_id = ?");
            $stmt->execute([$game['id'], $userId]);

            if ($stmt->fetch()) {
                // Already in game, just redirect
                header("Location: /game.php?code=$gameCode");
                exit;
            } else {
                // Add player to game
                $stmt = $pdo->prepare("INSERT INTO game_players (game_id, user_id) VALUES (?, ?)");
                if ($stmt->execute([$game['id'], $userId])) {
                    header("Location: /game.php?code=$gameCode");
                    exit;
                } else {
                    $errors[] = 'Failed to join game';
                }
            }
        }
    }
}

// Get user's active games
$stmt = $pdo->prepare("
    SELECT g.game_code, g.status, g.created_at, COUNT(gp.id) as player_count
    FROM games g
    INNER JOIN game_players gp ON g.id = gp.game_id
    WHERE g.id IN (SELECT game_id FROM game_players WHERE user_id = ?)
    AND g.status != 'finished'
    GROUP BY g.id
    ORDER BY g.created_at DESC
");
$stmt->execute([$userId]);
$myGames = $stmt->fetchAll();

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Game Lobby - Noddy Game</title>
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Noddy Game Lobby</h1>
            <div class="user-info">
                Welcome, <strong><?php echo sanitizeOutput($username); ?></strong>!
                <a href="/logout.php" class="btn btn-small btn-secondary">Logout</a>
            </div>
        </div>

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
            </div>
        <?php endif; ?>

        <div class="lobby-grid">
            <div class="card">
                <h2>Create New Game</h2>
                <p>Start a new Noddy game and invite your friends!</p>
                <form method="POST" action="/lobby.php">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="action" value="create">
                    <button type="submit" class="btn btn-primary btn-large">Create Game</button>
                </form>
            </div>

            <div class="card">
                <h2>Join Game</h2>
                <p>Enter a game code to join an existing game:</p>
                <form method="POST" action="/lobby.php">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="action" value="join">
                    <div class="form-group">
                        <input
                            type="text"
                            name="game_code"
                            placeholder="Enter game code"
                            maxlength="6"
                            required
                            style="text-transform: uppercase;"
                        >
                    </div>
                    <button type="submit" class="btn btn-success btn-large">Join Game</button>
                </form>
            </div>
        </div>

        <?php if (!empty($myGames)): ?>
            <div class="card">
                <h2>Your Active Games</h2>
                <div class="games-list">
                    <?php foreach ($myGames as $game): ?>
                        <div class="game-item">
                            <div class="game-info">
                                <strong>Game Code: <?php echo sanitizeOutput($game['game_code']); ?></strong>
                                <span class="status-badge status-<?php echo $game['status']; ?>">
                                    <?php echo sanitizeOutput(ucfirst($game['status'])); ?>
                                </span>
                                <span><?php echo $game['player_count']; ?> player(s)</span>
                            </div>
                            <a href="/game.php?code=<?php echo sanitizeOutput($game['game_code']); ?>" class="btn btn-primary">
                                Enter Game
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card info-card">
            <h2>How to Play</h2>
            <ol class="rules-list">
                <li>One player is the <strong>Active Player</strong> who thinks of a secret Noddy book title (2-7 words)</li>
                <li>The Active Player shows only the <strong>initials</strong> of each word</li>
                <li>Other players take turns to either:
                    <ul>
                        <li><strong>ASK</strong> questions about specific words (Yes/No answers)</li>
                        <li><strong>GUESS</strong> the complete title</li>
                    </ul>
                </li>
                <li>When a word is correctly identified, it gets revealed in full</li>
                <li>First player to guess the complete title becomes the new Active Player!</li>
            </ol>
        </div>
    </div>
</body>
</html>
