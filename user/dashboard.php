<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Protect this page: redirect unauthenticated users to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "Dashboard - Quizora";
$userId = (int) $_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Player';

$totalCompletedGames = 0;
$highestScore = 0;
$averageScore = 0.0;
$recentGames = [];
$dbError = "";

try {
    // Load summary statistics from completed game sessions
    $statsStmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_games,
                COALESCE(MAX(score), 0) AS highest_score,
                COALESCE(AVG(score), 0) AS average_score
         FROM game_sessions
         WHERE user_id = :user_id
           AND completed_at IS NOT NULL"
    );
    $statsStmt->execute([':user_id' => $userId]);
    $stats = $statsStmt->fetch();

    if ($stats) {
        $totalCompletedGames = (int) $stats['total_games'];
        $highestScore = (int) $stats['highest_score'];
        $averageScore = (float) $stats['average_score'];
    }

    // Load the user's 5 most recent games
    $recentStmt = $pdo->prepare(
        "SELECT id, game_mode, score, total_questions, started_at, completed_at
         FROM game_sessions
         WHERE user_id = :user_id
         ORDER BY started_at DESC, id DESC
         LIMIT 5"
    );
    $recentStmt->execute([':user_id' => $userId]);
    $recentGames = $recentStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora dashboard load failed: " . $e->getMessage());
    $dbError = "Unable to load your latest game statistics right now.";
}

$summaryStats = [
    [
        "label" => "Completed Games",
        "value" => (string) $totalCompletedGames,
        "icon" => "🎮"
    ],
    [
        "label" => "Highest Score",
        "value" => (string) $highestScore,
        "icon" => "🏆"
    ],
    [
        "label" => "Average Score",
        "value" => $totalCompletedGames > 0 ? number_format($averageScore, 1) : "0",
        "icon" => "📈"
    ]
];

$gameModes = [
    [
        "title" => "Classic Mode",
        "icon" => "🎯",
        "class" => "mode-classic",
        "description" => "Answer questions at your own pace and build your knowledge score.",
        "href" => "classic.php",
        "cta" => "Play Now",
        "btnClass" => "btn-primary"
    ],
    [
        "title" => "Time Challenge",
        "icon" => "⏱️",
        "class" => "mode-time",
        "description" => "Beat the clock by answering as many questions as possible before time runs out.",
        "href" => "play.php",
        "cta" => "Coming Soon",
        "btnClass" => "btn-outline"
    ],
    [
        "title" => "Survival Mode",
        "icon" => "🔥",
        "class" => "mode-survival",
        "description" => "Keep your streak alive! Stay sharp and see how long you can last.",
        "href" => "play.php",
        "cta" => "Coming Soon",
        "btnClass" => "btn-outline"
    ],
    [
        "title" => "Random Mix",
        "icon" => "🎲",
        "class" => "mode-random",
        "description" => "Jump into a surprise mix of categories, difficulties, and question types.",
        "href" => "play.php",
        "cta" => "Coming Soon",
        "btnClass" => "btn-outline"
    ]
];

function formatDashboardGameMode($mode)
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
        .recent-table-wrap {
            overflow-x: auto;
        }

        .recent-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 560px;
        }

        .recent-table th,
        .recent-table td {
            text-align: left;
            padding: 0.95rem 1rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.93rem;
        }

        .recent-table th {
            color: var(--text-muted);
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        .recent-table tbody tr:last-child td {
            border-bottom: none;
        }

        .recent-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .recent-score {
            font-weight: 700;
            color: #34d399;
        }

        .status-pill {
            display: inline-block;
            padding: 0.22rem 0.7rem;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
        }

        .status-completed {
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: #6ee7b7;
        }

        .status-progress {
            background: rgba(245, 158, 11, 0.14);
            border: 1px solid rgba(245, 158, 11, 0.4);
            color: #fcd34d;
        }

        .dash-error {
            padding: 0.85rem 1rem;
            border-radius: var(--radius-md);
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
            font-size: 0.92rem;
        }

        .section-link {
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--accent-secondary);
        }

        .section-link:hover {
            text-decoration: underline;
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
                <a href="dashboard.php" class="sidebar-link active">
                    <span class="sidebar-icon">🏠</span>
                    <span>Dashboard</span>
                </a>
                <a href="play.php" class="sidebar-link">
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
                <!-- Welcome Banner -->
                <section class="welcome-banner">
                    <div>
                        <span class="welcome-badge">Player Dashboard</span>
                        <h1 id="dynamicGreeting" data-username="<?php echo escape($username); ?>">Welcome back, <span><?php echo escape($username); ?></span>!</h1>
                        <p>Ready for your next quiz challenge? Pick a mode below and sharpen your skills.</p>
                    </div>
                    <a href="play.php" class="btn btn-primary">Explore Modes</a>
                </section>

                <?php if ($dbError !== ''): ?>
                    <div class="dash-error" role="alert">
                        <?php echo escape($dbError); ?>
                    </div>
                <?php endif; ?>

                <!-- Summary Stats Section (Live Database Values) -->
                <section aria-labelledby="stats-heading">
                    <div class="dash-section-header">
                        <h2 id="stats-heading">Your Overview</h2>
                    </div>

                    <div class="stats-grid">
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

                <!-- Available Game Modes Section -->
                <section id="game-modes" aria-labelledby="modes-heading">
                    <div class="dash-section-header">
                        <h2 id="modes-heading">Available Game Modes</h2>
                        <a href="play.php" class="section-link">View All &rarr;</a>
                    </div>

                    <div class="dash-modes-grid">
                        <?php foreach ($gameModes as $mode): ?>
                            <article class="dash-mode-card <?php echo escape($mode['class']); ?>">
                                <div class="dash-mode-icon"><?php echo $mode['icon']; ?></div>
                                <h3><?php echo escape($mode['title']); ?></h3>
                                <p><?php echo escape($mode['description']); ?></p>
                                <a href="<?php echo escape($mode['href']); ?>" class="btn <?php echo escape($mode['btnClass']); ?> btn-mode">
                                    <?php echo escape($mode['cta']); ?>
                                </a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Recent Games Section -->
                <section aria-labelledby="recent-heading">
                    <div class="dash-section-header">
                        <h2 id="recent-heading">Recent Games</h2>
                        <a href="history.php" class="section-link">View Full History &rarr;</a>
                    </div>

                    <div class="panel-card">
                        <?php if (empty($recentGames)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🕹️</div>
                                <h3>No games played yet</h3>
                                <p>Start a Classic Mode round to begin building your quiz history and stats.</p>
                                <div style="margin-top: 1.5rem;">
                                    <a href="classic.php" class="btn btn-primary">Play Classic Mode</a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="recent-table-wrap">
                                <table class="recent-table">
                                    <thead>
                                        <tr>
                                            <th>Game Mode</th>
                                            <th>Score</th>
                                            <th>Questions</th>
                                            <th>Date Played</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentGames as $game): ?>
                                            <?php
                                            $isCompleted = !empty($game['completed_at']);
                                            $datePlayed = !empty($game['started_at'])
                                                ? date('M j, Y · g:i A', strtotime($game['started_at']))
                                                : '—';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo escape(formatDashboardGameMode($game['game_mode'])); ?></strong></td>
                                                <td class="recent-score"><?php echo (int) $game['score']; ?></td>
                                                <td><?php echo (int) $game['total_questions']; ?></td>
                                                <td><?php echo escape($datePlayed); ?></td>
                                                <td>
                                                    <span class="status-pill <?php echo $isCompleted ? 'status-completed' : 'status-progress'; ?>">
                                                        <?php echo $isCompleted ? 'Completed' : 'In Progress'; ?>
                                                    </span>
                                                </td>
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
    <script src="../assets/js/greeting.js"></script>
</body>
</html>
