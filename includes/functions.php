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
