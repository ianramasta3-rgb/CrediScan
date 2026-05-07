<?php
require 'auth.php';
require 'connection.php';
require 'database_setup.php';

ensure_database_schema($conn);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $identity = trim($_POST['identity']); 
    $password = $_POST['password'] ?? '';

    if ($identity === '' || $password === '') {
        header("Location: login.php?error=missing_fields");
        exit();
    }

    try {
        $sql = "SELECT user_id, username, password, role FROM users WHERE username = :id OR email = :id LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->execute([':id' => $identity]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];

            $redirect = ($user['role'] === 'admin') ? 'admin.php' : 'dashboard.php';
            header("Location: $redirect");
            exit();
        } else {
            header("Location: login.php?error=invalid_credentials");
            exit();
        }
    } catch(PDOException $e) {
        
        error_log("Login Error: " . $e->getMessage());
        header("Location: login.php?error=system_error");
        exit();
    }
}

header("Location: login.php");
exit();
?>
