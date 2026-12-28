<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = "Register - Quizora";
$errors = [];
$success = "";

// Keep submitted values so the user does not have to retype them on error
$username = "";
$email = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // 1. Validate username
    if ($username === '') {
        $errors[] = "Username is required.";
    } elseif (strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = "Username must be between 3 and 50 characters.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = "Username can only contain letters, numbers, and underscores.";
    }

    // 2. Validate email
    if ($email === '') {
        $errors[] = "Email is required.";
    } elseif (strlen($email) > 100) {
        $errors[] = "Email must not exceed 100 characters.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    // 3. Validate password
    if ($password === '') {
        $errors[] = "Password is required.";
    } elseif (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters long.";
    }

    // 4. Validate confirm password
    if ($confirmPassword === '') {
        $errors[] = "Please confirm your password.";
    } elseif ($password !== $confirmPassword) {
        $errors[] = "Passwords do not match.";
    }

    // 5. Check for existing username/email and insert the new user
    if (empty($errors)) {
        try {
            $checkStmt = $pdo->prepare(
                "SELECT username, email FROM users WHERE username = :username OR email = :email"
            );
            $checkStmt->execute([
                ':username' => $username,
                ':email' => $email,
            ]);
            $existingUsers = $checkStmt->fetchAll();

            $usernameTaken = false;
            $emailTaken = false;

            foreach ($existingUsers as $existingUser) {
                if (strcasecmp($existingUser['username'], $username) === 0) {
                    $usernameTaken = true;
                }
                if (strcasecmp($existingUser['email'], $email) === 0) {
                    $emailTaken = true;
                }
            }

            if ($usernameTaken) {
                $errors[] = "That username is already taken. Please choose another.";
            }

            if ($emailTaken) {
                $errors[] = "An account with that email address already exists.";
            }

            if (empty($errors)) {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $role = 'user'; // Always assign the standard user role

                $insertStmt = $pdo->prepare(
                    "INSERT INTO users (username, email, password, role)
                     VALUES (:username, :email, :password, :role)"
                );
                $insertStmt->execute([
                    ':username' => $username,
                    ':email' => $email,
                    ':password' => $hashedPassword,
                    ':role' => $role,
                ]);

                $success = "Account created successfully!";
                $username = "";
                $email = "";
            }
        } catch (PDOException $e) {
            error_log("Quizora registration failed: " . $e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = "That username or email is already registered.";
            } else {
                $errors[] = "Something went wrong while creating your account. Please try again.";
            }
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
                    <h1>Create Your Account</h1>
                    <p>Join Quizora and start challenging your mind.</p>
                </div>

                <?php if ($success !== ''): ?>
                    <div class="alert alert-success" role="status">
                        <?php echo escape($success); ?>
                        <a href="login.php">Login here</a> to start playing.
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error" role="alert">
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo escape($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form class="auth-form" action="" method="POST" autocomplete="off">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Choose a username"
                            value="<?php echo escape($username); ?>"
                            maxlength="50"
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
                            value="<?php echo escape($email); ?>"
                            maxlength="100"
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
                            minlength="6"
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
                            minlength="6"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary auth-submit">Create Account</button>
                </form>

                <p class="auth-footer">
                    Already have an account?
                    <a href="login.php">Login here</a>
                </p>
            </section>

            <a href="../index.php" class="back-home">&larr; Back to Home</a>
        </div>
    </main>
    <script src="../assets/js/password-toggle.js"></script>
</body>
</html>
