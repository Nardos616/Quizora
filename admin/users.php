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

$pageTitle = "Manage Users - Quizora Admin";
$currentAdminId = (int) $_SESSION['user_id'];
$allowedRoles = ['admin', 'user'];
$errors = [];
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);
if ($flashError !== '') {
    $errors[] = $flashError;
}

// ==========================================
// Handle POST Actions (with CSRF protection)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!isValidCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Security check failed (invalid CSRF token). Please refresh and try again.";
    } elseif ($action === 'change_role') {
        $targetUserId = (int) ($_POST['user_id'] ?? 0);
        $newRole = strtolower(trim($_POST['role'] ?? ''));

        if ($targetUserId <= 0 || !in_array($newRole, $allowedRoles, true)) {
            $errors[] = "Invalid user or role selected.";
        } elseif ($targetUserId === $currentAdminId && $newRole !== 'admin') {
            $errors[] = "You cannot remove your own admin privileges.";
        } else {
            try {
                $checkStmt = $pdo->prepare("SELECT id, username, role FROM users WHERE id = :id LIMIT 1");
                $checkStmt->execute([':id' => $targetUserId]);
                $targetUser = $checkStmt->fetch();

                if (!$targetUser) {
                    $errors[] = "User not found.";
                } elseif ($targetUser['role'] === $newRole) {
                    $_SESSION['flash_success'] = "No change needed — " . $targetUser['username'] . " already has the " . $newRole . " role.";
                    redirect('users.php');
                } else {
                    $updStmt = $pdo->prepare("UPDATE users SET role = :role WHERE id = :id");
                    $updStmt->execute([
                        ':role' => $newRole,
                        ':id' => $targetUserId,
                    ]);

                    $_SESSION['flash_success'] = "Updated " . $targetUser['username'] . "'s role to " . ucfirst($newRole) . ".";
                    redirect('users.php');
                }
            } catch (PDOException $e) {
                error_log("Quizora change user role failed: " . $e->getMessage());
                $errors[] = "Unable to update the user's role right now. Please try again.";
            }
        }
    } elseif ($action === 'delete_user') {
        $targetUserId = (int) ($_POST['user_id'] ?? 0);

        if ($targetUserId <= 0) {
            $errors[] = "Invalid user ID.";
        } elseif ($targetUserId === $currentAdminId) {
            $errors[] = "You cannot delete your own administrator account while logged in.";
        } else {
            try {
                $checkStmt = $pdo->prepare("SELECT id, username FROM users WHERE id = :id LIMIT 1");
                $checkStmt->execute([':id' => $targetUserId]);
                $targetUser = $checkStmt->fetch();

                if (!$targetUser) {
                    $errors[] = "User not found.";
                } else {
                    // Delete user inside a transaction (game_sessions and session_answers cascade via FK)
                    $pdo->beginTransaction();

                    $delStmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
                    $delStmt->execute([':id' => $targetUserId]);

                    $pdo->commit();

                    $_SESSION['flash_success'] = "User \"" . $targetUser['username'] . "\" and their associated game records were deleted.";
                    redirect('users.php');
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Quizora delete user failed: " . $e->getMessage());
                $errors[] = "Unable to delete this user right now. Please try again.";
            }
        }
    }
}

// ==========================================
// Search & Role Filter
// ==========================================
$search = trim($_GET['search'] ?? '');
$filterRole = strtolower(trim($_GET['role'] ?? ''));
if (!in_array($filterRole, $allowedRoles, true)) {
    $filterRole = '';
}

$users = [];
try {
    $sql = "SELECT u.id,
                   u.username,
                   u.email,
                   u.role,
                   u.created_at,
                   COUNT(gs.id) AS games_count
            FROM users u
            LEFT JOIN game_sessions gs ON gs.user_id = u.id
            WHERE 1=1";
    $params = [];

    if ($search !== '') {
        $sql .= " AND (u.username LIKE :search_user OR u.email LIKE :search_email)";
        $like = '%' . $search . '%';
        $params[':search_user'] = $like;
        $params[':search_email'] = $like;
    }

    if ($filterRole !== '') {
        $sql .= " AND u.role = :role";
        $params[':role'] = $filterRole;
    }

    $sql .= " GROUP BY u.id, u.username, u.email, u.role, u.created_at
              ORDER BY u.id ASC";

    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);
    $users = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora users list load failed: " . $e->getMessage());
    $errors[] = "Unable to load users right now.";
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

        .u-alert {
            padding: 0.9rem 1.1rem;
            border-radius: var(--radius-md);
            font-size: 0.92rem;
            line-height: 1.45;
        }

        .u-alert ul {
            list-style: disc;
            padding-left: 1.25rem;
        }

        .u-alert-error {
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .u-alert-success {
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
        }

        .filter-bar {
            display: grid;
            grid-template-columns: 2fr 1fr auto;
            gap: 0.85rem;
            align-items: end;
        }

        .field-group {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
        }

        .field-group label {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--text-muted);
        }

        .field-input,
        .field-select {
            width: 100%;
            padding: 0.72rem 0.9rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background-color: var(--bg-surface);
            color: var(--text-main);
            font-family: var(--font-sans);
            font-size: 0.93rem;
            outline: none;
            transition: border-color var(--transition), box-shadow var(--transition);
        }

        .field-input:focus,
        .field-select:focus {
            border-color: var(--accent-secondary);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.18);
        }

        .form-actions {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .u-table-wrap {
            overflow-x: auto;
        }

        .u-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 780px;
        }

        .u-table th,
        .u-table td {
            text-align: left;
            padding: 0.95rem 0.85rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.92rem;
            vertical-align: middle;
        }

        .u-table th {
            color: var(--text-muted);
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.7px;
        }

        .u-table tbody tr:last-child td {
            border-bottom: none;
        }

        .u-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .u-table tbody tr.self-row {
            background: rgba(124, 58, 237, 0.1);
        }

        .role-pill {
            display: inline-block;
            padding: 0.22rem 0.7rem;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .role-admin {
            background: rgba(236, 72, 153, 0.18);
            border: 1px solid rgba(236, 72, 153, 0.45);
            color: #f9a8d4;
        }

        .role-user {
            background: rgba(6, 182, 212, 0.14);
            border: 1px solid rgba(6, 182, 212, 0.38);
            color: #67e8f9;
        }

        .you-tag {
            display: inline-block;
            margin-left: 0.4rem;
            padding: 0.12rem 0.5rem;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            background: rgba(124, 58, 237, 0.22);
            border: 1px solid rgba(167, 139, 250, 0.4);
            color: #ddd6fe;
        }

        .actions-cell {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .role-select-inline {
            padding: 0.34rem 0.55rem;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            background: var(--bg-surface);
            color: var(--text-main);
            font-size: 0.8rem;
            cursor: pointer;
        }

        .btn-xs {
            padding: 0.4rem 0.78rem;
            font-size: 0.78rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid var(--border-color);
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-main);
            transition: background-color var(--transition), border-color var(--transition), transform var(--transition);
        }

        .btn-xs:hover {
            background: rgba(255, 255, 255, 0.12);
            transform: translateY(-1px);
        }

        .btn-xs-save {
            border-color: rgba(6, 182, 212, 0.45);
            color: #67e8f9;
        }

        .btn-xs-save:hover {
            background: rgba(6, 182, 212, 0.18);
            border-color: rgba(6, 182, 212, 0.65);
        }

        .btn-xs-delete {
            border-color: rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .btn-xs-delete:hover {
            background: rgba(239, 68, 68, 0.18);
            border-color: rgba(239, 68, 68, 0.65);
        }

        .games-count-pill {
            display: inline-block;
            padding: 0.18rem 0.65rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border-color);
            color: var(--text-main);
        }

        .protected-note {
            font-size: 0.8rem;
            color: var(--text-muted);
            font-style: italic;
        }

        @media (max-width: 860px) {
            .filter-bar {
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
                <a href="users.php" class="sidebar-link active">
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
                <!-- Page Header -->
                <section class="welcome-banner">
                    <div>
                        <span class="admin-badge">Admin Panel</span>
                        <h1>Manage <span>Users</span></h1>
                        <p>Search registered accounts, filter by role, manage permissions, and safely remove accounts.</p>
                    </div>
                </section>

                <!-- Feedback Messages -->
                <?php if ($success !== ''): ?>
                    <div class="u-alert u-alert-success" role="status">
                        <?php echo escape($success); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="u-alert u-alert-error" role="alert">
                        <ul>
                            <?php foreach ($errors as $err): ?>
                                <li><?php echo escape($err); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Search & Role Filter -->
                <section class="panel-card" aria-label="Search and filter users">
                    <form action="users.php" method="GET" class="filter-bar">
                        <div class="field-group">
                            <label for="searchUser">Search Username or Email</label>
                            <input
                                type="text"
                                id="searchUser"
                                name="search"
                                class="field-input"
                                placeholder="Search by username or email..."
                                value="<?php echo escape($search); ?>"
                            >
                        </div>

                        <div class="field-group">
                            <label for="filterRole">Role</label>
                            <select id="filterRole" name="role" class="field-select">
                                <option value="">All Roles</option>
                                <option value="admin" <?php echo ($filterRole === 'admin') ? 'selected' : ''; ?>>Admin</option>
                                <option value="user" <?php echo ($filterRole === 'user') ? 'selected' : ''; ?>>User</option>
                            </select>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Filter</button>
                            <a href="users.php" class="btn btn-outline">Reset</a>
                        </div>
                    </form>
                </section>

                <!-- Users Table -->
                <section aria-labelledby="users-table-heading">
                    <div class="dash-section-header">
                        <h2 id="users-table-heading">Registered Users (<?php echo count($users); ?>)</h2>
                    </div>

                    <div class="panel-card">
                        <?php if (empty($users)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">👥</div>
                                <h3>No users found</h3>
                                <p>Try clearing your search or role filter to view all registered accounts.</p>
                                <?php if ($search !== '' || $filterRole !== ''): ?>
                                    <div style="margin-top: 1.25rem;">
                                        <a href="users.php" class="btn btn-outline">Clear Filters</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="u-table-wrap">
                                <table class="u-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Username</th>
                                            <th>Email</th>
                                            <th>Role</th>
                                            <th>Games</th>
                                            <th>Registered</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($users as $u): ?>
                                            <?php
                                            $uid = (int) $u['id'];
                                            $isSelf = ($uid === $currentAdminId);
                                            $gamesCount = (int) $u['games_count'];
                                            $roleClass = ($u['role'] === 'admin') ? 'role-admin' : 'role-user';
                                            $registered = !empty($u['created_at'])
                                                ? date('M j, Y', strtotime($u['created_at']))
                                                : '—';
                                            $deleteWarning = $gamesCount > 0
                                                ? "Delete user \"{$u['username']}\"? This will also delete their {$gamesCount} game session(s) and answers."
                                                : "Delete user \"{$u['username']}\"?";
                                            ?>
                                            <tr class="<?php echo $isSelf ? 'self-row' : ''; ?>">
                                                <td>#<?php echo $uid; ?></td>
                                                <td>
                                                    <strong><?php echo escape($u['username']); ?></strong>
                                                    <?php if ($isSelf): ?>
                                                        <span class="you-tag">You</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo escape($u['email']); ?></td>
                                                <td>
                                                    <span class="role-pill <?php echo escape($roleClass); ?>">
                                                        <?php echo escape(ucfirst($u['role'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="games-count-pill"><?php echo $gamesCount; ?></span>
                                                </td>
                                                <td><?php echo escape($registered); ?></td>
                                                <td>
                                                    <?php if ($isSelf): ?>
                                                        <span class="protected-note">Current admin (protected)</span>
                                                    <?php else: ?>
                                                        <div class="actions-cell">
                                                            <form action="users.php" method="POST" style="display:inline-flex; gap:0.4rem; align-items:center;">
                                                                <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                                                                <input type="hidden" name="action" value="change_role">
                                                                <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                                                <select name="role" class="role-select-inline" aria-label="Role for <?php echo escape($u['username']); ?>">
                                                                    <option value="user" <?php echo ($u['role'] === 'user') ? 'selected' : ''; ?>>User</option>
                                                                    <option value="admin" <?php echo ($u['role'] === 'admin') ? 'selected' : ''; ?>>Admin</option>
                                                                </select>
                                                                <button type="submit" class="btn-xs btn-xs-save">Update</button>
                                                            </form>

                                                            <form
                                                                action="users.php"
                                                                method="POST"
                                                                style="display:inline;"
                                                                onsubmit="return confirm(<?php echo escape(json_encode($deleteWarning)); ?>);"
                                                            >
                                                                <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                                                                <input type="hidden" name="action" value="delete_user">
                                                                <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                                                <button type="submit" class="btn-xs btn-xs-delete">Delete</button>
                                                            </form>
                                                        </div>
                                                    <?php endif; ?>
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
