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

// Get game code
$gameCode = $_GET['code'] ?? '';
if (empty($gameCode)) {
    header('Location: /lobby.php');
    exit;
}

// Get game data
$stmt = $pdo->prepare("SELECT * FROM games WHERE game_code = ?");
$stmt->execute([$gameCode]);
$game = $stmt->fetch();

if (!$game) {
    header('Location: /lobby.php');
    exit;
}

$gameId = $game['id'];

// Check if user is in game
$stmt = $pdo->prepare("SELECT * FROM game_players WHERE game_id = ? AND user_id = ?");
$stmt->execute([$gameId, $userId]);
$playerInGame = $stmt->fetch();

if (!$playerInGame) {
    header('Location: /lobby.php');
    exit;
}

// Get all players
$stmt = $pdo->prepare("
    SELECT gp.*, u.username
    FROM game_players gp
    INNER JOIN users u ON gp.user_id = u.id
    WHERE gp.game_id = ?
    ORDER BY gp.joined_at ASC
");
$stmt->execute([$gameId]);
$players = $stmt->fetchAll();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request';
    } else {
        $action = $_POST['action'] ?? '';

        // Start game (set secret title)
        if ($action === 'start_game') {
            $secretTitle = trim($_POST['secret_title'] ?? '');

            $validation = validateNoddyTitle($secretTitle);
            if (!$validation['valid']) {
                $errors[] = $validation['error'];
            } else {
                // Initialize revealed words as JSON array of nulls
                $words = explode(' ', $secretTitle);
                $revealedWords = array_fill(0, count($words), null);

                $stmt = $pdo->prepare("
                    UPDATE games
                    SET status = 'active', active_player_id = ?, secret_title = ?, revealed_words = ?
                    WHERE id = ?
                ");
                $stmt->execute([$userId, $secretTitle, json_encode($revealedWords), $gameId]);

                // Log action
                $stmt = $pdo->prepare("
                    INSERT INTO game_actions (game_id, user_id, action_type, action_data)
                    VALUES (?, ?, 'new_round', ?)
                ");
                $stmt->execute([$gameId, $userId, json_encode(['title_length' => count($words)])]);

                header("Location: /game.php?code=$gameCode");
                exit;
            }
        }

        // Ask question
        if ($action === 'ask') {
            $wordIndex = (int)($_POST['word_index'] ?? 0);
            $question = trim($_POST['question'] ?? '');

            if (empty($question)) {
                $errors[] = 'Question cannot be empty';
            } elseif ($game['active_player_id'] == $userId) {
                $errors[] = 'Active player cannot ask questions';
            } else {
                // Log the question
                $stmt = $pdo->prepare("
                    INSERT INTO game_actions (game_id, user_id, action_type, action_data)
                    VALUES (?, ?, 'ask', ?)
                ");
                $stmt->execute([$gameId, $userId, json_encode([
                    'word_index' => $wordIndex,
                    'question' => $question
                ])]);

                $success = 'Question submitted! Waiting for Active Player to answer.';
            }
        }

        // Answer question
        if ($action === 'answer') {
            $actionId = (int)($_POST['action_id'] ?? 0);
            $answer = $_POST['answer'] ?? '';

            if ($game['active_player_id'] != $userId) {
                $errors[] = 'Only the Active Player can answer questions';
            } elseif (!in_array($answer, ['yes', 'no'])) {
                $errors[] = 'Invalid answer';
            } else {
                // Update the action with the answer
                $stmt = $pdo->prepare("
                    UPDATE game_actions
                    SET action_data = JSON_SET(action_data, '$.answer', ?)
                    WHERE id = ? AND game_id = ?
                ");
                $stmt->execute([$answer, $actionId, $gameId]);

                $success = 'Answer submitted!';
            }
        }

        // Reveal word
        if ($action === 'reveal_word') {
            $wordIndex = (int)($_POST['word_index'] ?? 0);
            $word = trim($_POST['word'] ?? '');

            if ($game['active_player_id'] != $userId) {
                $errors[] = 'Only the Active Player can reveal words';
            } else {
                $secretWords = explode(' ', $game['secret_title']);
                $revealedWords = json_decode($game['revealed_words'], true);

                if (!isset($secretWords[$wordIndex])) {
                    $errors[] = 'Invalid word index';
                } elseif (strcasecmp($secretWords[$wordIndex], $word) !== 0) {
                    $errors[] = 'Word does not match the secret title';
                } else {
                    // Reveal the word
                    $revealedWords[$wordIndex] = $secretWords[$wordIndex];

                    $stmt = $pdo->prepare("UPDATE games SET revealed_words = ? WHERE id = ?");
                    $stmt->execute([json_encode($revealedWords), $gameId]);

                    // Log action
                    $stmt = $pdo->prepare("
                        INSERT INTO game_actions (game_id, user_id, action_type, action_data)
                        VALUES (?, ?, 'reveal', ?)
                    ");
                    $stmt->execute([$gameId, $userId, json_encode([
                        'word_index' => $wordIndex,
                        'word' => $word
                    ])]);

                    $success = 'Word revealed!';
                }
            }
        }

        // Guess title
        if ($action === 'guess') {
            $guess = trim($_POST['guess'] ?? '');

            if ($game['active_player_id'] == $userId) {
                $errors[] = 'Active player cannot guess';
            } elseif (empty($guess)) {
                $errors[] = 'Guess cannot be empty';
            } else {
                // Check if guess is correct
                $isCorrect = strcasecmp($guess, $game['secret_title']) === 0;

                // Log the guess
                $stmt = $pdo->prepare("
                    INSERT INTO game_actions (game_id, user_id, action_type, action_data)
                    VALUES (?, ?, 'guess', ?)
                ");
                $stmt->execute([$gameId, $userId, json_encode([
                    'guess' => $guess,
                    'correct' => $isCorrect
                ])]);

                if ($isCorrect) {
                    // Update score
                    $stmt = $pdo->prepare("UPDATE game_players SET score = score + 1 WHERE game_id = ? AND user_id = ?");
                    $stmt->execute([$gameId, $userId]);

                    // Change active player
                    $stmt = $pdo->prepare("UPDATE games SET active_player_id = ?, secret_title = NULL, revealed_words = NULL WHERE id = ?");
                    $stmt->execute([$userId, $gameId]);

                    $success = 'Correct! You are now the Active Player. Set a new title to start the next round.';
                } else {
                    $errors[] = 'Incorrect guess. Try again!';
                }
            }
        }
    }

    // Refresh game data
    $stmt = $pdo->prepare("SELECT * FROM games WHERE id = ?");
    $stmt->execute([$gameId]);
    $game = $stmt->fetch();
}

// Get recent actions
$stmt = $pdo->prepare("
    SELECT ga.*, u.username
    FROM game_actions ga
    INNER JOIN users u ON ga.user_id = u.id
    WHERE ga.game_id = ?
    ORDER BY ga.created_at DESC
    LIMIT 20
");
$stmt->execute([$gameId]);
$actions = $stmt->fetchAll();

// Get active player info
$activePlayer = null;
if ($game['active_player_id']) {
    $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
    $stmt->execute([$game['active_player_id']]);
    $activePlayer = $stmt->fetch();
}

$isActivePlayer = ($game['active_player_id'] == $userId);

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Game <?php echo sanitizeOutput($gameCode); ?> - Noddy Game</title>
    <link rel="stylesheet" href="/css/style.css">
    <script>
        // Auto-refresh game state every 5 seconds
        setInterval(function() {
            location.reload();
        }, 5000);
    </script>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>Game: <?php echo sanitizeOutput($gameCode); ?></h1>
                <span class="status-badge status-<?php echo $game['status']; ?>">
                    <?php echo sanitizeOutput(ucfirst($game['status'])); ?>
                </span>
            </div>
            <div class="user-info">
                <a href="/lobby.php" class="btn btn-small btn-secondary">Back to Lobby</a>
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

        <div class="game-grid">
            <!-- Players Panel -->
            <div class="card">
                <h2>Players</h2>
                <div class="players-list">
                    <?php foreach ($players as $player): ?>
                        <div class="player-item <?php echo $player['user_id'] == $game['active_player_id'] ? 'active-player' : ''; ?>">
                            <strong><?php echo sanitizeOutput($player['username']); ?></strong>
                            <?php if ($player['user_id'] == $game['active_player_id']): ?>
                                <span class="badge badge-primary">Active Player</span>
                            <?php endif; ?>
                            <span class="score">Score: <?php echo $player['score']; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Main Game Area -->
            <div class="game-main">
                <?php if ($game['status'] === 'waiting'): ?>
                    <div class="card">
                        <h2>Waiting to Start</h2>
                        <p>Share the game code <strong><?php echo sanitizeOutput($gameCode); ?></strong> with your friends!</p>
                        <p>Any player can start the game by setting the first secret title.</p>

                        <form method="POST" action="/game.php?code=<?php echo sanitizeOutput($gameCode); ?>" class="form">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                            <input type="hidden" name="action" value="start_game">

                            <div class="form-group">
                                <label for="secret_title">Enter Your Secret Noddy Title:</label>
                                <input
                                    type="text"
                                    id="secret_title"
                                    name="secret_title"
                                    required
                                    placeholder="e.g., Noddy Goes to School"
                                >
                                <small>2-7 words, must contain "Noddy", no offensive words</small>
                            </div>

                            <button type="submit" class="btn btn-primary btn-large">Start Game</button>
                        </form>
                    </div>

                <?php elseif ($game['status'] === 'active'): ?>
                    <!-- Title Display -->
                    <div class="card title-display">
                        <h2>Secret Title</h2>
                        <?php if ($activePlayer): ?>
                            <p>Active Player: <strong><?php echo sanitizeOutput($activePlayer['username']); ?></strong></p>
                        <?php endif; ?>

                        <?php if ($isActivePlayer): ?>
                            <p class="secret-title-text">Your Secret: <strong><?php echo sanitizeOutput($game['secret_title']); ?></strong></p>
                        <?php else: ?>
                            <div class="title-initials">
                                <?php
                                $secretWords = explode(' ', $game['secret_title']);
                                $revealedWords = json_decode($game['revealed_words'], true);
                                foreach ($secretWords as $index => $word) {
                                    if ($revealedWords[$index] !== null) {
                                        echo '<span class="word revealed">' . sanitizeOutput($revealedWords[$index]) . '</span>';
                                    } else {
                                        echo '<span class="word initial">' . sanitizeOutput(strtoupper(substr($word, 0, 1))) . '</span>';
                                    }
                                }
                                ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Active Player Actions -->
                    <?php if ($isActivePlayer): ?>
                        <div class="card">
                            <h2>Active Player Panel</h2>

                            <!-- Reveal a word -->
                            <form method="POST" action="/game.php?code=<?php echo sanitizeOutput($gameCode); ?>" class="form">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="action" value="reveal_word">

                                <h3>Reveal a Word</h3>
                                <div class="form-group">
                                    <label for="word_index">Word Position:</label>
                                    <select name="word_index" id="word_index" required>
                                        <?php
                                        $secretWords = explode(' ', $game['secret_title']);
                                        foreach ($secretWords as $index => $word) {
                                            echo '<option value="' . $index . '">Word ' . ($index + 1) . '</option>';
                                        }
                                        ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="word">The Word:</label>
                                    <input type="text" name="word" id="word" required placeholder="Enter the word">
                                </div>

                                <button type="submit" class="btn btn-success">Reveal Word</button>
                            </form>

                            <!-- Answer pending questions -->
                            <?php
                            $pendingQuestions = [];
                            foreach ($actions as $act) {
                                if ($act['action_type'] === 'ask') {
                                    $data = json_decode($act['action_data'], true);
                                    if (!isset($data['answer'])) {
                                        $pendingQuestions[] = ['action' => $act, 'data' => $data];
                                    }
                                }
                            }
                            ?>

                            <?php if (!empty($pendingQuestions)): ?>
                                <div class="pending-questions">
                                    <h3>Answer Questions</h3>
                                    <?php foreach ($pendingQuestions as $pq): ?>
                                        <div class="question-item">
                                            <p><strong><?php echo sanitizeOutput($pq['action']['username']); ?></strong> asks about word #<?php echo ($pq['data']['word_index'] + 1); ?>:</p>
                                            <p class="question-text"><?php echo sanitizeOutput($pq['data']['question']); ?></p>

                                            <form method="POST" action="/game.php?code=<?php echo sanitizeOutput($gameCode); ?>" style="display: inline;">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                <input type="hidden" name="action" value="answer">
                                                <input type="hidden" name="action_id" value="<?php echo $pq['action']['id']; ?>">
                                                <input type="hidden" name="answer" value="yes">
                                                <button type="submit" class="btn btn-small btn-success">Yes</button>
                                            </form>

                                            <form method="POST" action="/game.php?code=<?php echo sanitizeOutput($gameCode); ?>" style="display: inline;">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                <input type="hidden" name="action" value="answer">
                                                <input type="hidden" name="action_id" value="<?php echo $pq['action']['id']; ?>">
                                                <input type="hidden" name="answer" value="no">
                                                <button type="submit" class="btn btn-small btn-danger">No</button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                    <?php else: ?>
                        <!-- Guesser Actions -->
                        <div class="card">
                            <h2>Your Turn</h2>

                            <!-- Ask a question -->
                            <form method="POST" action="/game.php?code=<?php echo sanitizeOutput($gameCode); ?>" class="form">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="action" value="ask">

                                <h3>Ask a Question</h3>
                                <div class="form-group">
                                    <label for="word_index_ask">About Word:</label>
                                    <select name="word_index" id="word_index_ask" required>
                                        <?php
                                        $secretWords = explode(' ', $game['secret_title']);
                                        foreach ($secretWords as $index => $word) {
                                            echo '<option value="' . $index . '">Word ' . ($index + 1) . '</option>';
                                        }
                                        ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="question">Your Question (Yes/No):</label>
                                    <input type="text" name="question" id="question" required placeholder="e.g., Is it a place?">
                                </div>

                                <button type="submit" class="btn btn-primary">Ask Question</button>
                            </form>

                            <!-- Guess the title -->
                            <form method="POST" action="/game.php?code=<?php echo sanitizeOutput($gameCode); ?>" class="form">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="action" value="guess">

                                <h3>Guess the Title</h3>
                                <div class="form-group">
                                    <label for="guess">Your Guess:</label>
                                    <input type="text" name="guess" id="guess" required placeholder="Enter the complete title">
                                </div>

                                <button type="submit" class="btn btn-success btn-large">Submit Guess</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <!-- If not active player, allow setting new title -->
                    <?php if ($isActivePlayer && $game['secret_title'] === null): ?>
                        <div class="card">
                            <h2>You Won! Set the Next Title</h2>
                            <form method="POST" action="/game.php?code=<?php echo sanitizeOutput($gameCode); ?>" class="form">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="action" value="start_game">

                                <div class="form-group">
                                    <label for="secret_title">Enter Your Secret Noddy Title:</label>
                                    <input
                                        type="text"
                                        id="secret_title"
                                        name="secret_title"
                                        required
                                        placeholder="e.g., Noddy Goes to School"
                                    >
                                    <small>2-7 words, must contain "Noddy", no offensive words</small>
                                </div>

                                <button type="submit" class="btn btn-primary btn-large">Start New Round</button>
                            </form>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
        </div>

        <!-- Activity Log -->
        <div class="card">
            <h2>Activity Log</h2>
            <div class="activity-log">
                <?php if (empty($actions)): ?>
                    <p class="text-muted">No activity yet...</p>
                <?php else: ?>
                    <?php foreach ($actions as $act): ?>
                        <?php
                        $data = json_decode($act['action_data'], true);
                        $time = date('H:i:s', strtotime($act['created_at']));
                        ?>

                        <?php if ($act['action_type'] === 'new_round'): ?>
                            <div class="log-item log-new-round">
                                <span class="time"><?php echo $time; ?></span>
                                <strong><?php echo sanitizeOutput($act['username']); ?></strong> started a new round with a <?php echo $data['title_length']; ?>-word title
                            </div>

                        <?php elseif ($act['action_type'] === 'ask'): ?>
                            <div class="log-item log-ask">
                                <span class="time"><?php echo $time; ?></span>
                                <strong><?php echo sanitizeOutput($act['username']); ?></strong> asked about word #<?php echo ($data['word_index'] + 1); ?>:
                                "<?php echo sanitizeOutput($data['question']); ?>"
                                <?php if (isset($data['answer'])): ?>
                                    <span class="answer answer-<?php echo $data['answer']; ?>">
                                        → <?php echo strtoupper($data['answer']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                        <?php elseif ($act['action_type'] === 'reveal'): ?>
                            <div class="log-item log-reveal">
                                <span class="time"><?php echo $time; ?></span>
                                <strong><?php echo sanitizeOutput($act['username']); ?></strong> revealed word #<?php echo ($data['word_index'] + 1); ?>:
                                <strong><?php echo sanitizeOutput($data['word']); ?></strong>
                            </div>

                        <?php elseif ($act['action_type'] === 'guess'): ?>
                            <div class="log-item log-guess <?php echo $data['correct'] ? 'log-correct' : 'log-incorrect'; ?>">
                                <span class="time"><?php echo $time; ?></span>
                                <strong><?php echo sanitizeOutput($act['username']); ?></strong> guessed:
                                "<?php echo sanitizeOutput($data['guess']); ?>"
                                <?php if ($data['correct']): ?>
                                    <span class="correct-badge">CORRECT!</span>
                                <?php else: ?>
                                    <span class="incorrect-badge">Incorrect</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
