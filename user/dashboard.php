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
$totalCategories = 0;
$categoriesWithCounts = [];
$performanceStats = [];
$loginStreak = 0;
$recentGames = [];
$dbError = "";

try {
    // Load the user's current login streak (isolated so stats still load if migration isn't run yet)
    $streakStmt = $pdo->prepare("SELECT login_streak FROM users WHERE id = :user_id LIMIT 1");
    $streakStmt->execute([':user_id' => $userId]);
    $loginStreak = (int) $streakStmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Quizora streak load failed: " . $e->getMessage());
}

// Determine an encouraging message for the current streak
if ($loginStreak >= 30) {
    $streakMessage = "Legendary dedication! A full month of daily logins!";
} elseif ($loginStreak >= 14) {
    $streakMessage = "Two-week milestone reached! You're unstoppable!";
} elseif ($loginStreak >= 7) {
    $streakMessage = "7-day milestone unlocked! Keep the momentum alive!";
} elseif ($loginStreak >= 3) {
    $streakMessage = "Awesome consistency! You're building a strong habit!";
} elseif ($loginStreak >= 1) {
    $streakMessage = "Great start! Log in again tomorrow to keep your streak going!";
} else {
    $streakMessage = "Log in daily to build your Quizora streak!";
}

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

    // Load available categories with active question counts
    $catStmt = $pdo->prepare(
        "SELECT c.id,
                c.name,
                c.description,
                COUNT(q.id) AS active_questions
         FROM categories c
         LEFT JOIN questions q ON q.category_id = c.id AND q.is_active = 1
         GROUP BY c.id, c.name, c.description
         ORDER BY c.name ASC"
    );
    $catStmt->execute();
    $categoriesWithCounts = $catStmt->fetchAll();
    $totalCategories = count($categoriesWithCounts);

    // Load personal performance breakdown by game mode
    $perfStmt = $pdo->prepare(
        "SELECT game_mode,
                COUNT(*) AS games_count,
                COALESCE(AVG(score), 0) AS avg_score,
                COALESCE(MAX(score), 0) AS best_score
         FROM game_sessions
         WHERE user_id = :user_id
           AND completed_at IS NOT NULL
         GROUP BY game_mode
         ORDER BY avg_score DESC"
    );
    $perfStmt->execute([':user_id' => $userId]);
    $performanceStats = $perfStmt->fetchAll();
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
        "label" => "Average Score",
        "value" => $totalCompletedGames > 0 ? number_format($averageScore, 1) : "0",
        "icon" => "📈"
    ],
    [
        "label" => "Best Score",
        "value" => (string) $highestScore,
        "icon" => "🏆"
    ],
    [
        "label" => "Quiz Categories",
        "value" => (string) $totalCategories,
        "icon" => "🗂️"
    ]
];

$maxPerfScore = 0.0;
foreach ($performanceStats as $pRow) {
    if ((float) $pRow['avg_score'] > $maxPerfScore) {
        $maxPerfScore = (float) $pRow['avg_score'];
    }
}

$perfBarColors = [
    'classic' => 'linear-gradient(90deg, #7c3aed, #a78bfa)',
    'time_challenge' => 'linear-gradient(90deg, #06b6d4, #22d3ee)',
    'survival' => 'linear-gradient(90deg, #ec4899, #f472b6)',
    'random_mix' => 'linear-gradient(90deg, #f59e0b, #fbbf24)',
];

$currentDateLabel = date('l, F j, Y');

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
        "href" => "time_challenge.php",
        "cta" => "Play Now",
        "btnClass" => "btn-primary"
    ],
    [
        "title" => "Survival Mode",
        "icon" => "🔥",
        "class" => "mode-survival",
        "description" => "Keep your streak alive! Stay sharp and see how long you can last.",
        "href" => "survival.php",
        "cta" => "Play Now",
        "btnClass" => "btn-primary"
    ],
    [
        "title" => "Random Mix",
        "icon" => "🎲",
        "class" => "mode-random",
        "description" => "Jump into a surprise mix of categories, difficulties, and question types.",
        "href" => "random_mix.php",
        "cta" => "Play Now",
        "btnClass" => "btn-primary"
    ]
];

function formatDashboardGameMode($mode)
{
    return ucwords(str_replace(['_', '-'], ' ', (string) $mode));
}

// Motivational quotes for the Quote of the Day card (no database or API)
$motivationalQuotes = [
    ["text" => "Small progress each day adds up to big results.", "author" => "Satya Nani"],
    ["text" => "The expert in anything was once a beginner.", "author" => "Helen Hayes"],
    ["text" => "It always seems impossible until it's done.", "author" => "Nelson Mandela"],
    ["text" => "Success is the sum of small efforts repeated day in and day out.", "author" => "Robert Collier"],
    ["text" => "Knowledge is power. Information is liberating.", "author" => "Kofi Annan"],
    ["text" => "Stay curious, keep learning, and never stop growing.", "author" => "Quizora"],
    ["text" => "Every mistake is a lesson waiting to level you up.", "author" => "Quizora"],
    ["text" => "Believe you can and you're halfway there.", "author" => "Theodore Roosevelt"],
    ["text" => "The only way to do great work is to love what you do.", "author" => "Steve Jobs"],
    ["text" => "Don't watch the clock; do what it does. Keep going.", "author" => "Sam Levenson"],
    ["text" => "Your mind is a muscle — challenge it every day.", "author" => "Quizora"],
    ["text" => "Learning never exhausts the mind.", "author" => "Leonardo da Vinci"],
    ["text" => "Start where you are. Use what you have. Do what you can.", "author" => "Arthur Ashe"],
    ["text" => "Great things never come from comfort zones.", "author" => "Roy T. Bennett"],
    ["text" => "Push yourself, because no one else is going to do it for you.", "author" => "Quizora"],
    ["text" => "A sharp mind turns every challenge into an opportunity.", "author" => "Quizora"],
];
$quoteOfTheDay = $motivationalQuotes[array_rand($motivationalQuotes)];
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

        /* Quote of the Day Card */
        .quote-card {
            position: relative;
            background: linear-gradient(135deg, rgba(124, 58, 237, 0.14), rgba(6, 182, 212, 0.08)), var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 1.5rem 1.75rem 1.5rem 2rem;
            overflow: hidden;
            display: flex;
            align-items: flex-start;
            gap: 1.15rem;
            animation: quoteFadeIn 0.6s ease both;
        }

        .quote-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            bottom: 0;
            width: 4px;
            background: linear-gradient(180deg, var(--accent-primary), var(--accent-secondary));
        }

        .quote-icon {
            width: 44px;
            height: 44px;
            flex-shrink: 0;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            background: rgba(124, 58, 237, 0.2);
            border: 1px solid rgba(167, 139, 250, 0.35);
        }

        .quote-label {
            display: inline-block;
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.1px;
            color: var(--accent-secondary);
            margin-bottom: 0.4rem;
        }

        .quote-text {
            font-size: 1.05rem;
            font-weight: 600;
            line-height: 1.5;
            color: var(--text-main);
            margin-bottom: 0.4rem;
        }

        .quote-author {
            font-size: 0.88rem;
            color: var(--text-muted);
            font-style: italic;
        }

        @keyframes quoteFadeIn {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 600px) {
            .quote-card {
                padding: 1.25rem 1.25rem 1.25rem 1.5rem;
                gap: 0.9rem;
            }

            .quote-text {
                font-size: 0.96rem;
            }
        }

        /* Daily Login Streak Card */
        .streak-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1.25rem;
            flex-wrap: wrap;
            background:
                radial-gradient(circle at 12% 50%, rgba(249, 115, 22, 0.2), transparent 55%),
                var(--bg-card);
            border: 1px solid rgba(249, 115, 22, 0.35);
            border-radius: var(--radius-lg);
            padding: 1.35rem 1.75rem;
        }

        .streak-main {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .streak-icon {
            width: 52px;
            height: 52px;
            flex-shrink: 0;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.65rem;
            background: rgba(249, 115, 22, 0.18);
            border: 1px solid rgba(251, 146, 60, 0.45);
        }

        .streak-title {
            font-size: 1.3rem;
            font-weight: 800;
            color: #fdba74;
            line-height: 1.2;
        }

        .streak-message {
            font-size: 0.9rem;
            color: var(--text-muted);
            margin-top: 0.25rem;
        }

        .streak-badge {
            padding: 0.35rem 0.9rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            background: rgba(249, 115, 22, 0.16);
            border: 1px solid rgba(251, 146, 60, 0.42);
            color: #fed7aa;
        }

        @media (max-width: 600px) {
            .streak-card {
                padding: 1.2rem;
            }

            .streak-title {
                font-size: 1.15rem;
            }
        }

        /* 4-Column Overview Grid */
        .stats-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.15rem;
        }

        .welcome-date {
            display: inline-block;
            margin-top: 0.55rem;
            font-size: 0.84rem;
            font-weight: 600;
            color: var(--accent-secondary);
        }

        /* Quick Actions */
        .quick-actions {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            flex-wrap: wrap;
        }

        /* Quiz Categories Grid */
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.15rem;
        }

        .category-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 0.55rem;
            transition: transform var(--transition), border-color var(--transition), box-shadow var(--transition);
        }

        .category-card:hover {
            transform: translateY(-4px);
            border-color: rgba(6, 182, 212, 0.55);
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.3);
        }

        .category-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .category-card h3 {
            font-size: 1.02rem;
            font-weight: 700;
            color: var(--text-main);
        }

        .category-count {
            font-size: 0.74rem;
            font-weight: 700;
            padding: 0.2rem 0.6rem;
            border-radius: 999px;
            white-space: nowrap;
            background: rgba(6, 182, 212, 0.14);
            border: 1px solid rgba(6, 182, 212, 0.38);
            color: #67e8f9;
        }

        .category-card p {
            font-size: 0.86rem;
            color: var(--text-muted);
            line-height: 1.4;
        }

        /* Performance Overview Chart */
        .perf-list {
            display: flex;
            flex-direction: column;
            gap: 1.1rem;
        }

        .perf-row-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 0.45rem;
            font-size: 0.92rem;
            flex-wrap: wrap;
        }

        .perf-mode-name {
            font-weight: 700;
            color: var(--text-main);
        }

        .perf-mode-meta {
            font-size: 0.84rem;
            color: var(--text-muted);
        }

        .perf-track {
            width: 100%;
            height: 18px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border-color);
            overflow: hidden;
        }

        .perf-fill {
            height: 100%;
            border-radius: 999px;
            min-width: 8px;
            transition: width 0.5s ease;
        }

        @media (max-width: 1100px) {
            .stats-grid-4,
            .categories-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .stats-grid-4,
            .categories-grid {
                grid-template-columns: 1fr;
            }

            .quick-actions .btn {
                flex: 1 1 140px;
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
                        <p>Ready for your next quiz challenge? Pick a mode or category below and sharpen your skills.</p>
                        <span class="welcome-date">📅 <?php echo escape($currentDateLabel); ?></span>
                    </div>
                    <a href="play.php" class="btn btn-primary">Explore Modes</a>
                </section>

                <!-- Quick Actions -->
                <section class="quick-actions" aria-label="Quick actions">
                    <a href="classic.php" class="btn btn-primary">🎯 Start Quiz</a>
                    <a href="#quiz-categories" class="btn btn-outline">🗂️ Explore Categories</a>
                    <a href="history.php" class="btn btn-outline">🕒 Quiz History</a>
                    <a href="leaderboard.php" class="btn btn-outline">🏆 Leaderboard</a>
                </section>

                <!-- Daily Login Streak Card -->
                <section class="streak-card" aria-label="Daily login streak">
                    <div class="streak-main">
                        <div class="streak-icon" aria-hidden="true">🔥</div>
                        <div>
                            <h2 class="streak-title">
                                <?php echo $loginStreak; ?> Day Streak!
                            </h2>
                            <p class="streak-message"><?php echo escape($streakMessage); ?></p>
                        </div>
                    </div>
                    <?php if ($loginStreak >= 3): ?>
                        <span class="streak-badge">Milestone Active</span>
                    <?php else: ?>
                        <span class="streak-badge">Daily Streak</span>
                    <?php endif; ?>
                </section>

                <!-- Random Quote of the Day -->
                <section class="quote-card" aria-label="Quote of the day">
                    <div class="quote-icon" aria-hidden="true">💡</div>
                    <div>
                        <span class="quote-label">Quote of the Day</span>
                        <blockquote class="quote-text">&ldquo;<?php echo escape($quoteOfTheDay['text']); ?>&rdquo;</blockquote>
                        <p class="quote-author">&mdash; <?php echo escape($quoteOfTheDay['author']); ?></p>
                    </div>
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

                    <div class="stats-grid-4">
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

                <!-- Quiz Categories Section -->
                <section id="quiz-categories" aria-labelledby="categories-heading">
                    <div class="dash-section-header">
                        <h2 id="categories-heading">Quiz Categories</h2>
                        <a href="play.php" class="section-link">Filter &amp; Play &rarr;</a>
                    </div>

                    <?php if (empty($categoriesWithCounts)): ?>
                        <div class="panel-card">
                            <div class="empty-state">
                                <div class="empty-state-icon">🗂️</div>
                                <h3>No categories available yet</h3>
                                <p>Quiz categories will appear here once they are added by an administrator.</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="categories-grid">
                            <?php foreach ($categoriesWithCounts as $cat): ?>
                                <?php $qCount = (int) $cat['active_questions']; ?>
                                <a href="play.php?category_id=<?php echo (int) $cat['id']; ?>" class="category-card">
                                    <div class="category-card-top">
                                        <h3><?php echo escape($cat['name']); ?></h3>
                                        <span class="category-count"><?php echo $qCount; ?> Q<?php echo $qCount === 1 ? '' : 's'; ?></span>
                                    </div>
                                    <p><?php echo escape(!empty($cat['description']) ? $cat['description'] : 'Test your knowledge in ' . $cat['name'] . '.'); ?></p>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Performance Overview Section -->
                <section aria-labelledby="perf-heading">
                    <div class="dash-section-header">
                        <h2 id="perf-heading">Performance Overview</h2>
                    </div>

                    <div class="panel-card">
                        <?php if (empty($performanceStats)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">📊</div>
                                <h3>Not enough data yet</h3>
                                <p>Complete your first quiz to unlock your personal performance breakdown across game modes.</p>
                                <div style="margin-top: 1.35rem;">
                                    <a href="classic.php" class="btn btn-primary">Start Your First Quiz</a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="perf-list" role="img" aria-label="Average score by game mode">
                                <?php foreach ($performanceStats as $row): ?>
                                    <?php
                                    $modeKey = strtolower((string) $row['game_mode']);
                                    $avgVal = (float) $row['avg_score'];
                                    $barWidth = ($maxPerfScore > 0) ? round(($avgVal / $maxPerfScore) * 100) : 0;
                                    $barColor = $perfBarColors[$modeKey] ?? 'linear-gradient(90deg, #7c3aed, #06b6d4)';
                                    ?>
                                    <div>
                                        <div class="perf-row-head">
                                            <span class="perf-mode-name"><?php echo escape(formatDashboardGameMode($modeKey)); ?></span>
                                            <span class="perf-mode-meta">
                                                Avg: <strong><?php echo number_format($avgVal, 1); ?></strong>
                                                &middot; Best: <?php echo (int) $row['best_score']; ?>
                                                &middot; <?php echo (int) $row['games_count']; ?> game<?php echo ((int) $row['games_count'] === 1) ? '' : 's'; ?>
                                            </span>
                                        </div>
                                        <div class="perf-track">
                                            <div class="perf-fill" style="width: <?php echo $barWidth; ?>%; background: <?php echo escape($barColor); ?>;"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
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
