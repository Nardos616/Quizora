<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

const STARTING_LIVES = 3;

$pageTitle = "Survival Mode - Quizora";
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
        error_log("Quizora survival category lookup failed: " . $e->getMessage());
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
    unset($_SESSION['survival_game']);
    redirect('survival.php' . $restartQuery);
}

/**
 * Mark a Survival Mode session as completed in the database.
 */
function completeSurvivalSession(PDO $pdo, array &$game, int $userId, int $totalQuestions)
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

// Start a new Survival Mode session if none exists or if category/difficulty changed
$categoryChanged = ($hasCategoryParam && isset($_SESSION['survival_game']['category_id'])
    && (int) $_SESSION['survival_game']['category_id'] !== $requestedCategoryId);
$difficultyChanged = ($hasDifficultyParam && isset($_SESSION['survival_game']['difficulty'])
    && (string) $_SESSION['survival_game']['difficulty'] !== $requestedDifficulty);

if (!isset($_SESSION['survival_game']) || $categoryChanged || $difficultyChanged) {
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
                ':game_mode' => 'survival',
                ':total_questions' => count($questionIds),
            ]);
            $dbSessionId = (int) $pdo->lastInsertId();
        }

        $_SESSION['survival_game'] = [
            'session_id' => $dbSessionId,
            'category_id' => $requestedCategoryId,
            'category_name' => $requestedCategoryName,
            'difficulty' => $requestedDifficulty,
            'question_ids' => $questionIds,
            'current_index' => 0,
            'score' => 0,
            'lives' => STARTING_LIVES,
            'answered' => false,
            'completed' => false,
            'end_reason' => '',
            'last_is_correct' => null,
            'last_feedback' => '',
            'last_selected_option_id' => 0,
        ];
    } catch (PDOException $e) {
        error_log("Quizora survival mode init failed: " . $e->getMessage());
        $error = "Unable to load quiz questions right now. Please try again later.";
        $_SESSION['survival_game'] = [
            'session_id' => null,
            'category_id' => $requestedCategoryId,
            'category_name' => $requestedCategoryName,
            'difficulty' => $requestedDifficulty,
            'question_ids' => [],
            'current_index' => 0,
            'score' => 0,
            'lives' => STARTING_LIVES,
            'answered' => false,
            'completed' => false,
            'end_reason' => '',
            'last_is_correct' => null,
            'last_feedback' => '',
            'last_selected_option_id' => 0,
        ];
    }
}

$game =& $_SESSION['survival_game'];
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
$restartHref = 'survival.php?' . http_build_query($restartLinkParams);
$totalQuestions = count($game['question_ids']);
$isFinished = ($totalQuestions > 0 && !empty($game['completed']));

// Handle answer submission and advancing to the next question
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isFinished && $totalQuestions > 0) {
    $action = $_POST['action'] ?? 'submit_answer';

    if ($action === 'next_question') {
        if ($game['answered']) {
            $game['current_index']++;
            $game['answered'] = false;
            $game['last_is_correct'] = null;
            $game['last_feedback'] = '';
            $game['last_selected_option_id'] = 0;

            // End game if out of lives or out of questions
            if ((int) $game['lives'] <= 0 || $game['current_index'] >= $totalQuestions) {
                $game['end_reason'] = ((int) $game['lives'] <= 0) ? 'no_lives' : 'cleared';
                try {
                    completeSurvivalSession($pdo, $game, $userId, $totalQuestions);
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log("Quizora survival completion failed: " . $e->getMessage());
                    $error = "Unable to save your final game results. Please try again.";
                }
            }
        }

        if ($error === '') {
            redirect('survival.php');
        }
    }

    if ($action === 'submit_answer' && !$game['answered']) {
        $selectedOptionId = isset($_POST['selected_option_id']) ? (int) $_POST['selected_option_id'] : 0;
        $currentQuestionId = $game['question_ids'][$game['current_index']];
        $dbSessionId = (int) ($game['session_id'] ?? 0);

        if ($selectedOptionId <= 0) {
            $error = "Please select an answer before submitting.";
        } else {
            try {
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
                    $answerIsCorrect = ((int) $selectedOption['is_correct'] === 1) ? 1 : 0;
                    $pointsEarned = $answerIsCorrect ? 10 : 0;

                    $pdo->beginTransaction();

                    // Prevent duplicate answer records for the same session and question
                    $dupStmt = $pdo->prepare(
                        "SELECT id
                         FROM session_answers
                         WHERE session_id = :session_id
                           AND question_id = :question_id
                         LIMIT 1"
                    );
                    $dupStmt->execute([
                        ':session_id' => $dbSessionId,
                        ':question_id' => $currentQuestionId,
                    ]);
                    $alreadySaved = (bool) $dupStmt->fetch();

                    if (!$alreadySaved && $dbSessionId > 0) {
                        $insertStmt = $pdo->prepare(
                            "INSERT INTO session_answers (session_id, question_id, selected_option_id, is_correct, points_earned)
                             VALUES (:session_id, :question_id, :selected_option_id, :is_correct, :points_earned)"
                        );
                        $insertStmt->execute([
                            ':session_id' => $dbSessionId,
                            ':question_id' => $currentQuestionId,
                            ':selected_option_id' => $selectedOptionId,
                            ':is_correct' => $answerIsCorrect,
                            ':points_earned' => $pointsEarned,
                        ]);
                    }

                    $pdo->commit();

                    $game['answered'] = true;
                    $game['last_selected_option_id'] = $selectedOptionId;

                    if (!$alreadySaved) {
                        if ($answerIsCorrect === 1) {
                            $game['score'] += $pointsEarned;
                        } else {
                            $game['lives'] = max(0, (int) $game['lives'] - 1);
                        }
                    }

                    if ($answerIsCorrect === 1) {
                        $game['last_is_correct'] = true;
                        $game['last_feedback'] = "Correct! You earned 10 points.";
                    } else {
                        $game['last_is_correct'] = false;
                        $game['last_feedback'] = ((int) $game['lives'] === 0)
                            ? "Incorrect! You lost your last life."
                            : "Incorrect! You lost 1 life.";
                    }

                    redirect('survival.php');
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Quizora survival answer save failed: " . $e->getMessage());
                $error = "Something went wrong while checking your answer. Please try again.";
            }
        }
    }
}

$score = (int) $game['score'];
$lives = (int) $game['lives'];
$currentIndex = (int) $game['current_index'];
$answered = (bool) $game['answered'];
$isCorrect = $game['last_is_correct'];
$feedback = (string) $game['last_feedback'];
$selectedOptionId = (int) $game['last_selected_option_id'];
$isFinished = ($totalQuestions > 0 && !empty($game['completed']));
$isLastStep = ($totalQuestions > 0 && ($lives <= 0 || ($currentIndex + 1) >= $totalQuestions));
$displayQuestionNumber = min($currentIndex + 1, $totalQuestions);
$progressPercent = $totalQuestions > 0 ? round(($currentIndex / $totalQuestions) * 100) : 0;

// Load current question and up to four options
$question = null;
$options = [];

if ($totalQuestions > 0 && !$isFinished && $currentIndex < $totalQuestions) {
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
        error_log("Quizora survival question load failed: " . $e->getMessage());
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
        .lives-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.32rem 0.85rem;
            border-radius: 999px;
            background: rgba(236, 72, 153, 0.14);
            border: 1px solid rgba(236, 72, 153, 0.42);
            font-size: 0.92rem;
            letter-spacing: 2px;
        }

        .survival-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.32rem 0.85rem;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 700;
            background: rgba(236, 72, 153, 0.18);
            border: 1px solid rgba(236, 72, 153, 0.45);
            color: #f9a8d4;
        }

        .game-alert-success {
            padding: 0.85rem 1rem;
            border-radius: var(--radius-md);
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
            font-size: 0.92rem;
            margin-bottom: 1.25rem;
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
                            <span class="survival-pill">🔥 Survival Mode</span>
                            <span class="category-pill"><?php echo escape($activeCategoryName); ?></span>
                            <?php if ($activeDifficulty !== ''): ?>
                                <span class="difficulty-badge difficulty-<?php echo escape($activeDifficulty); ?>"><?php echo escape($activeDifficultyLabel); ?></span>
                            <?php endif; ?>
                            <span class="lives-pill" aria-label="<?php echo $lives; ?> lives remaining">
                                <?php
                                for ($i = 0; $i < STARTING_LIVES; $i++) {
                                    echo ($i < $lives) ? '❤️' : '🖤';
                                }
                                ?>
                            </span>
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
                                <?php if ($game['end_reason'] === 'no_lives'): ?>
                                    <div class="empty-state-icon">💔</div>
                                    <h3>Game Over — Out of Lives!</h3>
                                    <p class="summary-score"><?php echo $score; ?> pts</p>
                                    <p>You gave it a great run! Your Survival Mode score has been saved to your game history.</p>
                                <?php else: ?>
                                    <div class="empty-state-icon">🏆</div>
                                    <h3>Survival Cleared!</h3>
                                    <p class="summary-score"><?php echo $score; ?> / <?php echo $maxScore; ?></p>
                                    <p>Amazing! You cleared all <?php echo $totalQuestions; ?> question<?php echo $totalQuestions === 1 ? '' : 's'; ?> with <?php echo $lives; ?> live<?php echo $lives === 1 ? '' : 's'; ?> remaining.</p>
                                <?php endif; ?>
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
                                <a href="survival.php?restart=1" class="btn btn-primary">Restart Game</a>
                            </div>
                        </section>

                    <?php else: ?>
                        <section class="question-card">
                            <div class="question-header">
                                <span class="game-stat-item">Lives remaining: <strong><?php echo $lives; ?> / <?php echo STARTING_LIVES; ?></strong></span>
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

                            <?php if ($feedback !== ''): ?>
                                <div class="<?php echo $isCorrect ? 'game-alert-success' : 'game-alert'; ?>" role="status">
                                    <?php echo escape($feedback); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (empty($options)): ?>
                                <div class="game-alert" role="alert">
                                    No answer choices were found for this question.
                                </div>
                            <?php else: ?>
                                <form action="" method="POST">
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
                                                    <?php echo ($selectedOptionId === $optionId) ? 'checked' : ''; ?>
                                                    <?php echo $answered ? 'disabled' : 'required'; ?>
                                                >
                                                <label for="<?php echo escape($inputId); ?>" class="option-label">
                                                    <span class="option-letter"><?php echo escape($letter); ?></span>
                                                    <span class="option-text"><?php echo escape($option['option_text']); ?></span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="game-actions">
                                        <a href="<?php echo escape($restartHref); ?>" class="btn btn-outline">Restart Game</a>

                                        <?php if (!$answered): ?>
                                            <button type="submit" name="action" value="submit_answer" class="btn btn-primary">
                                                Submit Answer
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" name="action" value="next_question" class="btn btn-primary">
                                                <?php echo $isLastStep ? 'View Final Score' : 'Next Question'; ?> &rarr;
                                            </button>
                                        <?php endif; ?>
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
    </script>
</body>
</html>
