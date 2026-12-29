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

$pageTitle = "Manage Categories - Quizora Admin";
$errors = [];
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);
if ($flashError !== '') {
    $errors[] = $flashError;
}

$showAddForm = (isset($_GET['action']) && $_GET['action'] === 'add');
$addName = '';
$addDescription = '';

// ==========================================
// Handle POST Actions (with CSRF protection)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!isValidCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Security check failed (invalid CSRF token). Please refresh and try again.";
    } elseif ($action === 'add_category') {
        $showAddForm = true;
        $addName = trim($_POST['name'] ?? '');
        $addDescription = trim($_POST['description'] ?? '');

        if ($addName === '') {
            $errors[] = "Category name is required.";
        } elseif (strlen($addName) > 100) {
            $errors[] = "Category name must not exceed 100 characters.";
        }

        if (empty($errors)) {
            try {
                // Check for duplicate category name
                $dupStmt = $pdo->prepare("SELECT id FROM categories WHERE name = :name LIMIT 1");
                $dupStmt->execute([':name' => $addName]);

                if ($dupStmt->fetch()) {
                    $errors[] = "A category with that name already exists.";
                } else {
                    $insertStmt = $pdo->prepare(
                        "INSERT INTO categories (name, description) VALUES (:name, :description)"
                    );
                    $insertStmt->execute([
                        ':name' => $addName,
                        ':description' => ($addDescription !== '') ? $addDescription : null,
                    ]);
                    $newCategoryId = (int) $pdo->lastInsertId();
                    logAdminActivity($pdo, 'Add Category', "Added category #{$newCategoryId} ({$addName})");

                    $_SESSION['flash_success'] = "Category \"" . $addName . "\" added successfully!";
                    redirect('categories.php');
                }
            } catch (PDOException $e) {
                error_log("Quizora add category failed: " . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = "A category with that name already exists.";
                } else {
                    $errors[] = "Unable to add the category right now. Please try again.";
                }
            }
        }
    } elseif ($action === 'edit_category') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($categoryId <= 0) {
            $errors[] = "Invalid category ID.";
        }
        if ($name === '') {
            $errors[] = "Category name is required.";
        } elseif (strlen($name) > 100) {
            $errors[] = "Category name must not exceed 100 characters.";
        }

        if (empty($errors)) {
            try {
                $dupStmt = $pdo->prepare(
                    "SELECT id FROM categories WHERE name = :name AND id <> :id LIMIT 1"
                );
                $dupStmt->execute([
                    ':name' => $name,
                    ':id' => $categoryId,
                ]);

                if ($dupStmt->fetch()) {
                    $errors[] = "Another category already uses that name.";
                } else {
                    $updStmt = $pdo->prepare(
                        "UPDATE categories
                         SET name = :name,
                             description = :description
                         WHERE id = :id"
                    );
                    $updStmt->execute([
                        ':name' => $name,
                        ':description' => ($description !== '') ? $description : null,
                        ':id' => $categoryId,
                    ]);
                    logAdminActivity($pdo, 'Update Category', "Updated category #{$categoryId} ({$name})");

                    $_SESSION['flash_success'] = "Category #{$categoryId} updated successfully!";
                    redirect('categories.php');
                }
            } catch (PDOException $e) {
                error_log("Quizora edit category failed: " . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = "Another category already uses that name.";
                } else {
                    $errors[] = "Unable to update the category right now. Please try again.";
                }
            }
        }
    } elseif ($action === 'delete_category') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);

        if ($categoryId > 0) {
            try {
                // Prevent deleting categories that still have questions
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE category_id = :id");
                $countStmt->execute([':id' => $categoryId]);
                $questionCount = (int) $countStmt->fetchColumn();

                if ($questionCount > 0) {
                    $_SESSION['flash_error'] = "Cannot delete category #{$categoryId} because {$questionCount} question(s) still belong to it. Move or delete those questions first.";
                    redirect('categories.php');
                }

                $nameStmt = $pdo->prepare("SELECT name FROM categories WHERE id = :id LIMIT 1");
                $nameStmt->execute([':id' => $categoryId]);
                $deletedCategoryName = $nameStmt->fetchColumn();

                if ($deletedCategoryName === false) {
                    $_SESSION['flash_error'] = "Category #{$categoryId} was not found.";
                    redirect('categories.php');
                }

                $delStmt = $pdo->prepare("DELETE FROM categories WHERE id = :id");
                $delStmt->execute([':id' => $categoryId]);
                logAdminActivity($pdo, 'Delete Category', "Deleted category #{$categoryId} ({$deletedCategoryName})");

                $_SESSION['flash_success'] = "Category #{$categoryId} deleted successfully.";
                redirect('categories.php');
            } catch (PDOException $e) {
                error_log("Quizora delete category failed: " . $e->getMessage());
                $errors[] = "Unable to delete this category. It may still be referenced by existing questions.";
            }
        }
    }
}

// Load category for editing if ?edit=<id> is provided
$editingCategory = null;
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;

if ($editId > 0) {
    try {
        $ecStmt = $pdo->prepare(
            "SELECT id, name, description FROM categories WHERE id = :id LIMIT 1"
        );
        $ecStmt->execute([':id' => $editId]);
        $editingCategory = $ecStmt->fetch();
    } catch (PDOException $e) {
        error_log("Quizora edit category load failed: " . $e->getMessage());
        $errors[] = "Unable to load that category for editing.";
    }
}

// ==========================================
// Search Categories
// ==========================================
$search = trim($_GET['search'] ?? '');
$categories = [];

try {
    $sql = "SELECT c.id,
                   c.name,
                   c.description,
                   COUNT(q.id) AS question_count
            FROM categories c
            LEFT JOIN questions q ON q.category_id = c.id
            WHERE 1=1";
    $params = [];

    if ($search !== '') {
        $sql .= " AND c.name LIKE :search";
        $params[':search'] = '%' . $search . '%';
    }

    $sql .= " GROUP BY c.id, c.name, c.description
              ORDER BY c.id ASC";

    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);
    $categories = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora categories list load failed: " . $e->getMessage());
    $errors[] = "Unable to load categories right now.";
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

        .cat-alert {
            padding: 0.9rem 1.1rem;
            border-radius: var(--radius-md);
            font-size: 0.92rem;
            line-height: 1.45;
        }

        .cat-alert ul {
            list-style: disc;
            padding-left: 1.25rem;
        }

        .cat-alert-error {
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .cat-alert-success {
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
        }

        .form-panel {
            display: none;
        }

        .form-panel.open {
            display: block;
        }

        .form-stack {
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
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--text-muted);
        }

        .field-input,
        .field-textarea {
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

        .field-textarea {
            min-height: 84px;
            resize: vertical;
        }

        .field-input:focus,
        .field-textarea:focus {
            border-color: var(--accent-secondary);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.18);
        }

        .form-actions {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .search-bar {
            display: flex;
            gap: 0.85rem;
            align-items: end;
            flex-wrap: wrap;
        }

        .search-bar .field-group {
            flex: 1;
            min-width: 220px;
        }

        .cat-table-wrap {
            overflow-x: auto;
        }

        .cat-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 640px;
        }

        .cat-table th,
        .cat-table td {
            text-align: left;
            padding: 0.95rem 0.9rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.92rem;
            vertical-align: top;
        }

        .cat-table th {
            color: var(--text-muted);
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.7px;
        }

        .cat-table tbody tr:last-child td {
            border-bottom: none;
        }

        .cat-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .count-pill {
            display: inline-block;
            padding: 0.22rem 0.7rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
            background: rgba(6, 182, 212, 0.14);
            border: 1px solid rgba(6, 182, 212, 0.38);
            color: #67e8f9;
        }

        .actions-cell {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            flex-wrap: wrap;
        }

        .btn-xs {
            padding: 0.36rem 0.72rem;
            font-size: 0.78rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid var(--border-color);
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-main);
            transition: background-color var(--transition), border-color var(--transition);
        }

        .btn-xs:hover {
            background: rgba(255, 255, 255, 0.12);
        }

        .btn-xs-edit {
            border-color: rgba(6, 182, 212, 0.45);
            color: #67e8f9;
        }

        .btn-xs-delete {
            border-color: rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .btn-xs-delete:hover {
            background: rgba(239, 68, 68, 0.18);
        }

        .desc-cell {
            color: var(--text-muted);
            max-width: 340px;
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
                <a href="categories.php" class="sidebar-link active">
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
                <!-- Page Header -->
                <section class="welcome-banner">
                    <div>
                        <span class="admin-badge">Admin Panel</span>
                        <h1>Manage <span>Categories</span></h1>
                        <p>Organize Quizora questions into clear categories and track how many questions each one holds.</p>
                    </div>
                    <button type="button" class="btn btn-primary" id="toggleAddBtn">+ Add Category</button>
                </section>

                <!-- Feedback Messages -->
                <?php if ($success !== ''): ?>
                    <div class="cat-alert cat-alert-success" role="status">
                        <?php echo escape($success); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="cat-alert cat-alert-error" role="alert">
                        <ul>
                            <?php foreach ($errors as $err): ?>
                                <li><?php echo escape($err); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Add Category Form Panel -->
                <section class="panel-card form-panel <?php echo $showAddForm ? 'open' : ''; ?>" id="addCategoryPanel" aria-labelledby="add-cat-heading">
                    <div class="dash-section-header">
                        <h2 id="add-cat-heading">Add New Category</h2>
                        <button type="button" class="btn-xs" id="closeAddBtn">Cancel</button>
                    </div>

                    <form action="categories.php" method="POST" class="form-stack">
                        <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                        <input type="hidden" name="action" value="add_category">

                        <div class="field-group">
                            <label for="add_name">Category Name</label>
                            <input
                                type="text"
                                id="add_name"
                                name="name"
                                class="field-input"
                                placeholder="e.g., Science, History, Sports..."
                                maxlength="100"
                                value="<?php echo escape($addName); ?>"
                                required
                            >
                        </div>

                        <div class="field-group">
                            <label for="add_description">Description (Optional)</label>
                            <textarea
                                id="add_description"
                                name="description"
                                class="field-textarea"
                                placeholder="Short description of this category..."
                            ><?php echo escape($addDescription); ?></textarea>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Save Category</button>
                            <button type="button" class="btn btn-outline" id="cancelAddBtn">Cancel</button>
                        </div>
                    </form>
                </section>

                <!-- Edit Category Form Panel -->
                <?php if ($editingCategory): ?>
                    <section class="panel-card" aria-labelledby="edit-cat-heading">
                        <div class="dash-section-header">
                            <h2 id="edit-cat-heading">Edit Category #<?php echo (int) $editingCategory['id']; ?></h2>
                            <a href="categories.php" class="btn-xs">Cancel</a>
                        </div>

                        <form action="categories.php" method="POST" class="form-stack">
                            <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                            <input type="hidden" name="action" value="edit_category">
                            <input type="hidden" name="category_id" value="<?php echo (int) $editingCategory['id']; ?>">

                            <div class="field-group">
                                <label for="edit_name">Category Name</label>
                                <input
                                    type="text"
                                    id="edit_name"
                                    name="name"
                                    class="field-input"
                                    maxlength="100"
                                    value="<?php echo escape($editingCategory['name']); ?>"
                                    required
                                >
                            </div>

                            <div class="field-group">
                                <label for="edit_description">Description (Optional)</label>
                                <textarea
                                    id="edit_description"
                                    name="description"
                                    class="field-textarea"
                                ><?php echo escape($editingCategory['description'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Update Category</button>
                                <a href="categories.php" class="btn btn-outline">Cancel</a>
                            </div>
                        </form>
                    </section>
                <?php endif; ?>

                <!-- Search Bar -->
                <section class="panel-card" aria-label="Search categories">
                    <form action="categories.php" method="GET" class="search-bar">
                        <div class="field-group">
                            <label for="searchCategory">Search Category Name</label>
                            <input
                                type="text"
                                id="searchCategory"
                                name="search"
                                class="field-input"
                                placeholder="Type a category name..."
                                value="<?php echo escape($search); ?>"
                            >
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Search</button>
                            <a href="categories.php" class="btn btn-outline">Reset</a>
                        </div>
                    </form>
                </section>

                <!-- Categories Table -->
                <section aria-labelledby="categories-table-heading">
                    <div class="dash-section-header">
                        <h2 id="categories-table-heading">All Categories (<?php echo count($categories); ?>)</h2>
                    </div>

                    <div class="panel-card">
                        <?php if (empty($categories)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🗂️</div>
                                <h3>No categories found</h3>
                                <p>Try clearing your search or click <strong>+ Add Category</strong> to create a new one.</p>
                            </div>
                        <?php else: ?>
                            <div class="cat-table-wrap">
                                <table class="cat-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Description</th>
                                            <th>Questions</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($categories as $cat): ?>
                                            <?php
                                            $catId = (int) $cat['id'];
                                            $qCount = (int) $cat['question_count'];
                                            ?>
                                            <tr>
                                                <td>#<?php echo $catId; ?></td>
                                                <td><strong><?php echo escape($cat['name']); ?></strong></td>
                                                <td class="desc-cell"><?php echo escape($cat['description'] ?: '—'); ?></td>
                                                <td>
                                                    <span class="count-pill"><?php echo $qCount; ?></span>
                                                </td>
                                                <td>
                                                    <div class="actions-cell">
                                                        <a href="categories.php?edit=<?php echo $catId; ?>" class="btn-xs btn-xs-edit">Edit</a>

                                                        <form action="categories.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete category #<?php echo $catId; ?>?');">
                                                            <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                                                            <input type="hidden" name="action" value="delete_category">
                                                            <input type="hidden" name="category_id" value="<?php echo $catId; ?>">
                                                            <button type="submit" class="btn-xs btn-xs-delete">Delete</button>
                                                        </form>
                                                    </div>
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
        // Mobile sidebar toggle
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

        // Add Category panel toggle
        const addPanel = document.getElementById("addCategoryPanel");
        const toggleAddBtn = document.getElementById("toggleAddBtn");
        const closeAddBtn = document.getElementById("closeAddBtn");
        const cancelAddBtn = document.getElementById("cancelAddBtn");

        function openAddPanel() {
            addPanel.classList.add("open");
            addPanel.scrollIntoView({ behavior: "smooth", block: "start" });
        }
        function closeAddPanel() {
            addPanel.classList.remove("open");
        }

        if (toggleAddBtn) toggleAddBtn.addEventListener("click", openAddPanel);
        if (closeAddBtn) closeAddBtn.addEventListener("click", closeAddPanel);
        if (cancelAddBtn) cancelAddBtn.addEventListener("click", closeAddPanel);
    </script>
</body>
</html>
