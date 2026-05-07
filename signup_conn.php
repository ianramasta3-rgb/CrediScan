<?php
require 'auth.php';
require 'connection.php'; 
require 'database_setup.php';

ensure_database_schema($conn);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $user   = trim($_POST['username']);
    $email  = trim($_POST['email']);
    $gender = trim($_POST['gender'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($user === '' || $email === '' || $gender === '' || $password === '') {
        header("Location: signup.php?error=missing_fields");
        exit();
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header("Location: signup.php?error=invalid_email");
        exit();
    }

    if (strlen($password) < 8) {
        header("Location: signup.php?error=weak_password");
        exit();
    }

    $pass_hashed = password_hash($password, PASSWORD_DEFAULT);

    try {
        $sql = "INSERT INTO users (username, email, password, gender, role) VALUES (:user, :email, :pass, :gender, 'user')";
        $stmt = $conn->prepare($sql);
        
        $stmt->execute([
            ':user'   => $user,
            ':email'  => $email,
            ':pass'   => $pass_hashed,
            ':gender' => $gender
        ]);

        header("Location: login.php?signup=success");
        exit();

    } catch(PDOException $e) {
        if ($e->getCode() == 23000) {
            header("Location: signup.php?error=duplicate");
            exit();
        } else {
            error_log("Signup Error: " . $e->getMessage());
            header("Location: signup.php?error=system_error");
            exit();
        }
    }
}

header("Location: signup.php");
exit();
?>
