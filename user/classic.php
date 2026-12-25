<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Protect this page: redirect unauthenticated users to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "Classic Mode - Quizora";
$error = "";

// Allow restarting the quiz
if (isset($_GET['restart'])) {
    unset($_SESSION['classic_game']);
    redirect('classic.php');
}

// Initialize a new Classic Mode session if one does not exist yet
if (!isset($_SESSION['classic_game'])) {
    try {
        // Load all active multiple-choice question IDs from the database
        $stmt = $pdo->prepare(
            "SELECT id
             FROM questions
             WHERE is_active = :is_active
               AND question_type = :question_type
             ORDER BY id ASC"
        );
        $stmt->execute([
            ':is_active' => 1,
            ':question_type' => 'multiple_choice',
        ]);
        $questionIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $_SESSION['classic_game'] = [
            'question_ids' => array_map('intval', $questionIds),
            'current_index' => 0,
            'score' => 0,
        ];
    } catch (PDOException $e) {
        error_log("Quizora classic mode load failed: " . $e->getMessage());
        $error = "Unable to load quiz questions right now. Please try again later.";
        $_SESSION['classic_game'] = [
            'question_ids' => [],
            'current_index' => 0,
            'score' => 0,
        ];
    }
}

$questionIds = $_SESSION['classic_game']['question_ids'];
$totalQuestions = count($questionIds);
$currentIndex = (int) $_SESSION['classic_game']['current_index'];
$score = (int) $_SESSION['classic_game']['score'];

// Handle Next Question form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $currentIndex < $totalQuestions) {
    $selectedOptionId = isset($_POST['selected_option_id']) ? (int) $_POST['selected_option_id'] : 0;
    $currentQuestionId = $questionIds[$currentIndex];

    if ($selectedOptionId <= 0) {
        $error = "Please select an answer before continuing.";
    } else {
        try {
            // Check whether the selected option belongs to this question and is correct
            $checkStmt = $pdo->prepare(
                "SELECT is_correct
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

            if ($selectedOption) {
                if ((int) $selectedOption['is_correct'] === 1) {
                    $_SESSION['classic_game']['score']++;
                }
                $_SESSION['classic_game']['current_index']++;

                // Redirect to prevent duplicate form resubmission on refresh
                redirect('classic.php');
            } else {
                $error = "Invalid answer selection. Please choose one of the available options.";
            }
        } catch (PDOException $e) {
            error_log("Quizora classic answer check failed: " . $e->getMessage());
            $error = "Something went wrong while checking your answer. Please try again.";
        }
    }

    // Refresh local variables if there was an error
    $currentIndex = (int) $_SESSION['classic_game']['current_index'];
    $score = (int) $_SESSION['classic_game']['score'];
}

// Determine current screen state and load the current question + options
$currentQuestion = null;
$options = [];
$isFinished = ($totalQuestions > 0 && $currentIndex >= $totalQuestions);

if ($totalQuestions > 0 && !$isFinished) {
    $currentQuestionId = $questionIds[$currentIndex];

    try {
        // Fetch the active question and its category name
        $qStmt = $pdo->prepare(
            "SELECT q.id, q.question_text, q.image_path, q.difficulty, c.name AS category_name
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
        $currentQuestion = $qStmt->fetch();

        // Fetch up to 4 answer options for this question
        if ($currentQuestion) {
            $optStmt = $pdo->prepare(
                "SELECT id, option_text
                 FROM question_options
                 WHERE question_id = :question_id
                 ORDER BY id ASC
                 LIMIT 4"
            );
            $optStmt->execute([':question_id' => $currentQuestion['id']]);
            $options = $optStmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Quizora classic question fetch failed: " . $e->getMessage());
        $error = "Unable to load this question right now. Please try again later.";
    }
}

$displayQuestionNumber = min($currentIndex + 1, $totalQuestions);
$progressPercent = $totalQuestions > 0 ? round(($currentIndex / $totalQuestions) * 100) : 0;
$optionLetters = ['A', 'B', 'C', 'D'];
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
</head>
<body>
    <div class="dashboard-layout">
        <!-- Mobile Sidebar Overlay -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Sidebar Navigation -->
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
                <a href="#" class="sidebar-link">
                    <span class="sidebar-icon">🏆</span>
                    <span>Leaderboard</span>
                </a>
                <a href="#" class="sidebar-link">
                    <span class="sidebar-icon">👤</span>
                    <span>My Profile</span>
                </a>
                <a href="../auth/logout.php" class="sidebar-link logout">
                    <span class="sidebar-icon">🚪</span>
                    <span>Logout</span>
                </a>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <div class="dashboard-main">
            <!-- Mobile Top Bar -->
            <header class="dashboard-topbar">
                <a href="dashboard.php" class="logo">
                    <span class="logo-icon">Q</span>
                    <span class="logo-text">Quiz<span>ora</span></span>
                </a>
                <button class="menu-toggle" id="sidebarToggle" aria-label="Open menu" style="display: inline-flex;">&#9776;</button>
            </header>

            <main class="dashboard-content">
                <div class="game-container">
                    <!-- Status Bar -->
                    <div class="game-status-bar">
                        <div class="game-meta">
                            <span class="mode-pill">🎯 Classic Mode</span>
                            <?php if ($currentQuestion && !empty($currentQuestion['category_name'])): ?>
                                <span class="category-pill"><?php echo escape($currentQuestion['category_name']); ?></span>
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

                    <!-- No Questions Available -->
                    <?php if ($totalQuestions === 0): ?>
                        <section class="question-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">📭</div>
                                <h3>No questions available right now</h3>
                                <p>There are currently no active multiple-choice questions in the database. Please check back later or ask an admin to add some questions.</p>
                                <div class="summary-actions">
                                    <a href="play.php" class="btn btn-primary">Back to Play Games</a>
                                    <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                                </div>
                            </div>
                        </section>

                    <!-- Round Completed (No DB save yet) -->
                    <?php elseif ($isFinished): ?>
                        <section class="question-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">🎉</div>
                                <h3>Classic Round Complete!</h3>
                                <p class="summary-score"><?php echo $score; ?> / <?php echo $totalQuestions; ?></p>
                                <p>Great job finishing all available questions. Score saving and game history will be added in a future update.</p>
                                <div class="summary-actions">
                                    <a href="classic.php?restart=1" class="btn btn-primary">Play Again</a>
                                    <a href="play.php" class="btn btn-outline">Choose Another Mode</a>
                                </div>
                            </div>
                        </section>

                    <!-- Active Question Display -->
                    <?php elseif ($currentQuestion): ?>
                        <section class="question-card">
                            <div class="question-header">
                                <span class="game-stat-item">Question <?php echo $displayQuestionNumber; ?></span>
                                <?php
                                $difficulty = strtolower($currentQuestion['difficulty'] ?? 'medium');
                                $difficultyClass = in_array($difficulty, ['easy', 'medium', 'hard'], true)
                                    ? 'difficulty-' . $difficulty
                                    : 'difficulty-medium';
                                ?>
                                <span class="difficulty-badge <?php echo escape($difficultyClass); ?>">
                                    <?php echo escape(ucfirst($difficulty)); ?>
                                </span>
                            </div>

                            <h1 class="question-text"><?php echo escape($currentQuestion['question_text']); ?></h1>

                            <?php if (!empty($currentQuestion['image_path'])): ?>
                                <div class="question-image">
                                    <img src="../<?php echo escape(ltrim($currentQuestion['image_path'], '/')); ?>" alt="Question illustration">
                                </div>
                            <?php endif; ?>

                            <?php if ($error !== ''): ?>
                                <div class="game-alert" role="alert">
                                    <?php echo escape($error); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (empty($options)): ?>
                                <div class="game-alert" role="alert">
                                    No answer options were found for this question.
                                </div>
                                <div class="game-actions">
                                    <a href="play.php" class="btn btn-outline">Back to Play Games</a>
                                </div>
                            <?php else: ?>
                                <form action="" method="POST">
                                    <div class="options-list">
                                        <?php foreach ($options as $index => $option): ?>
                                            <?php
                                            $inputId = 'option_' . (int) $option['id'];
                                            $letter = $optionLetters[$index] ?? (string) ($index + 1);
                                            ?>
                                            <div>
                                                <input
                                                    type="radio"
                                                    id="<?php echo escape($inputId); ?>"
                                                    name="selected_option_id"
                                                    value="<?php echo (int) $option['id']; ?>"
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
                                        <a href="classic.php?restart=1" class="btn btn-outline">Restart Quiz</a>
                                        <button type="submit" class="btn btn-primary">
                                            <?php echo ($displayQuestionNumber === $totalQuestions) ? 'Finish Quiz' : 'Next Question'; ?> &rarr;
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
        // Toggle mobile sidebar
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
