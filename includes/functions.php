<?php
// ==========================================
// Quizora - Reusable Helper Functions
// ==========================================

/**
 * Redirect the user to another page and stop script execution.
 */
declare(strict_types=1);
function redirect($url)
{
    header("Location: " . $url);
    exit;
}

/**
 * Safely escape output for HTML to help prevent XSS attacks.
 */
function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Check whether a user is currently logged in using PHP sessions.
 */
function isLoggedIn()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    return isset($_SESSION['user_id']);
}

/**
 * Check whether the logged-in user has the admin role.
 */
function isAdmin()
{
    return isLoggedIn() && isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Record an administrator action in the admin_activity_logs table.
 */
function logAdminActivity(PDO $pdo, $action, $description)
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['user_id'])) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO admin_activity_logs (admin_id, action, description)
             VALUES (:admin_id, :action, :description)"
        );
        return $stmt->execute([
            ':admin_id' => (int) $_SESSION['user_id'],
            ':action' => (string) $action,
            ':description' => (string) $description,
        ]);
    } catch (PDOException $e) {
        error_log("Quizora admin activity log failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Update a user's daily login streak using the server's configured timezone.
 * Returns the updated streak count, or 0 if the update cannot be performed.
 */
function updateLoginStreak(PDO $pdo, $userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return 0;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT last_login_date, login_streak
             FROM users
             WHERE id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            return 0;
        }

        $todayObj = new DateTimeImmutable('today');
        $today = $todayObj->format('Y-m-d');
        $yesterday = $todayObj->modify('-1 day')->format('Y-m-d');
        $lastLoginDate = $row['last_login_date'] ?? null;
        $currentStreak = (int) ($row['login_streak'] ?? 0);

        // Already logged in today: do not increment or perform a redundant DB update
        if ($lastLoginDate === $today) {
            return max(1, $currentStreak);
        }

        if (empty($lastLoginDate)) {
            $newStreak = 1;
        } elseif ($lastLoginDate === $yesterday) {
            $newStreak = $currentStreak + 1;
        } else {
            // Missed at least one full day: reset to 1
            $newStreak = 1;
        }

        $updateStmt = $pdo->prepare(
            "UPDATE users
             SET last_login_date = :today,
                 login_streak = :streak
             WHERE id = :id"
        );
        $updateStmt->execute([
            ':today' => $today,
            ':streak' => $newStreak,
            ':id' => $userId,
        ]);

        return $newStreak;
    } catch (PDOException $e) {
        error_log("Quizora login streak update failed: " . $e->getMessage());
        return 0;
    }
}
