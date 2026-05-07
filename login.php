<?php
require 'auth.php';

$messages = [
    'invalid_credentials' => ['error', 'Invalid username/email or password.'],
    'missing_fields' => ['error', 'Please fill in all fields.'],
    'system_error' => ['error', 'Something went wrong. Please try again.'],
    'login_required' => ['error', 'Please log in to access the dashboard.'],
];

$successMessages = [
    'success' => ['success', 'Account created. You can log in now.'],
];

$notice = null;
if (isset($_GET['error'], $messages[$_GET['error']])) {
    $notice = $messages[$_GET['error']];
} elseif (isset($_GET['signup'], $successMessages[$_GET['signup']])) {
    $notice = $successMessages[$_GET['signup']];
} elseif (($_GET['logout'] ?? '') === 'success') {
    $notice = ['success', 'You have been logged out.'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CrediScan | Login</title>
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
                <h1>AI-assisted news verification for faster editorial checks.</h1>
                <p>Scan articles, review confidence levels, and keep an audit trail of your verification history.</p>
            </div>
            <div class="signal-card" aria-hidden="true">
                <div class="signal-card-header">
                    <span>Scan confidence</span>
                    <strong>95%</strong>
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
                    <strong>95.34%</strong>
                    <span>model accuracy</span>
                </div>
                <div>
                    <strong>6,335</strong>
                    <span>training rows</span>
                </div>
            </div>
        </div>

        <div class="auth-panel form-panel">
            <div class="form-heading">
                <span class="eyebrow">Secure access</span>
                <h2>Welcome back</h2>
                <p>Log in to continue scanning news content.</p>
            </div>

            <?php if ($notice): ?>
                <div class="notice <?php echo htmlspecialchars($notice[0]); ?>">
                    <?php echo htmlspecialchars($notice[1]); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($_SESSION['user_id'])): ?>
                <div class="notice success">
                    You are already signed in as <?php echo htmlspecialchars(current_username()); ?>.
                    <a href="dashboard.php">Go to dashboard</a> or <a href="logout.php">log out</a>.
                </div>
            <?php endif; ?>

            <form action="login_conn.php" method="POST">
                <div class="input-group">
                    <label for="identity">Username or Email</label>
                    <input id="identity" type="text" name="identity" autocomplete="username" required>
                </div>
                <div class="input-group">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-primary">Log In</button>
            </form>
            <p class="switch-link">New here? <a href="signup.php">Create an account</a></p>
        </div>
    </section>
</body>
</html>
