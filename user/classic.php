<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "Classic Mode - Quizora";
$question = null;
$options = [];
$error = "";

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
                        <a href="play.php" class="btn btn-outline">Back to Games</a>
                    </div>

                    <?php if ($error !== ''): ?>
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

                            <?php if (empty($options)): ?>
                                <div class="game-alert" role="alert">
                                    No answer choices were found for this question.
                                </div>
                            <?php else: ?>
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
                                            >
                                            <label for="<?php echo escape($inputId); ?>" class="option-label">
                                                <span class="option-letter"><?php echo escape($letter); ?></span>
                                                <span class="option-text"><?php echo escape($option['option_text']); ?></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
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
