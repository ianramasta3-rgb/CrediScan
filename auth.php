<?php
if (session_status() === PHP_SESSION_NONE) {
    $sessionPath = __DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionPath)) {
        mkdir($sessionPath, 0775, true);
    }
    session_save_path($sessionPath);
    session_start();
}

function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php?error=login_required');
        exit();
    }
}

function redirect_if_logged_in(): void
{
    if (!empty($_SESSION['user_id'])) {
        header('Location: dashboard.php');
        exit();
    }
}

function is_admin(): bool
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function require_admin(): void
{
    require_login();

    if (!is_admin()) {
        header('Location: dashboard.php?error=admin_required');
        exit();
    }
}

function current_username(): string
{
    return $_SESSION['username'] ?? 'User';
}
?>
