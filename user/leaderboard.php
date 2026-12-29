<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "Leaderboard - Quizora";
$currentUserId = (int) $_SESSION['user_id'];
$players = [];
$error = "";

try {
    $stmt = $pdo->prepare(
        "SELECT u.id AS user_id,
                u.username,
                MAX(gs.score) AS highest_score,
                COUNT(gs.id) AS total_games
         FROM game_sessions gs
         INNER JOIN users u ON gs.user_id = u.id
         WHERE gs.completed_at IS NOT NULL
         GROUP BY u.id, u.username
         ORDER BY highest_score DESC, total_games ASC, u.username ASC
         LIMIT 10"
    );
    $stmt->execute();
    $players = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora leaderboard load failed: " . $e->getMessage());
    $error = "Unable to load the leaderboard right now. Please try again later.";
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
        .leaderboard-table-wrap {
            overflow-x: auto;
        }

        .leaderboard-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 540px;
        }

        .leaderboard-table th,
        .leaderboard-table td {
            text-align: left;
            padding: 1rem 1.1rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.95rem;
        }

        .leaderboard-table th {
            color: var(--text-muted);
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        .leaderboard-table tbody tr:last-child td {
            border-bottom: none;
        }

        .leaderboard-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .leaderboard-table tbody tr.current-user-row {
            background: linear-gradient(90deg, rgba(124, 58, 237, 0.22), rgba(6, 182, 212, 0.12));
            box-shadow: inset 3px 0 0 var(--accent-secondary);
        }

        .rank-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            height: 34px;
            border-radius: 10px;
            font-weight: 800;
            font-size: 0.9rem;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border-color);
            color: var(--text-main);
        }

        .rank-1 {
            background: rgba(250, 204, 21, 0.18);
            border-color: rgba(250, 204, 21, 0.5);
            color: #fde047;
        }

        .rank-2 {
            background: rgba(203, 213, 225, 0.18);
            border-color: rgba(203, 213, 225, 0.45);
            color: #e2e8f0;
        }

        .rank-3 {
            background: rgba(251, 146, 60, 0.18);
            border-color: rgba(251, 146, 60, 0.5);
            color: #fdba74;
        }

        .player-cell {
            font-weight: 600;
            color: var(--text-main);
        }

        .you-badge {
            display: inline-block;
            margin-left: 0.5rem;
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            background: rgba(6, 182, 212, 0.2);
            border: 1px solid rgba(6, 182, 212, 0.45);
            color: #67e8f9;
        }

        .score-badge {
            font-weight: 800;
            color: #34d399;
        }

        .leaderboard-error {
            padding: 0.9rem 1rem;
            border-radius: var(--radius-md);
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
            font-size: 0.93rem;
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
                <a href="play.php" class="sidebar-link">
                    <span class="sidebar-icon">🎮</span>
                    <span>Play Games</span>
                </a>
                <a href="history.php" class="sidebar-link">
                    <span class="sidebar-icon">🕒</span>
                    <span>Game History</span>
                </a>
                <a href="leaderboard.php" class="sidebar-link active">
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
                        <span class="welcome-badge">Top Players</span>
                        <h1>Global <span>Leaderboard</span></h1>
                        <p>See the top 10 Quizora players ranked by their highest completed game score.</p>
                    </div>
                    <a href="play.php" class="btn btn-primary">Climb the Ranks</a>
                </section>

                <!-- Leaderboard Table / Empty State -->
                <section aria-labelledby="leaderboard-heading">
                    <div class="dash-section-header">
                        <h2 id="leaderboard-heading">Top 10 Players</h2>
                    </div>

                    <div class="panel-card">
                        <?php if ($error !== ''): ?>
                            <div class="leaderboard-error" role="alert">
                                <?php echo escape($error); ?>
                            </div>
                        <?php elseif (empty($players)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🏆</div>
                                <h3>No completed games yet</h3>
                                <p>Be the first player on the leaderboard! Finish a quiz session to claim the #1 spot.</p>
                                <div style="margin-top: 1.5rem;">
                                    <a href="play.php" class="btn btn-primary">Play Now</a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="leaderboard-table-wrap">
                                <table class="leaderboard-table">
                                    <thead>
                                        <tr>
                                            <th>Rank</th>
                                            <th>Player</th>
                                            <th>Highest Score</th>
                                            <th>Total Games</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($players as $index => $player): ?>
                                            <?php
                                            $rank = $index + 1;
                                            $isCurrentUser = ((int) $player['user_id'] === $currentUserId);
                                            $rankClass = ($rank <= 3) ? 'rank-' . $rank : '';
                                            ?>
                                            <tr class="<?php echo $isCurrentUser ? 'current-user-row' : ''; ?>">
                                                <td>
                                                    <span class="rank-badge <?php echo escape($rankClass); ?>">
                                                        #<?php echo $rank; ?>
                                                    </span>
                                                </td>
                                                <td class="player-cell">
                                                    <?php echo escape($player['username']); ?>
                                                    <?php if ($isCurrentUser): ?>
                                                        <span class="you-badge">You</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="score-badge"><?php echo (int) $player['highest_score']; ?></td>
                                                <td><?php echo (int) $player['total_games']; ?></td>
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
</body>
</html>
