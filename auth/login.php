<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = "Login - Quizora";
$error = "";
$email = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // 1. Validate that both fields are provided
    if ($email === '' || $password === '') {
        $error = "Please enter both your email and password.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        try {
            // 2. Find the user by email using a prepared statement
            $stmt = $pdo->prepare(
                "SELECT id, username, email, password, role
                 FROM users
                 WHERE email = :email
                 LIMIT 1"
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            // 3. Verify the password against the stored hash
            if ($user && password_verify($password, $user['password'])) {
                // Start the session if it is not already active
                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                // Regenerate session ID to help prevent session fixation
                session_regenerate_id(true);

                // Store user details in the session
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];

                // Update daily login streak for the user
                $_SESSION['login_streak'] = updateLoginStreak($pdo, (int) $user['id']);

                // 4. Redirect based on the user's role
                if ($user['role'] === 'admin') {
                    logAdminActivity($pdo, 'Admin Login', 'Admin logged into Quizora');
                    redirect('../admin/dashboard.php');
                } else {
                    redirect('../user/dashboard.php');
                }
            } else {
                $error = "Invalid email or password.";
            }
        } catch (PDOException $e) {
            error_log("Quizora login failed: " . $e->getMessage());
            $error = "Something went wrong while logging in. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($pageTitle); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body>
    <main class="auth-page">
        <div class="auth-container">
            <div class="auth-brand">
                <a href="../index.php" class="logo">
                    <span class="logo-icon">Q</span>
                    <span class="logo-text">Quiz<span>ora</span></span>
                </a>
            </div>

            <section class="auth-card">
                <div class="auth-header">
                    <h1>Welcome Back</h1>
                    <p>Log in to continue your Quizora challenge.</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-error" role="alert">
                        <?php echo escape($error); ?>
                    </div>
                <?php endif; ?>

                <form class="auth-form" action="" method="POST" autocomplete="off">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            value="<?php echo escape($email); ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary auth-submit">Login</button>
                </form>

                <p class="auth-footer">
                    Don't have an account?
                    <a href="register.php">Create one here</a>
                </p>
            </section>

            <a href="../index.php" class="back-home">&larr; Back to Home</a>
        </div>
    </main>
    <script src="../assets/js/password-toggle.js"></script>
</body>
</html>
