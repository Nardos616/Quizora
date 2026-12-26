<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

const RANDOM_MIX_LIMIT = 10;

$pageTitle = "Random Mix - Quizora";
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
        error_log("Quizora random mix category lookup failed: " . $e->getMessage());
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
    unset($_SESSION['random_mix_game']);
    redirect('random_mix.php' . $restartQuery);
}

/**
 * Mark a Random Mix session as completed in the database.
 */
function completeRandomMixSession(PDO $pdo, array &$game, int $userId, int $totalQuestions)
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
 * Format stored question type into a friendly badge label.
 */
function formatQuestionType($type)
{
    return ucwords(str_replace(['_', '-'], ' ', (string) $type));
}

// Start a new Random Mix session if none exists or if category/difficulty changed
$categoryChanged = ($hasCategoryParam && isset($_SESSION['random_mix_game']['category_id'])
    && (int) $_SESSION['random_mix_game']['category_id'] !== $requestedCategoryId);
$difficultyChanged = ($hasDifficultyParam && isset($_SESSION['random_mix_game']['difficulty'])
    && (string) $_SESSION['random_mix_game']['difficulty'] !== $requestedDifficulty);

if (!isset($_SESSION['random_mix_game']) || $categoryChanged || $difficultyChanged) {
    try {
        // Load all active supported questions (multiple-choice, true/false, or text/guessing with correct_answer)
        $sql = "SELECT id, category_id, question_type, correct_answer
                FROM questions
                WHERE is_active = :is_active
                  AND (
                      question_type IN ('multiple_choice', 'true_false')
                      OR (correct_answer IS NOT NULL AND TRIM(correct_answer) <> '')
                  )";
        $params = [':is_active' => 1];

        if ($requestedCategoryId > 0) {
            $sql .= " AND category_id = :category_id";
            $params[':category_id'] = $requestedCategoryId;
        }

        if ($requestedDifficulty !== '') {
            $sql .= " AND difficulty = :difficulty";
            $params[':difficulty'] = $requestedDifficulty;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $allQuestions = $stmt->fetchAll();
        shuffle($allQuestions);

        // Pick one random question per category first for better variety
        $selectedIds = [];
        $usedCategories = [];
        $leftoverIds = [];

        foreach ($allQuestions as $row) {
            $qid = (int) $row['id'];
            $catId = (int) $row['category_id'];

            if (!isset($usedCategories[$catId]) && count($selectedIds) < RANDOM_MIX_LIMIT) {
                $selectedIds[] = $qid;
                $usedCategories[$catId] = true;
            } else {
                $leftoverIds[] = $qid;
            }
        }

        // Fill any remaining slots up to RANDOM_MIX_LIMIT
        foreach ($leftoverIds as $qid) {
            if (count($selectedIds) >= RANDOM_MIX_LIMIT) {
                break;
            }
            $selectedIds[] = $qid;
        }

        shuffle($selectedIds);

        $dbSessionId = null;

        if (!empty($selectedIds)) {
            $sessionStmt = $pdo->prepare(
                "INSERT INTO game_sessions (user_id, game_mode, score, total_questions, started_at)
                 VALUES (:user_id, :game_mode, 0, :total_questions, NOW())"
            );
            $sessionStmt->execute([
                ':user_id' => $userId,
                ':game_mode' => 'random_mix',
                ':total_questions' => count($selectedIds),
            ]);
            $dbSessionId = (int) $pdo->lastInsertId();
        }

        $_SESSION['random_mix_game'] = [
            'session_id' => $dbSessionId,
            'category_id' => $requestedCategoryId,
            'category_name' => $requestedCategoryName,
            'difficulty' => $requestedDifficulty,
            'question_ids' => $selectedIds,
            'current_index' => 0,
            'score' => 0,
            'answered' => false,
            'completed' => false,
            'last_is_correct' => null,
            'last_feedback' => '',
            'last_selected_option_id' => 0,
            'last_answer_text' => '',
        ];
    } catch (PDOException $e) {
        error_log("Quizora random mix init failed: " . $e->getMessage());
        $error = "Unable to load quiz questions right now. Please try again later.";
        $_SESSION['random_mix_game'] = [
            'session_id' => null,
            'category_id' => $requestedCategoryId,
            'category_name' => $requestedCategoryName,
            'difficulty' => $requestedDifficulty,
            'question_ids' => [],
            'current_index' => 0,
            'score' => 0,
            'answered' => false,
            'completed' => false,
            'last_is_correct' => null,
            'last_feedback' => '',
            'last_selected_option_id' => 0,
            'last_answer_text' => '',
        ];
    }
}

$game =& $_SESSION['random_mix_game'];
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
$restartHref = 'random_mix.php?' . http_build_query($restartLinkParams);
$totalQuestions = count($game['question_ids']);
$isFinished = ($totalQuestions > 0 && !empty($game['completed']));

// Handle answer submission and navigation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isFinished && $totalQuestions > 0) {
    $action = $_POST['action'] ?? 'submit_answer';

    if ($action === 'next_question') {
        if ($game['answered']) {
            $game['current_index']++;
            $game['answered'] = false;
            $game['last_is_correct'] = null;
            $game['last_feedback'] = '';
            $game['last_selected_option_id'] = 0;
            $game['last_answer_text'] = '';

            if ($game['current_index'] >= $totalQuestions) {
                try {
                    completeRandomMixSession($pdo, $game, $userId, $totalQuestions);
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log("Quizora random mix completion failed: " . $e->getMessage());
                    $error = "Unable to save your final game results. Please try again.";
                }
            }
        }

        if ($error === '') {
            redirect('random_mix.php');
        }
    }

    if ($action === 'submit_answer' && !$game['answered']) {
        $currentQuestionId = $game['question_ids'][$game['current_index']];
        $dbSessionId = (int) ($game['session_id'] ?? 0);

        try {
            // Load the question details from the database for server-side validation
            $qCheckStmt = $pdo->prepare(
                "SELECT id, question_type, correct_answer
                 FROM questions
                 WHERE id = :id
                   AND is_active = :is_active
                 LIMIT 1"
            );
            $qCheckStmt->execute([
                ':id' => $currentQuestionId,
                ':is_active' => 1,
            ]);
            $currentQ = $qCheckStmt->fetch();

            if (!$currentQ) {
                $error = "This question is no longer available.";
            } else {
                // Check if this question uses options stored in question_options
                $optCountStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM question_options WHERE question_id = :question_id"
                );
                $optCountStmt->execute([':question_id' => $currentQuestionId]);
                $hasDbOptions = ((int) $optCountStmt->fetchColumn() > 0);

                $selectedOptionIdToSave = null;
                $answerTextToSave = null;
                $answerIsCorrect = 0;
                $validInput = false;

                if ($hasDbOptions) {
                    // Option-based validation (multiple_choice or true_false with DB options)
                    $selectedOptionId = isset($_POST['selected_option_id']) ? (int) $_POST['selected_option_id'] : 0;

                    if ($selectedOptionId <= 0) {
                        $error = "Please select an answer before submitting.";
                    } else {
                        $optCheckStmt = $pdo->prepare(
                            "SELECT id, is_correct
                             FROM question_options
                             WHERE id = :option_id
                               AND question_id = :question_id
                             LIMIT 1"
                        );
                        $optCheckStmt->execute([
                            ':option_id' => $selectedOptionId,
                            ':question_id' => $currentQuestionId,
                        ]);
                        $selectedOption = $optCheckStmt->fetch();

                        if (!$selectedOption) {
                            $error = "Invalid answer selection. Please choose one of the available options.";
                        } else {
                            $selectedOptionIdToSave = $selectedOptionId;
                            $answerIsCorrect = ((int) $selectedOption['is_correct'] === 1) ? 1 : 0;
                            $validInput = true;
                        }
                    }
                } else {
                    // Text / True-False fallback validation against questions.correct_answer
                    $submittedText = trim($_POST['answer_text'] ?? '');

                    if ($submittedText === '') {
                        $error = "Please enter or select your answer before submitting.";
                    } else {
                        $expected = trim((string) ($currentQ['correct_answer'] ?? ''));
                        $answerTextToSave = $submittedText;
                        $answerIsCorrect = ($expected !== '' && strcasecmp($submittedText, $expected) === 0) ? 1 : 0;
                        $validInput = true;
                    }
                }

                if ($validInput) {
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
                            "INSERT INTO session_answers (session_id, question_id, selected_option_id, answer_text, is_correct, points_earned)
                             VALUES (:session_id, :question_id, :selected_option_id, :answer_text, :is_correct, :points_earned)"
                        );
                        $insertStmt->execute([
                            ':session_id' => $dbSessionId,
                            ':question_id' => $currentQuestionId,
                            ':selected_option_id' => $selectedOptionIdToSave,
                            ':answer_text' => $answerTextToSave,
                            ':is_correct' => $answerIsCorrect,
                            ':points_earned' => $pointsEarned,
                        ]);
                    }

                    $pdo->commit();

                    $game['answered'] = true;
                    $game['last_selected_option_id'] = (int) ($selectedOptionIdToSave ?? 0);
                    $game['last_answer_text'] = (string) ($answerTextToSave ?? '');

                    if (!$alreadySaved) {
                        $game['score'] += $pointsEarned;
                    }

                    if ($answerIsCorrect === 1) {
                        $game['last_is_correct'] = true;
                        $game['last_feedback'] = "Correct! You earned 10 points.";
                    } else {
                        $game['last_is_correct'] = false;
                        $game['last_feedback'] = "Incorrect. Keep going!";
                    }

                    redirect('random_mix.php');
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Quizora random mix answer save failed: " . $e->getMessage());
            $error = "Something went wrong while checking your answer. Please try again.";
        }
    }
}

$score = (int) $game['score'];
$currentIndex = (int) $game['current_index'];
$answered = (bool) $game['answered'];
$isCorrect = $game['last_is_correct'];
$feedback = (string) $game['last_feedback'];
$selectedOptionId = (int) $game['last_selected_option_id'];
$lastAnswerText = (string) $game['last_answer_text'];
$isFinished = ($totalQuestions > 0 && !empty($game['completed']));
$isLastQuestion = ($totalQuestions > 0 && ($currentIndex + 1) >= $totalQuestions);
$displayQuestionNumber = min($currentIndex + 1, $totalQuestions);
$progressPercent = $totalQuestions > 0 ? round(($currentIndex / $totalQuestions) * 100) : 0;

// Load current question, category, and options (if any)
$question = null;
$options = [];
$useFallbackTrueFalse = false;
$useTextInput = false;

if ($totalQuestions > 0 && !$isFinished && $currentIndex < $totalQuestions) {
    $currentQuestionId = $game['question_ids'][$currentIndex];

    try {
        $qStmt = $pdo->prepare(
            "SELECT q.id, q.question_text, q.question_type, q.difficulty, q.image_path, c.name AS category_name
             FROM questions q
             INNER JOIN categories c ON q.category_id = c.id
             WHERE q.id = :id
               AND q.is_active = :is_active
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

            if (empty($options)) {
                if ($question['question_type'] === 'true_false') {
                    $useFallbackTrueFalse = true;
                } else {
                    $useTextInput = true;
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Quizora random mix question load failed: " . $e->getMessage());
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
        .mix-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.32rem 0.85rem;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 700;
            background: rgba(245, 158, 11, 0.18);
            border: 1px solid rgba(245, 158, 11, 0.45);
            color: #fcd34d;
        }

        .guess-input-group {
            margin-bottom: 1.75rem;
        }

        .guess-input-group label {
            display: block;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 0.55rem;
        }

        .guess-input {
            width: 100%;
            padding: 0.95rem 1.15rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background: var(--bg-surface);
            color: var(--text-main);
            font-family: var(--font-sans);
            font-size: 1rem;
            outline: none;
            transition: border-color var(--transition), box-shadow var(--transition);
        }

        .guess-input:focus {
            border-color: var(--accent-secondary);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.18);
        }

        .guess-input:disabled {
            opacity: 0.7;
            cursor: not-allowed;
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
                            <span class="mix-pill">🎲 Random Mix</span>
                            <?php if ($activeDifficulty !== ''): ?>
                                <span class="difficulty-badge difficulty-<?php echo escape($activeDifficulty); ?>"><?php echo escape($activeDifficultyLabel); ?></span>
                            <?php endif; ?>
                            <?php if ($question && !empty($question['category_name'])): ?>
                                <span class="category-pill"><?php echo escape($question['category_name']); ?></span>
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

                    <?php if ($totalQuestions === 0): ?>
                        <section class="question-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">📭</div>
                                <h3>No questions available right now</h3>
                                <p>There are no active questions available for Random Mix yet. Please check back later.</p>
                                <div class="summary-actions">
                                    <a href="play.php" class="btn btn-primary">Back to Play Games</a>
                                    <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                                </div>
                            </div>
                        </section>

                    <?php elseif ($isFinished): ?>
                        <section class="question-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">🎉</div>
                                <h3>Random Mix Complete!</h3>
                                <p class="summary-score"><?php echo $score; ?> / <?php echo $maxScore; ?></p>
                                <p>You completed all <?php echo $totalQuestions; ?> mixed question<?php echo $totalQuestions === 1 ? '' : 's'; ?>. Your results have been saved to your game history.</p>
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
                                <a href="random_mix.php?restart=1" class="btn btn-primary">Restart Game</a>
                            </div>
                        </section>

                    <?php else: ?>
                        <section class="question-card">
                            <div class="question-header">
                                <span class="game-stat-item">
                                    <?php echo escape(formatQuestionType($question['question_type'])); ?>
                                </span>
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

                            <form action="" method="POST" autocomplete="off">
                                <?php if (!empty($options)): ?>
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

                                <?php elseif ($useFallbackTrueFalse): ?>
                                    <div class="options-list">
                                        <?php foreach (['True' => 'T', 'False' => 'F'] as $value => $letter): ?>
                                            <?php $inputId = 'tf_' . strtolower($value); ?>
                                            <div>
                                                <input
                                                    type="radio"
                                                    id="<?php echo escape($inputId); ?>"
                                                    name="answer_text"
                                                    value="<?php echo escape($value); ?>"
                                                    class="option-input"
                                                    <?php echo (strcasecmp($lastAnswerText, $value) === 0) ? 'checked' : ''; ?>
                                                    <?php echo $answered ? 'disabled' : 'required'; ?>
                                                >
                                                <label for="<?php echo escape($inputId); ?>" class="option-label">
                                                    <span class="option-letter"><?php echo escape($letter); ?></span>
                                                    <span class="option-text"><?php echo escape($value); ?></span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                <?php else: ?>
                                    <div class="guess-input-group">
                                        <label for="answer_text">Type your answer</label>
                                        <input
                                            type="text"
                                            id="answer_text"
                                            name="answer_text"
                                            class="guess-input"
                                            placeholder="Enter your guess..."
                                            value="<?php echo escape($lastAnswerText); ?>"
                                            <?php echo $answered ? 'disabled' : 'required'; ?>
                                        >
                                    </div>
                                <?php endif; ?>

                                <div class="game-actions">
                                    <a href="<?php echo escape($restartHref); ?>" class="btn btn-outline">Restart Mix</a>

                                    <?php if (!$answered): ?>
                                        <button type="submit" name="action" value="submit_answer" class="btn btn-primary">
                                            Submit Answer
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" name="action" value="next_question" class="btn btn-primary">
                                            <?php echo $isLastQuestion ? 'Finish Mix' : 'Next Question'; ?> &rarr;
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </form>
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
