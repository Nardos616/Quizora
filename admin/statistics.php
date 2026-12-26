<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Allow access only to logged-in administrators
if (!isAdmin()) {
    redirect('../auth/login.php');
}

$pageTitle = "Game Statistics - Quizora Admin";

$totalCompletedGames = 0;
$totalUsers = 0;
$averageScore = 0.0;
$highestScore = 0;
$modeStats = [];
$mostPopularMode = "—";
$mostPopularCount = 0;
$topPlayers = [];
$recentGames = [];
$dbError = "";

/**
 * Format stored game mode slug into a readable label.
 */
function formatStatMode($mode)
{
    return ucwords(str_replace(['_', '-'], ' ', (string) $mode));
}

try {
    // 1. Total registered users
    $usersStmt = $pdo->prepare("SELECT COUNT(*) FROM users");
    $usersStmt->execute();
    $totalUsers = (int) $usersStmt->fetchColumn();

    // 2. Overall completed game aggregates
    $overallStmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_games,
                COALESCE(AVG(score), 0) AS avg_score,
                COALESCE(MAX(score), 0) AS max_score
         FROM game_sessions
         WHERE completed_at IS NOT NULL"
    );
    $overallStmt->execute();
    $overall = $overallStmt->fetch();

    if ($overall) {
        $totalCompletedGames = (int) $overall['total_games'];
        $averageScore = (float) $overall['avg_score'];
        $highestScore = (int) $overall['max_score'];
    }

    // 3. Games played by each game mode (SQL aggregation)
    $modeStmt = $pdo->prepare(
        "SELECT game_mode,
                COUNT(*) AS games_count,
                COALESCE(AVG(score), 0) AS avg_score,
                COALESCE(MAX(score), 0) AS max_score
         FROM game_sessions
         WHERE completed_at IS NOT NULL
         GROUP BY game_mode
         ORDER BY games_count DESC, game_mode ASC"
    );
    $modeStmt->execute();
    $modeStats = $modeStmt->fetchAll();

    if (!empty($modeStats)) {
        $mostPopularMode = formatStatMode($modeStats[0]['game_mode']);
        $mostPopularCount = (int) $modeStats[0]['games_count'];
    }

    // 4. Top 10 players by highest completed score
    $topStmt = $pdo->prepare(
        "SELECT u.username,
                MAX(gs.score) AS highest_score,
                COUNT(gs.id) AS total_games
         FROM game_sessions gs
         INNER JOIN users u ON gs.user_id = u.id
         WHERE gs.completed_at IS NOT NULL
         GROUP BY u.id, u.username
         ORDER BY highest_score DESC, total_games ASC, u.username ASC
         LIMIT 10"
    );
    $topStmt->execute();
    $topPlayers = $topStmt->fetchAll();

    // 5. Recent completed games
    $recentStmt = $pdo->prepare(
        "SELECT u.username,
                gs.game_mode,
                gs.score,
                gs.completed_at
         FROM game_sessions gs
         INNER JOIN users u ON gs.user_id = u.id
         WHERE gs.completed_at IS NOT NULL
         ORDER BY gs.completed_at DESC, gs.id DESC
         LIMIT 10"
    );
    $recentStmt->execute();
    $recentGames = $recentStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora admin statistics load failed: " . $e->getMessage());
    $dbError = "Unable to load game statistics right now. Please try again later.";
}

$summaryCards = [
    [
        "label" => "Completed Games",
        "value" => (string) $totalCompletedGames,
        "icon" => "🏁"
    ],
    [
        "label" => "Registered Users",
        "value" => (string) $totalUsers,
        "icon" => "👥"
    ],
    [
        "label" => "Average Score",
        "value" => $totalCompletedGames > 0 ? number_format($averageScore, 1) : "0",
        "icon" => "📊"
    ],
    [
        "label" => "Highest Score",
        "value" => (string) $highestScore,
        "icon" => "🏆"
    ],
    [
        "label" => "Most Popular Mode",
        "value" => $mostPopularMode,
        "icon" => "🔥",
        "hint" => $mostPopularCount > 0 ? $mostPopularCount . " completed game(s)" : "No completed games yet"
    ]
];

// Find max mode count for scaling chart bars
$maxModeCount = 0;
foreach ($modeStats as $m) {
    if ((int) $m['games_count'] > $maxModeCount) {
        $maxModeCount = (int) $m['games_count'];
    }
}

$modeBarColors = [
    'classic' => 'linear-gradient(90deg, #7c3aed, #a78bfa)',
    'time_challenge' => 'linear-gradient(90deg, #06b6d4, #22d3ee)',
    'survival' => 'linear-gradient(90deg, #ec4899, #f472b6)',
    'random_mix' => 'linear-gradient(90deg, #f59e0b, #fbbf24)',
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

        .stats-kpi-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 1.15rem;
        }

        .stat-value-sm {
            font-size: 1.25rem;
        }

        .stats-two-col {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            gap: 1.5rem;
            align-items: start;
        }

        .stat-error {
            padding: 0.9rem 1.1rem;
            border-radius: var(--radius-md);
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
            font-size: 0.93rem;
        }

        /* CSS Bar Chart */
        .chart-list {
            display: flex;
            flex-direction: column;
            gap: 1.2rem;
        }

        .chart-row-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 0.45rem;
            font-size: 0.92rem;
        }

        .chart-mode-name {
            font-weight: 700;
            color: var(--text-main);
        }

        .chart-mode-meta {
            font-size: 0.84rem;
            color: var(--text-muted);
        }

        .chart-track {
            width: 100%;
            height: 22px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.06);
            overflow: hidden;
            border: 1px solid var(--border-color);
        }

        .chart-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.5s ease;
            min-width: 6px;
        }

        /* Tables */
        .stat-table-wrap {
            overflow-x: auto;
        }

        .stat-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 440px;
        }

        .stat-table th,
        .stat-table td {
            text-align: left;
            padding: 0.85rem 0.8rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.91rem;
        }

        .stat-table th {
            color: var(--text-muted);
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.7px;
        }

        .stat-table tbody tr:last-child td {
            border-bottom: none;
        }

        .stat-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .score-accent {
            font-weight: 800;
            color: #34d399;
        }

        .rank-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            height: 28px;
            border-radius: 8px;
            font-weight: 800;
            font-size: 0.8rem;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border-color);
        }

        .rank-chip-1 {
            background: rgba(250, 204, 21, 0.18);
            border-color: rgba(250, 204, 21, 0.5);
            color: #fde047;
        }

        .rank-chip-2 {
            background: rgba(203, 213, 225, 0.18);
            border-color: rgba(203, 213, 225, 0.45);
            color: #e2e8f0;
        }

        .rank-chip-3 {
            background: rgba(251, 146, 60, 0.18);
            border-color: rgba(251, 146, 60, 0.5);
            color: #fdba74;
        }

        .panel-title {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 1.1rem;
        }

        @media (max-width: 1280px) {
            .stats-kpi-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 1024px) {
            .stats-two-col {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 720px) {
            .stats-kpi-grid {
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
                <a href="dashboard.php" class="sidebar-link">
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
                <a href="statistics.php" class="sidebar-link active">
                    <span class="sidebar-icon">📈</span>
                    <span>Game Statistics</span>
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
                        <span class="admin-badge">Admin Analytics</span>
                        <h1>Game <span>Statistics</span></h1>
                        <p>Live platform metrics calculated directly from completed Quizora game sessions.</p>
                    </div>
                </section>

                <?php if ($dbError !== ''): ?>
                    <div class="stat-error" role="alert">
                        <?php echo escape($dbError); ?>
                    </div>
                <?php endif; ?>

                <!-- KPI Summary Cards -->
                <section aria-labelledby="kpi-heading">
                    <div class="dash-section-header">
                        <h2 id="kpi-heading">Key Metrics</h2>
                    </div>

                    <div class="stats-kpi-grid">
                        <?php foreach ($summaryCards as $card): ?>
                            <article class="stat-card">
                                <div class="stat-icon"><?php echo $card['icon']; ?></div>
                                <div>
                                    <p class="stat-label"><?php echo escape($card['label']); ?></p>
                                    <p class="stat-value <?php echo ($card['label'] === 'Most Popular Mode') ? 'stat-value-sm' : ''; ?>">
                                        <?php echo escape($card['value']); ?>
                                    </p>
                                    <?php if (!empty($card['hint'])): ?>
                                        <p class="stat-hint"><?php echo escape($card['hint']); ?></p>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Mode Chart + Top 10 Players -->
                <section class="stats-two-col" aria-label="Mode breakdown and leaderboard">
                    <!-- Games Played by Mode Chart -->
                    <div class="panel-card">
                        <h2 class="panel-title">Games Played by Mode</h2>

                        <?php if (empty($modeStats)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">📊</div>
                                <h3>No completed games yet</h3>
                                <p>The game mode chart will populate automatically once players finish games.</p>
                            </div>
                        <?php else: ?>
                            <div class="chart-list" role="img" aria-label="Bar chart of completed games by game mode">
                                <?php foreach ($modeStats as $row): ?>
                                    <?php
                                    $modeKey = strtolower((string) $row['game_mode']);
                                    $count = (int) $row['games_count'];
                                    $barPercent = ($maxModeCount > 0) ? round(($count / $maxModeCount) * 100) : 0;
                                    $sharePercent = ($totalCompletedGames > 0) ? round(($count / $totalCompletedGames) * 100) : 0;
                                    $barColor = $modeBarColors[$modeKey] ?? 'linear-gradient(90deg, #7c3aed, #06b6d4)';
                                    ?>
                                    <div>
                                        <div class="chart-row-head">
                                            <span class="chart-mode-name"><?php echo escape(formatStatMode($modeKey)); ?></span>
                                            <span class="chart-mode-meta">
                                                <strong><?php echo $count; ?></strong> game<?php echo $count === 1 ? '' : 's'; ?>
                                                (<?php echo $sharePercent; ?>%) &middot; Avg: <?php echo number_format((float) $row['avg_score'], 1); ?>
                                            </span>
                                        </div>
                                        <div class="chart-track">
                                            <div class="chart-fill" style="width: <?php echo $barPercent; ?>%; background: <?php echo escape($barColor); ?>;"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Top 10 Players -->
                    <div class="panel-card">
                        <h2 class="panel-title">Top 10 Players</h2>

                        <?php if (empty($topPlayers)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🏆</div>
                                <h3>No leaderboard data yet</h3>
                                <p>Top players will appear here after completed game sessions are recorded.</p>
                            </div>
                        <?php else: ?>
                            <div class="stat-table-wrap">
                                <table class="stat-table">
                                    <thead>
                                        <tr>
                                            <th>Rank</th>
                                            <th>Username</th>
                                            <th>High Score</th>
                                            <th>Games</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($topPlayers as $idx => $player): ?>
                                            <?php
                                            $rank = $idx + 1;
                                            $chipClass = ($rank <= 3) ? 'rank-chip-' . $rank : '';
                                            ?>
                                            <tr>
                                                <td>
                                                    <span class="rank-chip <?php echo escape($chipClass); ?>">#<?php echo $rank; ?></span>
                                                </td>
                                                <td><strong><?php echo escape($player['username']); ?></strong></td>
                                                <td class="score-accent"><?php echo (int) $player['highest_score']; ?></td>
                                                <td><?php echo (int) $player['total_games']; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Recent Completed Games -->
                <section aria-labelledby="recent-completed-heading">
                    <div class="dash-section-header">
                        <h2 id="recent-completed-heading">Recent Completed Games</h2>
                    </div>

                    <div class="panel-card">
                        <?php if (empty($recentGames)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🕹️</div>
                                <h3>No completed games recorded yet</h3>
                                <p>Once players finish Quizora games, their username, mode, score, and completion date will appear here.</p>
                            </div>
                        <?php else: ?>
                            <div class="stat-table-wrap">
                                <table class="stat-table">
                                    <thead>
                                        <tr>
                                            <th>Username</th>
                                            <th>Game Mode</th>
                                            <th>Score</th>
                                            <th>Completed At</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentGames as $game): ?>
                                            <?php
                                            $completedDate = !empty($game['completed_at'])
                                                ? date('M j, Y · g:i A', strtotime($game['completed_at']))
                                                : '—';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo escape($game['username']); ?></strong></td>
                                                <td><?php echo escape(formatStatMode($game['game_mode'])); ?></td>
                                                <td class="score-accent"><?php echo (int) $game['score']; ?></td>
                                                <td><?php echo escape($completedDate); ?></td>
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
