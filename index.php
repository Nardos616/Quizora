<?php
$pageTitle = "Quizora - Play & Challenge";

$gameModes = [
    [
        "title" => "Classic",
        "icon" => "🎯",
        "class" => "mode-classic",
        "tag" => "Steady Pace",
        "description" => "Answer questions at your own pace, earn points for every correct answer, and test your knowledge across topics."
    ],
    [
        "title" => "Time Challenge",
        "icon" => "⏱️",
        "class" => "mode-time",
        "tag" => "Beat the Clock",
        "description" => "Race against the timer to answer as many questions as possible before time runs out."
    ],
    [
        "title" => "Survival",
        "icon" => "🔥",
        "class" => "mode-survival",
        "tag" => "High Stakes",
        "description" => "Keep your streak alive! One wrong move could cost you a life, so stay sharp and aim for a high score."
    ],
    [
        "title" => "Random Mix",
        "icon" => "🎲",
        "class" => "mode-random",
        "tag" => "Unpredictable",
        "description" => "Jump into an exciting blend of surprise categories, difficulties, and question formats every round."
    ]
];

$features = [
    [
        "title" => "Multiple Question Types",
        "icon" => "🧩",
        "description" => "Enjoy variety with multiple-choice, true/false, and more engaging quiz formats."
    ],
    [
        "title" => "Score Tracking",
        "icon" => "📈",
        "description" => "Watch your points climb in real time and measure how your accuracy improves every session."
    ],
    [
        "title" => "Personal Game History",
        "icon" => "🕒",
        "description" => "Review past matches, compare your scores, and track your progress across every mode."
    ],
    [
        "title" => "Leaderboard",
        "icon" => "🏆",
        "description" => "Climb the ranks, compete with other players, and claim your spot at the top."
    ]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/landing.css">
</head>
<body>
    <!-- Navigation Bar -->
    <header class="navbar">
        <div class="container nav-container">
            <a href="#home" class="logo">
                <span class="logo-icon">Q</span>
                <span class="logo-text">Quiz<span>ora</span></span>
            </a>

            <button class="menu-toggle" id="menuToggle" aria-label="Toggle menu" aria-expanded="false">&#9776;</button>

            <nav class="nav-menu" id="navMenu">
                <ul class="nav-links">
                    <li><a href="#home">Home</a></li>
                    <li><a href="#about">About</a></li>
                </ul>
                <div class="nav-actions">
                    <!-- Placeholder links until auth pages are implemented -->
                    <a href="#home" class="btn btn-outline">Login</a>
                    <a href="#home" class="btn btn-primary">Register</a>
                </div>
            </nav>
        </div>
    </header>

    <main>
        <!-- Hero Section -->
        <section class="hero" id="home">
            <div class="container hero-content">
                <span class="hero-badge">Next-Level Quiz Gaming</span>
                <h1>Challenge Your Mind. <span class="highlight">Play for Fun.</span></h1>
                <p>Quizora is a fun quiz gaming platform where you can test your knowledge, explore exciting game modes, track your scores, and rise up the leaderboard.</p>
                <div class="hero-buttons">
                    <a href="#modes" class="btn btn-primary btn-lg">Play Now</a>
                    <a href="#about" class="btn btn-outline btn-lg">Explore Features</a>
                </div>
            </div>
        </section>

        <!-- Game Modes Section -->
        <section class="section" id="modes">
            <div class="container">
                <div class="section-header">
                    <span class="section-tag">Game Modes</span>
                    <h2>Choose Your Challenge</h2>
                    <p>Pick a mode that fits your mood — from relaxed trivia rounds to fast-paced survival runs.</p>
                </div>

                <div class="modes-grid">
                    <?php foreach ($gameModes as $mode): ?>
                        <article class="mode-card <?php echo htmlspecialchars($mode['class']); ?>">
                            <div class="mode-icon"><?php echo $mode['icon']; ?></div>
                            <h3><?php echo htmlspecialchars($mode['title']); ?></h3>
                            <p><?php echo htmlspecialchars($mode['description']); ?></p>
                            <span class="mode-badge"><?php echo htmlspecialchars($mode['tag']); ?></span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- Features Section -->
        <section class="section section-alt" id="about">
            <div class="container">
                <div class="section-header">
                    <span class="section-tag">About Quizora</span>
                    <h2>Built for Curious Players</h2>
                    <p>Everything you need for an exciting, rewarding quiz experience in one sleek platform.</p>
                </div>

                <div class="features-grid">
                    <?php foreach ($features as $feature): ?>
                        <article class="feature-card">
                            <div class="feature-icon"><?php echo $feature['icon']; ?></div>
                            <div>
                                <h3><?php echo htmlspecialchars($feature['title']); ?></h3>
                                <p><?php echo htmlspecialchars($feature['description']); ?></p>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-brand">
                    <a href="#home" class="logo">
                        <span class="logo-icon">Q</span>
                        <span class="logo-text">Quiz<span>ora</span></span>
                    </a>
                    <p>Play, challenge yourself, and have fun across multiple quiz game modes built for players everywhere.</p>
                </div>

                <div class="footer-links">
                    <a href="#home">Home</a>
                    <a href="#modes">Game Modes</a>
                    <a href="#about">About</a>
                </div>
            </div>

            <div class="footer-bottom">
                <p>&copy; <?php echo date("Y"); ?> Quizora. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script src="assets/js/script.js"></script>
</body>
</html>
