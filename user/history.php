<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "Game History - Quizora";
$userId = (int) $_SESSION['user_id'];
$games = [];
$error = "";

try {
    $stmt = $pdo->prepare(
        "SELECT id, game_mode, score, total_questions, started_at, completed_at
         FROM game_sessions
         WHERE user_id = :user_id
         ORDER BY started_at DESC, id DESC"
    );
    $stmt->execute([':user_id' => $userId]);
    $games = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora game history load failed: " . $e->getMessage());
    $error = "Unable to load your game history right now. Please try again later.";
}

/**
 * Format stored game mode slug into a readable label.
 */
function formatGameMode($mode)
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
        .history-table-wrap {
            overflow-x: auto;
        }

        .history-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }

        .history-table th,
        .history-table td {
            text-align: left;
            padding: 1rem 1.1rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.94rem;
        }

        .history-table th {
            color: var(--text-muted);
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        .history-table tbody tr:last-child td {
            border-bottom: none;
        }

        .history-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .mode-label {
            font-weight: 600;
            color: var(--text-main);
        }

        .score-badge {
            font-weight: 700;
            color: #34d399;
        }

        .status-pill {
            display: inline-block;
            padding: 0.25rem 0.72rem;
            border-radius: 999px;
            font-size: 0.78rem;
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

        .history-error {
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
                <a href="history.php" class="sidebar-link active">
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
                        <span class="welcome-badge">Personal Progress</span>
                        <h1>My Game <span>History</span></h1>
                        <p>Review your past quiz sessions, scores, and completion status.</p>
                    </div>
                    <a href="play.php" class="btn btn-primary">Play a Game</a>
                </section>

                <!-- Game History Table / Empty State -->
                <section aria-labelledby="history-heading">
                    <div class="dash-section-header">
                        <h2 id="history-heading">Recent Sessions</h2>
                    </div>

                    <div class="panel-card">
                        <?php if ($error !== ''): ?>
                            <div class="history-error" role="alert">
                                <?php echo escape($error); ?>
                            </div>
                        <?php elseif (empty($games)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🕹️</div>
                                <h3>No games played yet</h3>
                                <p>Your completed and in-progress quiz sessions will appear here once you play your first round.</p>
                                <div style="margin-top: 1.5rem;">
                                    <a href="play.php" class="btn btn-primary">Start Playing</a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="history-table-wrap">
                                <table class="history-table">
                                    <thead>
                                        <tr>
                                            <th>Game Mode</th>
                                            <th>Score</th>
                                            <th>Total Questions</th>
                                            <th>Date Played</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($games as $game): ?>
                                            <?php
                                            $isCompleted = !empty($game['completed_at']);
                                            $datePlayed = !empty($game['started_at'])
                                                ? date('M j, Y · g:i A', strtotime($game['started_at']))
                                                : '—';
                                            ?>
                                            <tr>
                                                <td class="mode-label"><?php echo escape(formatGameMode($game['game_mode'])); ?></td>
                                                <td class="score-badge"><?php echo (int) $game['score']; ?></td>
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
