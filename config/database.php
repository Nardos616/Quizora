<?php
// ==========================================
// Quizora - Database Configuration (PDO)
// ==========================================

// Update these values to match your local MySQL setup
$db_host = 'localhost';
$db_name = 'quizora_db';
$db_user = 'root';
$db_pass = '0509';
$db_charset = 'utf8mb4';

$dsn = "mysql:host=$db_host;dbname=$db_name;charset=$db_charset";

$options = [
    // Throw exceptions when database errors occur
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    // Return query results as associative arrays by default
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    // Use real prepared statements for better security
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (PDOException $e) {
    // Log the technical error on the server without exposing credentials to the browser
    error_log("Quizora database connection failed: " . $e->getMessage());

    // Stop script execution with a safe, generic message
    http_response_code(500);
    exit("Database connection error. Please check your configuration and try again.");
}
