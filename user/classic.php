<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

// Initialize the Classic Mode score in the session
if (!isset($_SESSION['classic_score'])) {
    $_SESSION['classic_score'] = 0;
}

$pageTitle = "Classic Mode - Quizora";
$question = null;
$options = [];
$error = "";
$feedback = "";
$isCorrect = null;
$selectedOptionId = 0;

try {
    // Load one active multiple-choice question
    $questionStmt = $pdo->prepare(
        "SELECT id, question_text, difficulty, image_path
         FROM questions
         WHERE is_active = :is_active
           AND question_type = :question_type
         ORDER BY id ASC
         LIMIT 1"
    );
    $questionStmt->execute([
        ':is_active' => 1,
        ':question_type' => 'multiple_choice',
    ]);
    $question = $questionStmt->fetch();

    // Load up to four answer options for the question
    if ($question) {
        $optionsStmt = $pdo->prepare(
            "SELECT id, option_text
             FROM question_options
             WHERE question_id = :question_id
             ORDER BY id ASC
             LIMIT 4"
        );
        $optionsStmt->execute([':question_id' => $question['id']]);
        $options = $optionsStmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log("Quizora classic mode load failed: " . $e->getMessage());
    $error = "Unable to load a question right now. Please try again later.";
}

// Handle answer submission and check the database on the server
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $question) {
    $selectedOptionId = isset($_POST['selected_option_id']) ? (int) $_POST['selected_option_id'] : 0;

    if ($selectedOptionId <= 0) {
        $error = "Please select an answer before submitting.";
    } else {
        try {
            // Verify option ID belongs to this question and fetch is_correct from DB
            $checkStmt = $pdo->prepare(
                "SELECT id, is_correct
                 FROM question_options
                 WHERE id = :option_id
                   AND question_id = :question_id
                 LIMIT 1"
            );
            $checkStmt->execute([
                ':option_id' => $selectedOptionId,
                ':question_id' => $question['id'],
            ]);
            $selectedOption = $checkStmt->fetch();

            if (!$selectedOption) {
                $error = "Invalid answer selection. Please choose one of the available options.";
            } elseif ((int) $selectedOption['is_correct'] === 1) {
                $isCorrect = true;
                $_SESSION['classic_score'] += 10;
                $feedback = "Correct! You earned 10 points.";
            } else {
                $isCorrect = false;
                $feedback = "Incorrect. Better luck on the next question!";
            }
        } catch (PDOException $e) {
            error_log("Quizora classic answer check failed: " . $e->getMessage());
            $error = "Something went wrong while checking your answer. Please try again.";
        }
    }
}

$score = (int) $_SESSION['classic_score'];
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
    <style>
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
                            <span class="mode-pill">🎯 Classic Mode</span>
                        </div>
                        <div class="game-stats">
                            <span class="game-stat-item">
                                Score: <strong class="score-value"><?php echo $score; ?></strong>
                            </span>
                            <a href="play.php" class="btn btn-outline">Back to Games</a>
                        </div>
                    </div>

                    <?php if ($error !== '' && !$question): ?>
                        <section class="question-card">
                            <div class="game-alert" role="alert">
                                <?php echo escape($error); ?>
                            </div>
                        </section>
                    <?php elseif (!$question): ?>
                        <section class="question-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">📭</div>
                                <h3>No questions available right now</h3>
                                <p>There are no active multiple-choice questions in the database yet.</p>
                            </div>
                        </section>
                    <?php else: ?>
                        <section class="question-card">
                            <div class="question-header">
                                <span class="game-stat-item">Question</span>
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
                                        <a href="play.php" class="btn btn-outline">Back to Games</a>
                                        <button type="submit" class="btn btn-primary">Submit Answer</button>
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
