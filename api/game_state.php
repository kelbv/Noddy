<?php
/**
 * API endpoint to get current game state
 * Returns JSON for AJAX polling
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

startSecureSession();

header('Content-Type: application/json');

// Check if logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$gameCode = $_GET['code'] ?? '';
if (empty($gameCode)) {
    http_response_code(400);
    echo json_encode(['error' => 'Game code required']);
    exit;
}

$pdo = getDBConnection();
$userId = getCurrentUserId();

// Get game data
$stmt = $pdo->prepare("SELECT * FROM games WHERE game_code = ?");
$stmt->execute([$gameCode]);
$game = $stmt->fetch();

if (!$game) {
    http_response_code(404);
    echo json_encode(['error' => 'Game not found']);
    exit;
}

$gameId = $game['id'];

// Check if user is in game
$stmt = $pdo->prepare("SELECT * FROM game_players WHERE game_id = ? AND user_id = ?");
$stmt->execute([$gameId, $userId]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'Not in this game']);
    exit;
}

// Get players
$stmt = $pdo->prepare("
    SELECT gp.user_id, gp.score, u.username
    FROM game_players gp
    INNER JOIN users u ON gp.user_id = u.id
    WHERE gp.game_id = ?
    ORDER BY gp.joined_at ASC
");
$stmt->execute([$gameId]);
$players = $stmt->fetchAll();

// Get recent actions
$stmt = $pdo->prepare("
    SELECT ga.*, u.username
    FROM game_actions ga
    INNER JOIN users u ON ga.user_id = u.id
    WHERE ga.game_id = ?
    ORDER BY ga.created_at DESC
    LIMIT 10
");
$stmt->execute([$gameId]);
$actions = $stmt->fetchAll();

// Get active player
$activePlayer = null;
if ($game['active_player_id']) {
    $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
    $stmt->execute([$game['active_player_id']]);
    $activePlayer = $stmt->fetch();
}

// Build response
$response = [
    'game' => [
        'id' => $game['id'],
        'code' => $game['game_code'],
        'status' => $game['status'],
        'active_player_id' => $game['active_player_id'],
        'active_player_username' => $activePlayer ? $activePlayer['username'] : null,
        'updated_at' => $game['updated_at']
    ],
    'players' => $players,
    'actions' => $actions,
    'is_active_player' => ($game['active_player_id'] == $userId),
    'user_id' => $userId
];

// If active player, include secret title
if ($game['active_player_id'] == $userId && $game['secret_title']) {
    $response['secret_title'] = $game['secret_title'];
    $response['revealed_words'] = json_decode($game['revealed_words'], true);
}

// If not active player, include revealed state
if ($game['active_player_id'] != $userId && $game['secret_title']) {
    $secretWords = explode(' ', $game['secret_title']);
    $revealedWords = json_decode($game['revealed_words'], true);
    $display = [];

    foreach ($secretWords as $index => $word) {
        if ($revealedWords[$index] !== null) {
            $display[] = ['type' => 'revealed', 'text' => $revealedWords[$index]];
        } else {
            $display[] = ['type' => 'initial', 'text' => strtoupper(substr($word, 0, 1))];
        }
    }

    $response['title_display'] = $display;
}

echo json_encode($response);
