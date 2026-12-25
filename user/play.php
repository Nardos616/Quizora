<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Protect this page: redirect unauthenticated users to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "Play Games - Quizora";
$categories = [];
$categoryError = "";

// Load available question categories from the database
try {
    $catStmt = $pdo->prepare(
        "SELECT id, name, description
         FROM categories
         ORDER BY name ASC"
    );
    $catStmt->execute();
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora categories load failed: " . $e->getMessage());
    $categoryError = "Unable to load categories right now. You can still play using All Categories.";
}

$selectedCategoryId = isset($_GET['category_id']) ? (int) $_GET['category_id'] : 0;

$gameModes = [
    [
        "title" => "Classic Mode",
        "icon" => "🎯",
        "class" => "mode-classic",
        "description" => "Answer questions at your own pace.",
        "href" => "classic.php"
    ],
    [
        "title" => "Time Challenge",
        "icon" => "⏱️",
        "class" => "mode-time",
        "description" => "Answer as many questions as possible before time runs out.",
        "href" => "time_challenge.php"
    ],
    [
        "title" => "Survival Mode",
        "icon" => "🔥",
        "class" => "mode-survival",
        "description" => "Keep answering correctly to continue.",
        "href" => "survival.php"
    ],
    [
        "title" => "Random Mix",
        "icon" => "🎲",
        "class" => "mode-random",
        "description" => "Get a surprise combination of question types and categories.",
        "href" => "random_mix.php"
    ]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($pageTitle); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .category-panel {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 1.5rem 1.75rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1.5rem;
            flex-wrap: wrap;
        }

        .category-info h2 {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .category-info p {
            font-size: 0.9rem;
            color: var(--text-muted);
        }

        .category-control {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
            min-width: 240px;
        }

        .category-select {
            width: 100%;
            min-width: 240px;
            padding: 0.75rem 1rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background-color: var(--bg-surface);
            color: var(--text-main);
            font-family: var(--font-sans);
            font-size: 0.95rem;
            outline: none;
            cursor: pointer;
            transition: border-color var(--transition), box-shadow var(--transition);
        }

        .category-select:focus {
            border-color: var(--accent-secondary);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.18);
        }

        .category-error {
            font-size: 0.86rem;
            color: #fca5a5;
            margin-top: 0.45rem;
        }

        @media (max-width: 640px) {
            .category-control,
            .category-select {
                width: 100%;
                min-width: 0;
            }
        }
    </style>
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
                <!-- Page Header -->
                <section class="welcome-banner">
                    <div>
                        <span class="welcome-badge">Game Modes</span>
                        <h1>Choose Your <span>Game</span></h1>
                        <p>Select a category (or play all categories), then pick a mode to start your challenge.</p>
                    </div>
                </section>

                <!-- Category Selection -->
                <section class="category-panel" aria-label="Select question category">
                    <div class="category-info">
                        <h2>Question Category</h2>
                        <p id="selectedCategoryLabel">Currently selected: <strong>All Categories</strong></p>
                        <?php if ($categoryError !== ''): ?>
                            <p class="category-error"><?php echo escape($categoryError); ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="category-control">
                        <label for="categorySelect" class="sr-only" style="position:absolute;left:-9999px;">Category</label>
                        <select id="categorySelect" class="category-select" name="category_id">
                            <option value="0" <?php echo ($selectedCategoryId === 0) ? 'selected' : ''; ?>>All Categories</option>
                            <?php foreach ($categories as $category): ?>
                                <?php $catId = (int) $category['id']; ?>
                                <option value="<?php echo $catId; ?>" <?php echo ($selectedCategoryId === $catId) ? 'selected' : ''; ?>>
                                    <?php echo escape($category['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </section>

                <!-- Game Mode Cards -->
                <section aria-label="Available game modes">
                    <div class="dash-modes-grid">
                        <?php foreach ($gameModes as $mode): ?>
                            <?php
                            $baseHref = $mode['href'];
                            $linkHref = ($selectedCategoryId > 0)
                                ? $baseHref . '?category_id=' . $selectedCategoryId
                                : $baseHref;
                            ?>
                            <article class="dash-mode-card <?php echo escape($mode['class']); ?>">
                                <div class="dash-mode-icon"><?php echo $mode['icon']; ?></div>
                                <h3><?php echo escape($mode['title']); ?></h3>
                                <p><?php echo escape($mode['description']); ?></p>
                                <a
                                    href="<?php echo escape($linkHref); ?>"
                                    class="btn btn-primary btn-mode play-mode-link"
                                    data-base-href="<?php echo escape($baseHref); ?>"
                                >
                                    Play Now
                                </a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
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

        // Update game mode links whenever the selected category changes
        const categorySelect = document.getElementById("categorySelect");
        const selectedCategoryLabel = document.getElementById("selectedCategoryLabel");
        const playModeLinks = document.querySelectorAll(".play-mode-link");

        function updateGameLinks() {
            const categoryId = parseInt(categorySelect.value, 10) || 0;
            const selectedOption = categorySelect.options[categorySelect.selectedIndex];
            const categoryName = selectedOption ? selectedOption.text : "All Categories";

            selectedCategoryLabel.innerHTML = "";
            selectedCategoryLabel.appendChild(document.createTextNode("Currently selected: "));
            const strong = document.createElement("strong");
            strong.textContent = categoryName;
            selectedCategoryLabel.appendChild(strong);

            playModeLinks.forEach((link) => {
                const baseHref = link.getAttribute("data-base-href");
                link.href = categoryId > 0
                    ? `${baseHref}?category_id=${encodeURIComponent(categoryId)}`
                    : baseHref;
            });
        }

        if (categorySelect) {
            categorySelect.addEventListener("change", updateGameLinks);
            updateGameLinks();
        }
    </script>
</body>
</html>
