<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect guests to the login page
if (!isLoggedIn()) {
    redirect('../auth/login.php');
}

$pageTitle = "My Profile - Quizora";
$userId = (int) $_SESSION['user_id'];
$errors = [];
$success = "";
$user = null;

// Load current user profile from the database
try {
    $stmt = $pdo->prepare(
        "SELECT id, username, email, role, created_at
         FROM users
         WHERE id = :id
         LIMIT 1"
    );
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();

    if (!$user) {
        $errors[] = "Account not found.";
    }
} catch (PDOException $e) {
    error_log("Quizora profile load failed: " . $e->getMessage());
    $errors[] = "Unable to load your profile right now. Please try again later.";
}

$username = $user['username'] ?? '';
$email = $user['email'] ?? '';

// Handle profile update form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');

    // Validate username
    if ($username === '') {
        $errors[] = "Username is required.";
    } elseif (strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = "Username must be between 3 and 50 characters.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = "Username can only contain letters, numbers, and underscores.";
    }

    // Validate email
    if ($email === '') {
        $errors[] = "Email is required.";
    } elseif (strlen($email) > 100) {
        $errors[] = "Email must not exceed 100 characters.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    // Check duplicates against other accounts and update profile
    if (empty($errors)) {
        try {
            $checkStmt = $pdo->prepare(
                "SELECT username, email
                 FROM users
                 WHERE (username = :username OR email = :email)
                   AND id <> :id"
            );
            $checkStmt->execute([
                ':username' => $username,
                ':email' => $email,
                ':id' => $userId,
            ]);
            $conflicts = $checkStmt->fetchAll();

            $usernameTaken = false;
            $emailTaken = false;

            foreach ($conflicts as $conflict) {
                if (strcasecmp($conflict['username'], $username) === 0) {
                    $usernameTaken = true;
                }
                if (strcasecmp($conflict['email'], $email) === 0) {
                    $emailTaken = true;
                }
            }

            if ($usernameTaken) {
                $errors[] = "That username is already used by another account.";
            }

            if ($emailTaken) {
                $errors[] = "That email address is already used by another account.";
            }

            if (empty($errors)) {
                $updateStmt = $pdo->prepare(
                    "UPDATE users
                     SET username = :username,
                         email = :email
                     WHERE id = :id"
                );
                $updateStmt->execute([
                    ':username' => $username,
                    ':email' => $email,
                    ':id' => $userId,
                ]);

                // Keep session and displayed profile values in sync
                $_SESSION['username'] = $username;
                $user['username'] = $username;
                $user['email'] = $email;

                $success = "Profile updated successfully!";
            }
        } catch (PDOException $e) {
            error_log("Quizora profile update failed: " . $e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = "That username or email is already used by another account.";
            } else {
                $errors[] = "Something went wrong while updating your profile. Please try again.";
            }
        }
    }
}

$registeredDate = !empty($user['created_at'])
    ? date('F j, Y', strtotime($user['created_at']))
    : '—';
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
        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1.6fr;
            gap: 1.5rem;
            align-items: start;
        }

        .profile-summary-item {
            padding: 0.9rem 0;
            border-bottom: 1px solid var(--border-color);
        }

        .profile-summary-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .profile-summary-label {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--text-muted);
            margin-bottom: 0.25rem;
        }

        .profile-summary-value {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text-main);
            word-break: break-word;
        }

        .profile-form {
            display: flex;
            flex-direction: column;
            gap: 1.15rem;
        }

        .profile-form-group {
            display: flex;
            flex-direction: column;
            gap: 0.45rem;
        }

        .profile-form-group label {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--text-main);
        }

        .profile-form-group input {
            width: 100%;
            padding: 0.78rem 1rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background-color: var(--bg-surface);
            color: var(--text-main);
            font-family: var(--font-sans);
            font-size: 0.95rem;
            outline: none;
            transition: border-color var(--transition), box-shadow var(--transition), background-color var(--transition);
        }

        .profile-form-group input:focus {
            border-color: var(--accent-secondary);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.18);
            background-color: #0f172a;
        }

        .profile-alert {
            padding: 0.85rem 1rem;
            border-radius: var(--radius-md);
            font-size: 0.92rem;
            margin-bottom: 1.25rem;
            line-height: 1.45;
        }

        .profile-alert ul {
            list-style: disc;
            padding-left: 1.25rem;
        }

        .profile-alert-error {
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .profile-alert-success {
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
        }

        .profile-card-title {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        @media (max-width: 900px) {
            .profile-grid {
                grid-template-columns: 1fr;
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
                <a href="profile.php" class="sidebar-link active">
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
                        <span class="welcome-badge">Account Settings</span>
                        <h1>My <span>Profile</span></h1>
                        <p>View your account details and keep your username and email up to date.</p>
                    </div>
                </section>

                <!-- Profile Details & Edit Form -->
                <section class="profile-grid" aria-label="Profile details and update form">
                    <div class="panel-card">
                        <h2 class="profile-card-title">Account Information</h2>

                        <div class="profile-summary-item">
                            <p class="profile-summary-label">Username</p>
                            <p class="profile-summary-value"><?php echo escape($user['username'] ?? '—'); ?></p>
                        </div>

                        <div class="profile-summary-item">
                            <p class="profile-summary-label">Email</p>
                            <p class="profile-summary-value"><?php echo escape($user['email'] ?? '—'); ?></p>
                        </div>

                        <div class="profile-summary-item">
                            <p class="profile-summary-label">Member Since</p>
                            <p class="profile-summary-value"><?php echo escape($registeredDate); ?></p>
                        </div>
                    </div>

                    <div class="panel-card">
                        <h2 class="profile-card-title">Update Profile</h2>

                        <?php if ($success !== ''): ?>
                            <div class="profile-alert profile-alert-success" role="status">
                                <?php echo escape($success); ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($errors)): ?>
                            <div class="profile-alert profile-alert-error" role="alert">
                                <ul>
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo escape($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if ($user): ?>
                            <form class="profile-form" action="" method="POST" autocomplete="off">
                                <div class="profile-form-group">
                                    <label for="username">Username</label>
                                    <input
                                        type="text"
                                        id="username"
                                        name="username"
                                        value="<?php echo escape($username); ?>"
                                        maxlength="50"
                                        required
                                    >
                                </div>

                                <div class="profile-form-group">
                                    <label for="email">Email</label>
                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        value="<?php echo escape($email); ?>"
                                        maxlength="100"
                                        required
                                    >
                                </div>

                                <div>
                                    <button type="submit" class="btn btn-primary">Save Changes</button>
                                </div>
                            </form>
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
