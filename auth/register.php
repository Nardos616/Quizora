<?php
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = "Register - Quizora";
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
                    <h1>Create Your Account</h1>
                    <p>Join Quizora and start challenging your mind.</p>
                </div>

                <!-- Form action will be handled once registration logic is added -->
                <form class="auth-form" action="" method="POST" autocomplete="off">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Choose a username"
                            required
                        >
                    </div>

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
                            placeholder="Create a password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Confirm your password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary auth-submit">Create Account</button>
                </form>

                <p class="auth-footer">
                    Already have an account?
                    <!-- Links to auth/login.php once it is created -->
                    <a href="login.php">Login here</a>
                </p>
            </section>

            <a href="../index.php" class="back-home">&larr; Back to Home</a>
        </div>
    </main>
</body>
</html>
