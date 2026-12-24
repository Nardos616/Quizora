<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Protect this page: redirect unauthenticated users to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "Dashboard - Quizora";
$username = $_SESSION['username'] ?? 'Player';

// Temporary placeholder summary values until game_sessions queries are integrated
$summaryStats = [
    [
        "label" => "Total Games Played",
        "value" => "--",
        "icon" => "🎮",
        "hint" => "Placeholder — pending live data"
    ],
    [
        "label" => "Highest Score",
        "value" => "--",
        "icon" => "🏆",
        "hint" => "Placeholder — pending live data"
    ],
    [
        "label" => "Average Score",
        "value" => "--",
        "icon" => "📈",
        "hint" => "Placeholder — pending live data"
    ]
];

$gameModes = [
    [
        "title" => "Classic Mode",
        "icon" => "🎯",
        "class" => "mode-classic",
        "description" => "Answer questions at your own pace and build your knowledge score."
    ],
    [
        "title" => "Time Challenge",
        "icon" => "⏱️",
        "class" => "mode-time",
        "description" => "Beat the clock by answering as many questions as possible before time runs out."
    ],
    [
        "title" => "Survival Mode",
        "icon" => "🔥",
        "class" => "mode-survival",
        "description" => "Keep your streak alive! Stay sharp and see how long you can last."
    ],
    [
        "title" => "Random Mix",
        "icon" => "🎲",
        "class" => "mode-random",
        "description" => "Jump into a surprise mix of categories, difficulties, and question types."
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
                <a href="dashboard.php" class="sidebar-link active">
                    <span class="sidebar-icon">🏠</span>
                    <span>Dashboard</span>
                </a>
                <a href="#game-modes" class="sidebar-link">
                    <span class="sidebar-icon">🎮</span>
                    <span>Play Games</span>
                </a>
                <!-- Placeholder links until these pages are created -->
                <a href="#" class="sidebar-link">
                    <span class="sidebar-icon">🏆</span>
                    <span>Leaderboard</span>
                </a>
                <a href="#" class="sidebar-link">
                    <span class="sidebar-icon">👤</span>
                    <span>My Profile</span>
                </a>
                <!-- Links to auth/logout.php once logout is implemented -->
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
                <!-- Welcome Banner -->
                <section class="welcome-banner">
                    <div>
                        <span class="welcome-badge">Player Dashboard</span>
                        <h1>Welcome back, <span><?php echo escape($username); ?></span>!</h1>
                        <p>Ready for your next quiz challenge? Pick a mode below and sharpen your skills.</p>
                    </div>
                    <a href="#game-modes" class="btn btn-primary">Explore Modes</a>
                </section>

                <!-- Summary Stats Section (Placeholder Values) -->
                <section aria-labelledby="stats-heading">
                    <div class="dash-section-header">
                        <h2 id="stats-heading">Your Overview</h2>
                        <span class="placeholder-note">Placeholder stats — live DB integration coming soon</span>
                    </div>

                    <div class="stats-grid">
                        <?php foreach ($summaryStats as $stat): ?>
                            <article class="stat-card">
                                <div class="stat-icon"><?php echo $stat['icon']; ?></div>
                                <div>
                                    <p class="stat-label"><?php echo escape($stat['label']); ?></p>
                                    <p class="stat-value"><?php echo escape($stat['value']); ?></p>
                                    <p class="stat-hint"><?php echo escape($stat['hint']); ?></p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Available Game Modes Section -->
                <section id="game-modes" aria-labelledby="modes-heading">
                    <div class="dash-section-header">
                        <h2 id="modes-heading">Available Game Modes</h2>
                    </div>

                    <div class="dash-modes-grid">
                        <?php foreach ($gameModes as $mode): ?>
                            <article class="dash-mode-card <?php echo escape($mode['class']); ?>">
                                <div class="dash-mode-icon"><?php echo $mode['icon']; ?></div>
                                <h3><?php echo escape($mode['title']); ?></h3>
                                <p><?php echo escape($mode['description']); ?></p>
                                <!-- Gameplay links will be added later -->
                                <a href="#game-modes" class="btn btn-outline btn-mode">Coming Soon</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Recent Games Section (Placeholder Empty State) -->
                <section aria-labelledby="recent-heading">
                    <div class="dash-section-header">
                        <h2 id="recent-heading">Recent Games</h2>
                        <span class="placeholder-note">Placeholder — connects to game_sessions later</span>
                    </div>

                    <div class="panel-card">
                        <div class="empty-state">
                            <div class="empty-state-icon">🕹️</div>
                            <h3>No game history to display yet</h3>
                            <p>Once gameplay is connected to the database, your recent quiz sessions, modes, and scores will appear here.</p>
                        </div>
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
    </script>
</body>
</html>
