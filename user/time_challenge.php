<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

const QUESTION_TIME_LIMIT = 15; // Seconds per question
const TIME_GRACE_SECONDS = 1;   // Small grace period for form submission latency

$pageTitle = "Time Challenge - Quizora";
$userId = (int) $_SESSION['user_id'];
$error = "";

// Validate optional category_id query parameter against the database
$hasCategoryParam = isset($_GET['category_id']);
$requestedCategoryId = 0;
$requestedCategoryName = 'All Categories';

if ($hasCategoryParam && (int) $_GET['category_id'] > 0) {
    $candidateId = (int) $_GET['category_id'];
    try {
        $catStmt = $pdo->prepare("SELECT id, name FROM categories WHERE id = :id LIMIT 1");
        $catStmt->execute([':id' => $candidateId]);
        $catRow = $catStmt->fetch();
        if ($catRow) {
            $requestedCategoryId = (int) $catRow['id'];
            $requestedCategoryName = $catRow['name'];
        }
    } catch (PDOException $e) {
        error_log("Quizora time challenge category lookup failed: " . $e->getMessage());
    }
}

$allowedDifficulties = ['easy', 'medium', 'hard'];
$hasDifficultyParam = isset($_GET['difficulty']);
$rawDifficulty = strtolower(trim($_GET['difficulty'] ?? ''));
$requestedDifficulty = in_array($rawDifficulty, $allowedDifficulties, true) ? $rawDifficulty : '';

$restartParams = [];
if ($requestedCategoryId > 0) {
    $restartParams['category_id'] = $requestedCategoryId;
}
if ($requestedDifficulty !== '') {
    $restartParams['difficulty'] = $requestedDifficulty;
}
$restartQuery = !empty($restartParams) ? '?' . http_build_query($restartParams) : '';

// Allow restarting the game session (preserving selected filters)
if (isset($_GET['restart'])) {
    unset($_SESSION['time_challenge_game']);
    redirect('time_challenge.php' . $restartQuery);
}

/**
 * Finalize a completed Time Challenge game session in the database.
 */
function completeTimeChallengeSession(PDO $pdo, array &$game, int $userId, int $totalQuestions)
{
    if (empty($game['session_id']) || !empty($game['completed'])) {
        return;
    }

    $pdo->beginTransaction();

    $sumStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(points_earned), 0) AS total_score
         FROM session_answers
         WHERE session_id = :session_id"
    );
    $sumStmt->execute([':session_id' => (int) $game['session_id']]);
    $finalScore = (int) $sumStmt->fetchColumn();

    $updateStmt = $pdo->prepare(
        "UPDATE game_sessions
         SET score = :score,
             total_questions = :total_questions,
             completed_at = NOW()
         WHERE id = :session_id
           AND user_id = :user_id
           AND completed_at IS NULL"
    );
    $updateStmt->execute([
        ':score' => $finalScore,
        ':total_questions' => $totalQuestions,
        ':session_id' => (int) $game['session_id'],
        ':user_id' => $userId,
    ]);

    $pdo->commit();

    $game['score'] = $finalScore;
    $game['completed'] = true;
}

/**
 * Record one answer (or unanswered timeout) once per (session_id, question_id).
 */
function saveTimeChallengeAnswer(PDO $pdo, int $sessionId, int $questionId, ?int $selectedOptionId, int $isCorrect, int $pointsEarned): bool
{
    if ($sessionId <= 0) {
        return false;
    }

    $pdo->beginTransaction();

    $dupStmt = $pdo->prepare(
        "SELECT id
         FROM session_answers
         WHERE session_id = :session_id
           AND question_id = :question_id
         LIMIT 1"
    );
    $dupStmt->execute([
        ':session_id' => $sessionId,
        ':question_id' => $questionId,
    ]);
    $alreadySaved = (bool) $dupStmt->fetch();

    if (!$alreadySaved) {
        $insertStmt = $pdo->prepare(
            "INSERT INTO session_answers (session_id, question_id, selected_option_id, is_correct, points_earned)
             VALUES (:session_id, :question_id, :selected_option_id, :is_correct, :points_earned)"
        );
        $insertStmt->execute([
            ':session_id' => $sessionId,
            ':question_id' => $questionId,
            ':selected_option_id' => $selectedOptionId,
            ':is_correct' => $isCorrect,
            ':points_earned' => $pointsEarned,
        ]);
    }

    $pdo->commit();
    return !$alreadySaved;
}

// Start a new Time Challenge session if none exists or if category/difficulty changed
$categoryChanged = ($hasCategoryParam && isset($_SESSION['time_challenge_game']['category_id'])
    && (int) $_SESSION['time_challenge_game']['category_id'] !== $requestedCategoryId);
$difficultyChanged = ($hasDifficultyParam && isset($_SESSION['time_challenge_game']['difficulty'])
    && (string) $_SESSION['time_challenge_game']['difficulty'] !== $requestedDifficulty);

if (!isset($_SESSION['time_challenge_game']) || $categoryChanged || $difficultyChanged) {
    try {
        $sql = "SELECT id
                FROM questions
                WHERE is_active = :is_active
                  AND question_type = :question_type";
        $params = [
            ':is_active' => 1,
            ':question_type' => 'multiple_choice',
        ];

        if ($requestedCategoryId > 0) {
            $sql .= " AND category_id = :category_id";
            $params[':category_id'] = $requestedCategoryId;
        }

        if ($requestedDifficulty !== '') {
            $sql .= " AND difficulty = :difficulty";
            $params[':difficulty'] = $requestedDifficulty;
        }

        $sql .= " ORDER BY id ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $questionIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        shuffle($questionIds);

        $dbSessionId = null;

        if (!empty($questionIds)) {
            $sessionStmt = $pdo->prepare(
                "INSERT INTO game_sessions (user_id, game_mode, score, total_questions, started_at)
                 VALUES (:user_id, :game_mode, 0, :total_questions, NOW())"
            );
            $sessionStmt->execute([
                ':user_id' => $userId,
                ':game_mode' => 'time_challenge',
                ':total_questions' => count($questionIds),
            ]);
            $dbSessionId = (int) $pdo->lastInsertId();
        }

        $_SESSION['time_challenge_game'] = [
            'session_id' => $dbSessionId,
            'category_id' => $requestedCategoryId,
            'category_name' => $requestedCategoryName,
            'difficulty' => $requestedDifficulty,
            'question_ids' => $questionIds,
            'current_index' => 0,
            'score' => 0,
            'completed' => false,
            'question_started_at' => time(),
            'last_status' => '',
            'last_feedback' => '',
        ];
    } catch (PDOException $e) {
        error_log("Quizora time challenge init failed: " . $e->getMessage());
        $error = "Unable to load quiz questions right now. Please try again later.";
        $_SESSION['time_challenge_game'] = [
            'session_id' => null,
            'category_id' => $requestedCategoryId,
            'category_name' => $requestedCategoryName,
            'difficulty' => $requestedDifficulty,
            'question_ids' => [],
            'current_index' => 0,
            'score' => 0,
            'completed' => false,
            'question_started_at' => time(),
            'last_status' => '',
            'last_feedback' => '',
        ];
    }
}

$game =& $_SESSION['time_challenge_game'];
$activeCategoryId = (int) ($game['category_id'] ?? 0);
$activeCategoryName = (string) ($game['category_name'] ?? 'All Categories');
$activeDifficulty = (string) ($game['difficulty'] ?? '');
$activeDifficultyLabel = ($activeDifficulty !== '') ? ucfirst($activeDifficulty) : 'All Difficulties';
$restartLinkParams = ['restart' => 1];
if ($activeCategoryId > 0) {
    $restartLinkParams['category_id'] = $activeCategoryId;
}
if ($activeDifficulty !== '') {
    $restartLinkParams['difficulty'] = $activeDifficulty;
}
$restartHref = 'time_challenge.php?' . http_build_query($restartLinkParams);
$totalQuestions = count($game['question_ids']);
$isFinished = ($totalQuestions > 0 && $game['current_index'] >= $totalQuestions);

// Handle answer submission or timeout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isFinished) {
    $action = $_POST['action'] ?? 'submit_answer';
    $currentQuestionId = $game['question_ids'][$game['current_index']];
    $dbSessionId = (int) ($game['session_id'] ?? 0);
    $elapsed = time() - (int) $game['question_started_at'];
    $timedOut = ($action === 'timeout' || $elapsed > (QUESTION_TIME_LIMIT + TIME_GRACE_SECONDS));

    try {
        if ($timedOut) {
            // Save as unanswered (no points) and advance
            saveTimeChallengeAnswer($pdo, $dbSessionId, $currentQuestionId, null, 0, 0);
            $game['last_status'] = 'timeout';
            $game['last_feedback'] = "Time's up! That question was counted as unanswered.";
            $game['current_index']++;
            $game['question_started_at'] = time();

            if ($game['current_index'] >= $totalQuestions) {
                completeTimeChallengeSession($pdo, $game, $userId, $totalQuestions);
            }

            redirect('time_challenge.php');
        } else {
            $selectedOptionId = isset($_POST['selected_option_id']) ? (int) $_POST['selected_option_id'] : 0;

            if ($selectedOptionId <= 0) {
                $error = "Please select an answer before submitting.";
            } else {
                // Verify option belongs to this question and fetch is_correct from DB
                $checkStmt = $pdo->prepare(
                    "SELECT id, is_correct
                     FROM question_options
                     WHERE id = :option_id
                       AND question_id = :question_id
                     LIMIT 1"
                );
                $checkStmt->execute([
                    ':option_id' => $selectedOptionId,
                    ':question_id' => $currentQuestionId,
                ]);
                $selectedOption = $checkStmt->fetch();

                if (!$selectedOption) {
                    $error = "Invalid answer selection. Please choose one of the available options.";
                } else {
                    $isCorrect = ((int) $selectedOption['is_correct'] === 1) ? 1 : 0;
                    $pointsEarned = $isCorrect ? 10 : 0;

                    $wasInserted = saveTimeChallengeAnswer(
                        $pdo,
                        $dbSessionId,
                        $currentQuestionId,
                        $selectedOptionId,
                        $isCorrect,
                        $pointsEarned
                    );

                    if ($wasInserted) {
                        $game['score'] += $pointsEarned;
                    }

                    $game['last_status'] = $isCorrect ? 'correct' : 'incorrect';
                    $game['last_feedback'] = $isCorrect
                        ? "Correct! +10 points."
                        : "Incorrect! Keep going!";

                    $game['current_index']++;
                    $game['question_started_at'] = time();

                    if ($game['current_index'] >= $totalQuestions) {
                        completeTimeChallengeSession($pdo, $game, $userId, $totalQuestions);
                    }

                    redirect('time_challenge.php');
                }
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Quizora time challenge submit failed: " . $e->getMessage());
        $error = "Something went wrong while saving your answer. Please try again.";
    }
}

$score = (int) $game['score'];
$currentIndex = (int) $game['current_index'];
$displayQuestionNumber = min($currentIndex + 1, $totalQuestions);
$progressPercent = $totalQuestions > 0 ? round(($currentIndex / $totalQuestions) * 100) : 0;
$lastStatus = (string) ($game['last_status'] ?? '');
$lastFeedback = (string) ($game['last_feedback'] ?? '');
$game['last_status'] = '';
$game['last_feedback'] = '';

// Calculate remaining time based on server timestamp
$elapsedNow = time() - (int) ($game['question_started_at'] ?? time());
$remainingSeconds = max(0, QUESTION_TIME_LIMIT - $elapsedNow);

// Load current question and up to four options
$question = null;
$options = [];

if ($totalQuestions > 0 && !$isFinished) {
    $currentQuestionId = $game['question_ids'][$currentIndex];

    try {
        $qStmt = $pdo->prepare(
            "SELECT id, question_text, difficulty, image_path
             FROM questions
             WHERE id = :id
               AND is_active = :is_active
             LIMIT 1"
        );
        $qStmt->execute([
            ':id' => $currentQuestionId,
            ':is_active' => 1,
        ]);
        $question = $qStmt->fetch();

        if ($question) {
            $optStmt = $pdo->prepare(
                "SELECT id, option_text
                 FROM question_options
                 WHERE question_id = :question_id
                 ORDER BY id ASC
                 LIMIT 4"
            );
            $optStmt->execute([':question_id' => $question['id']]);
            $options = $optStmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Quizora time challenge question load failed: " . $e->getMessage());
        $error = "Unable to load this question right now. Please try again later.";
    }
}

$optionLetters = ['A', 'B', 'C', 'D'];
$maxScore = $totalQuestions * 10;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($pageTitle); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/game.css">
    <style>
        .timer-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.35rem 0.9rem;
            border-radius: 999px;
            font-size: 0.92rem;
            font-weight: 800;
            background: rgba(6, 182, 212, 0.16);
            border: 1px solid rgba(6, 182, 212, 0.45);
            color: #67e8f9;
            min-width: 82px;
            justify-content: center;
        }

        .timer-pill.warning {
            background: rgba(245, 158, 11, 0.18);
            border-color: rgba(245, 158, 11, 0.5);
            color: #fcd34d;
        }

        .timer-pill.danger {
            background: rgba(239, 68, 68, 0.22);
            border-color: rgba(239, 68, 68, 0.6);
            color: #fca5a5;
            box-shadow: 0 0 14px rgba(239, 68, 68, 0.35);
            animation: timerPulse 0.9s ease-in-out infinite;
        }

        @keyframes timerPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .timer-track {
            width: 100%;
            height: 6px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
            overflow: hidden;
            margin-bottom: 1.25rem;
        }

        .timer-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #06b6d4, #22d3ee);
            transition: width 0.9s linear, background 0.3s ease;
        }

        .timer-fill.warning {
            background: linear-gradient(90deg, #f59e0b, #fbbf24);
        }

        .timer-fill.danger {
            background: linear-gradient(90deg, #ef4444, #f87171);
        }

        .game-alert-success {
            padding: 0.85rem 1rem;
            border-radius: var(--radius-md);
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
            font-size: 0.92rem;
            margin-bottom: 1.15rem;
        }

        .game-alert-timeout {
            padding: 0.85rem 1rem;
            border-radius: var(--radius-md);
            background: rgba(245, 158, 11, 0.14);
            border: 1px solid rgba(245, 158, 11, 0.45);
            color: #fcd34d;
            font-size: 0.92rem;
            margin-bottom: 1.15rem;
        }
    </style>
</head>
<body>
    <div class="dashboard-layout">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <a href="dashboard.php" class="logo">
                    <span class="logo-icon">Q</span>
                    <span class="logo-text">Quiz<span>ora</span></span>
                </a>
                <button class="sidebar-close" id="sidebarClose" aria-label="Close sidebar">&times;</button>
            </div>

            <nav class="sidebar-nav" aria-label="Dashboard navigation">
                <a href="dashboard.php" class="sidebar-link">
                    <span class="sidebar-icon">🏠</span>
                    <span>Dashboard</span>
                </a>
                <a href="play.php" class="sidebar-link active">
                    <span class="sidebar-icon">🎮</span>
                    <span>Play Games</span>
                </a>
                <a href="history.php" class="sidebar-link">
                    <span class="sidebar-icon">🕒</span>
                    <span>Game History</span>
                </a>
                <a href="leaderboard.php" class="sidebar-link">
                    <span class="sidebar-icon">🏆</span>
                    <span>Leaderboard</span>
                </a>
                <a href="profile.php" class="sidebar-link">
                    <span class="sidebar-icon">👤</span>
                    <span>My Profile</span>
                </a>
                <a href="../auth/logout.php" class="sidebar-link logout">
                    <span class="sidebar-icon">🚪</span>
                    <span>Logout</span>
                </a>
            </nav>
        </aside>

        <div class="dashboard-main">
            <header class="dashboard-topbar">
                <a href="dashboard.php" class="logo">
                    <span class="logo-icon">Q</span>
                    <span class="logo-text">Quiz<span>ora</span></span>
                </a>
                <button class="menu-toggle" id="sidebarToggle" aria-label="Open menu" style="display: inline-flex;">&#9776;</button>
            </header>

            <main class="dashboard-content">
                <div class="game-container">
                    <div class="game-status-bar">
                        <div class="game-meta">
                            <span class="mode-pill">⏱️ Time Challenge</span>
                            <span class="category-pill"><?php echo escape($activeCategoryName); ?></span>
                            <?php if ($activeDifficulty !== ''): ?>
                                <span class="difficulty-badge difficulty-<?php echo escape($activeDifficulty); ?>"><?php echo escape($activeDifficultyLabel); ?></span>
                            <?php endif; ?>
                            <?php if ($totalQuestions > 0 && !$isFinished): ?>
                                <span class="timer-pill" id="timerDisplay" aria-live="polite">
                                    <?php echo $remainingSeconds; ?>s
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="game-stats">
                            <?php if ($totalQuestions > 0 && !$isFinished): ?>
                                <span class="game-stat-item">
                                    Question <strong><?php echo $displayQuestionNumber; ?></strong> of <strong><?php echo $totalQuestions; ?></strong>
                                </span>
                            <?php endif; ?>
                            <span class="game-stat-item">
                                Score: <strong class="score-value"><?php echo $score; ?></strong>
                            </span>
                        </div>
                    </div>

                    <?php if ($totalQuestions > 0 && !$isFinished): ?>
                        <div class="progress-track" aria-label="Quiz progress">
                            <div class="progress-fill" style="width: <?php echo $progressPercent; ?>%;"></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($lastFeedback !== ''): ?>
                        <?php
                        $feedbackClass = 'game-alert';
                        if ($lastStatus === 'correct') {
                            $feedbackClass = 'game-alert-success';
                        } elseif ($lastStatus === 'timeout') {
                            $feedbackClass = 'game-alert-timeout';
                        }
                        ?>
                        <div class="<?php echo $feedbackClass; ?>" role="status">
                            <?php echo escape($lastFeedback); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($totalQuestions === 0): ?>
                        <section class="question-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">📭</div>
                                <h3>No questions available right now</h3>
                                <p>There are no active multiple-choice questions in the database yet.</p>
                                <div class="summary-actions">
                                    <a href="play.php" class="btn btn-primary">Back to Play Games</a>
                                    <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                                </div>
                            </div>
                        </section>

                    <?php elseif ($isFinished): ?>
                        <section class="question-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">🏁</div>
                                <h3>Time Challenge Complete!</h3>
                                <p class="summary-score"><?php echo $score; ?> / <?php echo $maxScore; ?></p>
                                <p>You finished all <?php echo $totalQuestions; ?> question<?php echo $totalQuestions === 1 ? '' : 's'; ?>. Your results have been saved to your game history.</p>
                                <div class="summary-actions">
                                    <a href="<?php echo escape($restartHref); ?>" class="btn btn-primary">Play Again</a>
                                    <a href="history.php" class="btn btn-outline">View History</a>
                                    <a href="play.php" class="btn btn-outline">Choose Another Mode</a>
                                </div>
                            </div>
                        </section>

                    <?php elseif (!$question): ?>
                        <section class="question-card">
                            <div class="game-alert" role="alert">
                                <?php echo escape($error !== '' ? $error : 'This question is no longer available.'); ?>
                            </div>
                            <div class="game-actions">
                                <a href="time_challenge.php?restart=1" class="btn btn-primary">Restart Challenge</a>
                            </div>
                        </section>

                    <?php else: ?>
                        <section class="question-card">
                            <div class="timer-track" aria-label="Time remaining">
                                <div
                                    class="timer-fill"
                                    id="timerBar"
                                    style="width: <?php echo round(($remainingSeconds / QUESTION_TIME_LIMIT) * 100); ?>%;"
                                ></div>
                            </div>

                            <div class="question-header">
                                <span class="game-stat-item">Question <?php echo $displayQuestionNumber; ?> of <?php echo $totalQuestions; ?></span>
                                <?php
                                $difficulty = strtolower($question['difficulty'] ?? 'medium');
                                $difficultyClass = in_array($difficulty, ['easy', 'medium', 'hard'], true)
                                    ? 'difficulty-' . $difficulty
                                    : 'difficulty-medium';
                                ?>
                                <span class="difficulty-badge <?php echo escape($difficultyClass); ?>">
                                    <?php echo escape(ucfirst($difficulty)); ?>
                                </span>
                            </div>

                            <h1 class="question-text"><?php echo escape($question['question_text']); ?></h1>

                            <?php if (!empty($question['image_path'])): ?>
                                <div class="question-image">
                                    <img src="../<?php echo escape(ltrim($question['image_path'], '/')); ?>" alt="Question illustration">
                                </div>
                            <?php endif; ?>

                            <?php if ($error !== ''): ?>
                                <div class="game-alert" role="alert">
                                    <?php echo escape($error); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (empty($options)): ?>
                                <div class="game-alert" role="alert">
                                    No answer choices were found for this question.
                                </div>
                            <?php else: ?>
                                <form action="" method="POST" id="timeChallengeForm">
                                    <input type="hidden" name="action" id="formAction" value="submit_answer">

                                    <div class="options-list">
                                        <?php foreach ($options as $index => $option): ?>
                                            <?php
                                            $optionId = (int) $option['id'];
                                            $inputId = 'option_' . $optionId;
                                            $letter = $optionLetters[$index] ?? (string) ($index + 1);
                                            ?>
                                            <div>
                                                <input
                                                    type="radio"
                                                    id="<?php echo escape($inputId); ?>"
                                                    name="selected_option_id"
                                                    value="<?php echo $optionId; ?>"
                                                    class="option-input"
                                                    required
                                                >
                                                <label for="<?php echo escape($inputId); ?>" class="option-label">
                                                    <span class="option-letter"><?php echo escape($letter); ?></span>
                                                    <span class="option-text"><?php echo escape($option['option_text']); ?></span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="game-actions">
                                        <a href="<?php echo escape($restartHref); ?>" class="btn btn-outline">Restart Challenge</a>
                                        <button type="submit" class="btn btn-primary" id="submitBtn">
                                            Submit Answer
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </section>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <script>
        const sidebar = document.getElementById("sidebar");
        const sidebarToggle = document.getElementById("sidebarToggle");
        const sidebarClose = document.getElementById("sidebarClose");
        const sidebarOverlay = document.getElementById("sidebarOverlay");

        function openSidebar() {
            sidebar.classList.add("open");
            sidebarOverlay.classList.add("open");
        }

        function closeSidebar() {
            sidebar.classList.remove("open");
            sidebarOverlay.classList.remove("open");
        }

        if (sidebarToggle) sidebarToggle.addEventListener("click", openSidebar);
        if (sidebarClose) sidebarClose.addEventListener("click", closeSidebar);
        if (sidebarOverlay) sidebarOverlay.addEventListener("click", closeSidebar);

        <?php if ($totalQuestions > 0 && !$isFinished && $question && !empty($options)): ?>
        // Countdown timer synced with server remaining seconds
        const totalLimit = <?php echo (int) QUESTION_TIME_LIMIT; ?>;
        let timeLeft = <?php echo (int) $remainingSeconds; ?>;
        let submitted = false;

        const timerDisplay = document.getElementById("timerDisplay");
        const timerBar = document.getElementById("timerBar");
        const form = document.getElementById("timeChallengeForm");
        const formAction = document.getElementById("formAction");
        const submitBtn = document.getElementById("submitBtn");

        function updateTimerUI() {
            timerDisplay.textContent = timeLeft + "s";
            const percent = Math.max(0, (timeLeft / totalLimit) * 100);
            timerBar.style.width = percent + "%";

            timerDisplay.classList.remove("warning", "danger");
            timerBar.classList.remove("warning", "danger");

            if (timeLeft <= 5) {
                timerDisplay.classList.add("danger");
                timerBar.classList.add("danger");
            } else if (timeLeft <= 10) {
                timerDisplay.classList.add("warning");
                timerBar.classList.add("warning");
            }
        }

        function submitTimeout() {
            if (submitted) return;
            submitted = true;
            formAction.value = "timeout";
            form.noValidate = true;
            if (submitBtn) submitBtn.disabled = true;
            form.submit();
        }

        form.addEventListener("submit", () => {
            submitted = true;
        });

        updateTimerUI();

        if (timeLeft <= 0) {
            submitTimeout();
        } else {
            const countdown = setInterval(() => {
                timeLeft--;
                if (timeLeft <= 0) {
                    timeLeft = 0;
                    updateTimerUI();
                    clearInterval(countdown);
                    submitTimeout();
                } else {
                    updateTimerUI();
                }
            }, 1000);
        }
        <?php endif; ?>
    </script>
</body>
</html>
