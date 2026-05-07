<?php
function ensure_database_schema(PDO $conn): void
{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS users (
            user_id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(100) NOT NULL UNIQUE,
            email VARCHAR(150) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            gender VARCHAR(20) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'user',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $roleColumn = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
    if ($roleColumn && $roleColumn->fetch() === false) {
        $conn->exec("ALTER TABLE users ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'user' AFTER gender");
    }

    $adminCheck = $conn->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin'");
    $adminCheck->execute();
    if ((int) $adminCheck->fetchColumn() === 0) {
        $adminPassword = password_hash('Admin@1234', PASSWORD_DEFAULT);
        $insertAdmin = $conn->prepare(
            "INSERT INTO users (username, email, password, gender, role) VALUES (:username, :email, :password, :gender, :role)"
        );
        $insertAdmin->execute([
            ':username' => 'admin',
            ':email' => 'admin@crediscan.local',
            ':password' => $adminPassword,
            ':gender' => 'other',
            ':role' => 'admin',
        ]);
    }

    $conn->exec("
        CREATE TABLE IF NOT EXISTS scan_history (
            scan_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            content MEDIUMTEXT NOT NULL,
            verdict VARCHAR(20) NOT NULL,
            confidence DECIMAL(6,2) DEFAULT NULL,
            model_name VARCHAR(100) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_scan_history_user_created (user_id, created_at),
            CONSTRAINT fk_scan_history_user
                FOREIGN KEY (user_id) REFERENCES users(user_id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}
?>
