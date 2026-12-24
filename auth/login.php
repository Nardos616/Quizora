<?php
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = "Login - Quizora";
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

                <!-- Form action will be handled once login logic is added -->
                <form class="auth-form" action="" method="POST" autocomplete="off">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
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
</body>
</html>
