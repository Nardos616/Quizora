<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Allow access only to logged-in administrators
if (!isAdmin()) {
    redirect('../auth/login.php');
}

// Initialize CSRF token for all POST forms
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

/**
 * Verify submitted CSRF token safely.
 */
function isValidCsrfToken($token)
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

$pageTitle = "Admin Profile - Quizora";
$adminId = (int) $_SESSION['user_id'];
$profileErrors = [];
$profileSuccess = "";
$passwordErrors = [];
$passwordSuccess = "";
$admin = null;

// Load administrator account from the database
try {
    $stmt = $pdo->prepare(
        "SELECT id, username, email, role, created_at
         FROM users
         WHERE id = :id
           AND role = :role
         LIMIT 1"
    );
    $stmt->execute([
        ':id' => $adminId,
        ':role' => 'admin',
    ]);
    $admin = $stmt->fetch();

    if (!$admin) {
        $profileErrors[] = "Administrator account not found.";
    }
} catch (PDOException $e) {
    error_log("Quizora admin profile load failed: " . $e->getMessage());
    $profileErrors[] = "Unable to load your profile right now. Please try again later.";
}

$username = $admin['username'] ?? '';
$email = $admin['email'] ?? '';

// Handle POST submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $admin) {
    $action = $_POST['action'] ?? '';

    if (!isValidCsrfToken($_POST['csrf_token'] ?? '')) {
        $csrfErr = "Security check failed (invalid CSRF token). Please refresh and try again.";
        if ($action === 'change_password') {
            $passwordErrors[] = $csrfErr;
        } else {
            $profileErrors[] = $csrfErr;
        }
    } elseif ($action === 'update_profile') {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($username === '') {
            $profileErrors[] = "Username is required.";
        } elseif (strlen($username) < 3 || strlen($username) > 50) {
            $profileErrors[] = "Username must be between 3 and 50 characters.";
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $profileErrors[] = "Username can only contain letters, numbers, and underscores.";
        }

        if ($email === '') {
            $profileErrors[] = "Email is required.";
        } elseif (strlen($email) > 100) {
            $profileErrors[] = "Email must not exceed 100 characters.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profileErrors[] = "Please enter a valid email address.";
        }

        if (empty($profileErrors)) {
            try {
                // Check for duplicates against other accounts
                $dupStmt = $pdo->prepare(
                    "SELECT username, email
                     FROM users
                     WHERE (username = :username OR email = :email)
                       AND id <> :id"
                );
                $dupStmt->execute([
                    ':username' => $username,
                    ':email' => $email,
                    ':id' => $adminId,
                ]);
                $conflicts = $dupStmt->fetchAll();

                $usernameTaken = false;
                $emailTaken = false;
                foreach ($conflicts as $row) {
                    if (strcasecmp($row['username'], $username) === 0) {
                        $usernameTaken = true;
                    }
                    if (strcasecmp($row['email'], $email) === 0) {
                        $emailTaken = true;
                    }
                }

                if ($usernameTaken) {
                    $profileErrors[] = "That username is already used by another account.";
                }
                if ($emailTaken) {
                    $profileErrors[] = "That email address is already used by another account.";
                }

                if (empty($profileErrors)) {
                    // Never update the role column from this page
                    $updStmt = $pdo->prepare(
                        "UPDATE users
                         SET username = :username,
                             email = :email
                         WHERE id = :id"
                    );
                    $updStmt->execute([
                        ':username' => $username,
                        ':email' => $email,
                        ':id' => $adminId,
                    ]);

                    // Keep session username in sync
                    $_SESSION['username'] = $username;
                    $admin['username'] = $username;
                    $admin['email'] = $email;

                    $profileSuccess = "Profile updated successfully!";
                }
            } catch (PDOException $e) {
                error_log("Quizora admin profile update failed: " . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $profileErrors[] = "That username or email is already used by another account.";
                } else {
                    $profileErrors[] = "Unable to update your profile right now. Please try again.";
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '') {
            $passwordErrors[] = "Current password is required.";
        }
        if ($newPassword === '') {
            $passwordErrors[] = "New password is required.";
        } elseif (strlen($newPassword) < 6) {
            $passwordErrors[] = "New password must be at least 6 characters long.";
        }
        if ($confirmPassword === '') {
            $passwordErrors[] = "Please confirm your new password.";
        } elseif ($newPassword !== $confirmPassword) {
            $passwordErrors[] = "New password and confirmation do not match.";
        }

        if (empty($passwordErrors)) {
            try {
                $pwStmt = $pdo->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
                $pwStmt->execute([':id' => $adminId]);
                $storedHash = $pwStmt->fetchColumn();

                if (!$storedHash || !password_verify($currentPassword, $storedHash)) {
                    $passwordErrors[] = "Your current password is incorrect.";
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

                    $updPwStmt = $pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
                    $updPwStmt->execute([
                        ':password' => $newHash,
                        ':id' => $adminId,
                    ]);

                    $passwordSuccess = "Password changed successfully!";
                }
            } catch (PDOException $e) {
                error_log("Quizora admin password change failed: " . $e->getMessage());
                $passwordErrors[] = "Unable to change your password right now. Please try again.";
            }
        }
    }
}

$registeredDate = !empty($admin['created_at'])
    ? date('F j, Y', strtotime($admin['created_at']))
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

        .profile-layout {
            display: grid;
            grid-template-columns: 1fr 1.6fr;
            gap: 1.5rem;
            align-items: start;
        }

        .forms-stack {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .summary-item {
            padding: 0.9rem 0;
            border-bottom: 1px solid var(--border-color);
        }

        .summary-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .summary-label {
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--text-muted);
            margin-bottom: 0.25rem;
        }

        .summary-value {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text-main);
            word-break: break-word;
        }

        .card-title {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .profile-form {
            display: flex;
            flex-direction: column;
            gap: 1.1rem;
        }

        .field-group {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
        }

        .field-group label {
            font-size: 0.86rem;
            font-weight: 600;
            color: var(--text-main);
        }

        .field-input {
            width: 100%;
            padding: 0.76rem 1rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background-color: var(--bg-surface);
            color: var(--text-main);
            font-family: var(--font-sans);
            font-size: 0.95rem;
            outline: none;
            transition: border-color var(--transition), box-shadow var(--transition);
        }

        .field-input:focus {
            border-color: var(--accent-secondary);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.18);
        }

        .p-alert {
            padding: 0.85rem 1rem;
            border-radius: var(--radius-md);
            font-size: 0.92rem;
            margin-bottom: 1.15rem;
            line-height: 1.45;
        }

        .p-alert ul {
            list-style: disc;
            padding-left: 1.25rem;
        }

        .p-alert-error {
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .p-alert-success {
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
        }

        @media (max-width: 900px) {
            .profile-layout {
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
                <a href="statistics.php" class="sidebar-link">
                    <span class="sidebar-icon">📈</span>
                    <span>Game Statistics</span>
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
                        <span class="admin-badge">Admin Account</span>
                        <h1>Admin <span>Profile</span></h1>
                        <p>Manage your administrator username, email address, and account password.</p>
                    </div>
                </section>

                <section class="profile-layout" aria-label="Administrator profile settings">
                    <!-- Account Summary -->
                    <div class="panel-card">
                        <h2 class="card-title">Account Summary</h2>

                        <div class="summary-item">
                            <p class="summary-label">Username</p>
                            <p class="summary-value"><?php echo escape($admin['username'] ?? '—'); ?></p>
                        </div>

                        <div class="summary-item">
                            <p class="summary-label">Email</p>
                            <p class="summary-value"><?php echo escape($admin['email'] ?? '—'); ?></p>
                        </div>

                        <div class="summary-item">
                            <p class="summary-label">Role</p>
                            <p class="summary-value">Administrator</p>
                        </div>

                        <div class="summary-item">
                            <p class="summary-label">Member Since</p>
                            <p class="summary-value"><?php echo escape($registeredDate); ?></p>
                        </div>
                    </div>

                    <!-- Forms Column -->
                    <div class="forms-stack">
                        <!-- Update Profile Form -->
                        <div class="panel-card">
                            <h2 class="card-title">Update Profile</h2>

                            <?php if ($profileSuccess !== ''): ?>
                                <div class="p-alert p-alert-success" role="status">
                                    <?php echo escape($profileSuccess); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($profileErrors)): ?>
                                <div class="p-alert p-alert-error" role="alert">
                                    <ul>
                                        <?php foreach ($profileErrors as $err): ?>
                                            <li><?php echo escape($err); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <?php if ($admin): ?>
                                <form action="profile.php" method="POST" class="profile-form" autocomplete="off">
                                    <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                                    <input type="hidden" name="action" value="update_profile">

                                    <div class="field-group">
                                        <label for="username">Username</label>
                                        <input
                                            type="text"
                                            id="username"
                                            name="username"
                                            class="field-input"
                                            value="<?php echo escape($username); ?>"
                                            maxlength="50"
                                            required
                                        >
                                    </div>

                                    <div class="field-group">
                                        <label for="email">Email</label>
                                        <input
                                            type="email"
                                            id="email"
                                            name="email"
                                            class="field-input"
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

                        <!-- Change Password Form -->
                        <div class="panel-card">
                            <h2 class="card-title">Change Password</h2>

                            <?php if ($passwordSuccess !== ''): ?>
                                <div class="p-alert p-alert-success" role="status">
                                    <?php echo escape($passwordSuccess); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($passwordErrors)): ?>
                                <div class="p-alert p-alert-error" role="alert">
                                    <ul>
                                        <?php foreach ($passwordErrors as $err): ?>
                                            <li><?php echo escape($err); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <?php if ($admin): ?>
                                <form action="profile.php" method="POST" class="profile-form" autocomplete="off">
                                    <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                                    <input type="hidden" name="action" value="change_password">

                                    <div class="field-group">
                                        <label for="current_password">Current Password</label>
                                        <input
                                            type="password"
                                            id="current_password"
                                            name="current_password"
                                            class="field-input"
                                            placeholder="Enter your current password"
                                            required
                                        >
                                    </div>

                                    <div class="field-group">
                                        <label for="new_password">New Password</label>
                                        <input
                                            type="password"
                                            id="new_password"
                                            name="new_password"
                                            class="field-input"
                                            placeholder="At least 6 characters"
                                            minlength="6"
                                            required
                                        >
                                    </div>

                                    <div class="field-group">
                                        <label for="confirm_password">Confirm New Password</label>
                                        <input
                                            type="password"
                                            id="confirm_password"
                                            name="confirm_password"
                                            class="field-input"
                                            placeholder="Confirm your new password"
                                            minlength="6"
                                            required
                                        >
                                    </div>

                                    <div>
                                        <button type="submit" class="btn btn-primary">Update Password</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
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
    <script src="../assets/js/password-toggle.js"></script>
</body>
</html>
