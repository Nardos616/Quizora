<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Allow access only to logged-in admin users
if (!isAdmin()) {
    redirect('../auth/login.php');
}

$pageTitle = "Admin Dashboard - Quizora";
$adminUsername = $_SESSION['username'] ?? 'Admin';

$totalUsers = 0;
$totalActiveQuestions = 0;
$totalCategories = 0;
$totalCompletedGames = 0;
$recentGames = [];
$dbError = "";

try {
    // 1. Total registered users
    $usersStmt = $pdo->prepare("SELECT COUNT(*) FROM users");
    $usersStmt->execute();
    $totalUsers = (int) $usersStmt->fetchColumn();

    // 2. Total active questions
    $questionsStmt = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE is_active = :is_active");
    $questionsStmt->execute([':is_active' => 1]);
    $totalActiveQuestions = (int) $questionsStmt->fetchColumn();

    // 3. Total categories
    $categoriesStmt = $pdo->prepare("SELECT COUNT(*) FROM categories");
    $categoriesStmt->execute();
    $totalCategories = (int) $categoriesStmt->fetchColumn();

    // 4. Total completed games
    $completedStmt = $pdo->prepare("SELECT COUNT(*) FROM game_sessions WHERE completed_at IS NOT NULL");
    $completedStmt->execute();
    $totalCompletedGames = (int) $completedStmt->fetchColumn();

    // 5. Recent games with player usernames
    $recentStmt = $pdo->prepare(
        "SELECT u.username,
                gs.game_mode,
                gs.score,
                gs.started_at,
                gs.completed_at
         FROM game_sessions gs
         INNER JOIN users u ON gs.user_id = u.id
         ORDER BY gs.started_at DESC, gs.id DESC
         LIMIT 10"
    );
    $recentStmt->execute();
    $recentGames = $recentStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora admin dashboard load failed: " . $e->getMessage());
    $dbError = "Unable to load dashboard statistics right now. Please try again later.";
}

$summaryStats = [
    [
        "label" => "Registered Users",
        "value" => (string) $totalUsers,
        "icon" => "👥"
    ],
    [
        "label" => "Active Questions",
        "value" => (string) $totalActiveQuestions,
        "icon" => "❓"
    ],
    [
        "label" => "Categories",
        "value" => (string) $totalCategories,
        "icon" => "🗂️"
    ],
    [
        "label" => "Completed Games",
        "value" => (string) $totalCompletedGames,
        "icon" => "🏁"
    ]
];

function formatAdminGameMode($mode)
{
    return ucwords(str_replace(['_', '-'], ' ', (string) $mode));
}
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
        .admin-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.25rem;
        }

        .admin-badge {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 0.22rem 0.65rem;
            border-radius: 999px;
            background: rgba(236, 72, 153, 0.16);
            border: 1px solid rgba(236, 72, 153, 0.45);
            color: #f9a8d4;
            margin-bottom: 0.5rem;
        }

        .admin-table-wrap {
            overflow-x: auto;
        }

        .admin-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 560px;
        }

        .admin-table th,
        .admin-table td {
            text-align: left;
            padding: 0.95rem 1rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.93rem;
        }

        .admin-table th {
            color: var(--text-muted);
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        .admin-table tbody tr:last-child td {
            border-bottom: none;
        }

        .admin-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .admin-score {
            font-weight: 700;
            color: #34d399;
        }

        .admin-error {
            padding: 0.9rem 1rem;
            border-radius: var(--radius-md);
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
            font-size: 0.93rem;
        }

        @media (max-width: 1100px) {
            .admin-stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .admin-stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-layout">
        <!-- Mobile Sidebar Overlay -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Admin Sidebar Navigation -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <a href="dashboard.php" class="logo">
                    <span class="logo-icon">Q</span>
                    <span class="logo-text">Quiz<span>ora</span></span>
                </a>
                <button class="sidebar-close" id="sidebarClose" aria-label="Close sidebar">&times;</button>
            </div>

            <nav class="sidebar-nav" aria-label="Admin navigation">
                <a href="dashboard.php" class="sidebar-link active">
                    <span class="sidebar-icon">📊</span>
                    <span>Dashboard</span>
                </a>
                <a href="questions.php" class="sidebar-link">
                    <span class="sidebar-icon">❓</span>
                    <span>Manage Questions</span>
                </a>
                <a href="categories.php" class="sidebar-link">
                    <span class="sidebar-icon">🗂️</span>
                    <span>Manage Categories</span>
                </a>
                <a href="users.php" class="sidebar-link">
                    <span class="sidebar-icon">👥</span>
                    <span>Manage Users</span>
                </a>
                <a href="statistics.php" class="sidebar-link">
                    <span class="sidebar-icon">📈</span>
                    <span>Game Statistics</span>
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
                <!-- Welcome Banner -->
                <section class="welcome-banner">
                    <div>
                        <span class="admin-badge">Admin Panel</span>
                        <h1 id="dynamicGreeting" data-username="<?php echo escape($adminUsername); ?>">Welcome back, <span><?php echo escape($adminUsername); ?></span>!</h1>
                        <p>Monitor Quizora activity, players, questions, and game performance in one place.</p>
                    </div>
                </section>

                <?php if ($dbError !== ''): ?>
                    <div class="admin-error" role="alert">
                        <?php echo escape($dbError); ?>
                    </div>
                <?php endif; ?>

                <!-- Real Database Summary Stats -->
                <section aria-labelledby="admin-stats-heading">
                    <div class="dash-section-header">
                        <h2 id="admin-stats-heading">Platform Overview</h2>
                    </div>

                    <div class="admin-stats-grid">
                        <?php foreach ($summaryStats as $stat): ?>
                            <article class="stat-card">
                                <div class="stat-icon"><?php echo $stat['icon']; ?></div>
                                <div>
                                    <p class="stat-label"><?php echo escape($stat['label']); ?></p>
                                    <p class="stat-value"><?php echo escape($stat['value']); ?></p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Recent Games Section -->
                <section aria-labelledby="admin-recent-heading">
                    <div class="dash-section-header">
                        <h2 id="admin-recent-heading">Recent Games</h2>
                    </div>

                    <div class="panel-card">
                        <?php if (empty($recentGames)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🕹️</div>
                                <h3>No games recorded yet</h3>
                                <p>Recent player sessions will appear here automatically once users start playing Quizora.</p>
                            </div>
                        <?php else: ?>
                            <div class="admin-table-wrap">
                                <table class="admin-table">
                                    <thead>
                                        <tr>
                                            <th>Username</th>
                                            <th>Game Mode</th>
                                            <th>Score</th>
                                            <th>Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentGames as $game): ?>
                                            <?php
                                            $rawDate = !empty($game['completed_at']) ? $game['completed_at'] : $game['started_at'];
                                            $formattedDate = !empty($rawDate)
                                                ? date('M j, Y · g:i A', strtotime($rawDate))
                                                : '—';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo escape($game['username']); ?></strong></td>
                                                <td><?php echo escape(formatAdminGameMode($game['game_mode'])); ?></td>
                                                <td class="admin-score"><?php echo (int) $game['score']; ?></td>
                                                <td><?php echo escape($formattedDate); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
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
    <script src="../assets/js/greeting.js"></script>
</body>
</html>
