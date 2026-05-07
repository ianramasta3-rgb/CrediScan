<?php
require 'auth.php';

$messages = [
    'missing_fields' => 'Please complete all required fields.',
    'invalid_email' => 'Please enter a valid email address.',
    'weak_password' => 'Password must be at least 8 characters.',
    'duplicate' => 'That username or email is already registered.',
    'system_error' => 'Something went wrong. Please try again.',
];

$notice = isset($_GET['error'], $messages[$_GET['error']])
    ? ['error', $messages[$_GET['error']]]
    : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CrediScan | Sign Up</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="auth-page">
    <section class="auth-shell">
        <div class="auth-panel brand-panel">
            <div class="brand-top">
                <span class="brand-mark">CrediScan</span>
                <span class="brand-tag">AI News Verification</span>
            </div>
            <div class="brand-copy">
                <span class="eyebrow">Editorial Intelligence</span>
                <h1>Create a verification workspace for your news checks.</h1>
                <p>Use the trained fake-news model, record scan history, and review verdict confidence in one dashboard.</p>
            </div>
            <div class="signal-card" aria-hidden="true">
                <div class="signal-card-header">
                    <span>Model comparison</span>
                    <strong>SVM</strong>
                </div>
                <div class="signal-bars">
                    <span></span>
                    <span></span>
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>
            <div class="brand-stats">
                <div>
                    <strong>3</strong>
                    <span>models compared</span>
                </div>
                <div>
                    <strong>SVM</strong>
                    <span>selected model</span>
                </div>
            </div>
        </div>

        <div class="auth-panel form-panel">
            <div class="form-heading">
                <span class="eyebrow">New workspace</span>
                <h2>Create account</h2>
                <p>Set up your access to the verification dashboard.</p>
            </div>

            <?php if ($notice): ?>
                <div class="notice <?php echo htmlspecialchars($notice[0]); ?>">
                    <?php echo htmlspecialchars($notice[1]); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($_SESSION['user_id'])): ?>
                <div class="notice success">
                    You are signed in as <?php echo htmlspecialchars(current_username()); ?>.
                    <a href="dashboard.php">Return to dashboard</a>.
                </div>
            <?php endif; ?>

            <form action="signup_conn.php" method="POST">
                <div class="input-group">
                    <label for="username">Username</label>
                    <input id="username" type="text" name="username" placeholder="Choose a username" autocomplete="username" required>
                </div>
                <div class="input-group">
                    <label for="email">Email Address</label>
                    <input id="email" type="email" name="email" placeholder="email@example.com" autocomplete="email" required>
                </div>
                <div class="input-group">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" placeholder="Minimum 8 characters" autocomplete="new-password" required>
                </div>
                <div class="input-group">
                    <label>Gender</label>
                    <div class="radio-group">
                        <label><input type="radio" name="gender" value="male" required> Male</label>
                        <label><input type="radio" name="gender" value="female"> Female</label>
                        <label><input type="radio" name="gender" value="other"> Other</label>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Create Account</button>
            </form>
            <p class="switch-link">Already have an account? <a href="login.php">Log in</a></p>
        </div>
    </section>
</body>
</html>
