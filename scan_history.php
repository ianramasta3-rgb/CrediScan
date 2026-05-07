<?php
require 'auth.php';
require_login();
require 'connection.php';
require 'database_setup.php';

ensure_database_schema($conn);

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_scan'])) {
    $scanId = (int) ($_POST['scan_id'] ?? 0);
    if ($scanId > 0) {
        $deleteStmt = $conn->prepare("DELETE FROM scan_history WHERE scan_id = :scan_id AND user_id = :user_id");
        $deleteStmt->execute([':scan_id' => $scanId, ':user_id' => $_SESSION['user_id']]);
    }
    header("Location: scan_history.php");
    exit();
}

function preview_text(string $content, int $limit = 95): string
{
    return strlen($content) > $limit ? substr($content, 0, $limit) . '...' : $content;
}

$search = trim($_GET['search'] ?? '');
$query = "
    SELECT scan_id, content, verdict, confidence, model_name, created_at
    FROM scan_history
    WHERE user_id = :user_id
";
$params = [':user_id' => $_SESSION['user_id']];

if ($search !== '') {
    $query .= " AND content LIKE :search";
    $params[':search'] = '%' . $search . '%';
}

$query .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$recentScans = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CrediScan | Scan History</title>
    <link rel="stylesheet" href="dashboard_style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
</head>
<body>
    <aside class="sidebar">
        <div class="sidebar-top">
            <span class="logo">CrediScan</span>
            <span class="sidebar-kicker">Verification Console</span>
            <nav aria-label="Dashboard sections">
                <ul>
                    <li><a class="nav-item" href="dashboard.php">Dashboard</a></li>
                    <li><a class="nav-item active" href="scan_history.php">Scan History</a></li>
                    <li><a class="nav-item" href="dashboard.php#model">Model Report</a></li>
                    <?php if (is_admin()): ?>
                        <li><a class="nav-item" href="admin.php">Admin Panel</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
        <div class="sidebar-footer">
            <div class="user-card">
                <span>Signed in</span>
                <strong><?php echo htmlspecialchars(current_username()); ?></strong>
            </div>
            <a class="logout-link" href="logout.php">Log Out</a>
        </div>
    </aside>

    <main>
        <header class="page-header">
            <div>
                <span class="eyebrow">Saved history</span>
                <h1>Scan History</h1>
                <p>Review every scanned item you've submitted, with verdicts, confidence, and model details.</p>
            </div>
            <div class="model-pill">
                <span>Records</span>
                <strong><?php echo count($recentScans); ?> items</strong>
            </div>
        </header>

        <section class="scanner-container">
            <form action="" method="GET" class="scan-form">
                <div class="scanner-header">
                    <div>
                        <span class="section-kicker">Search</span>
                        <h2>Filter Scans</h2>
                    </div>
                </div>
                <label for="search">Search content</label>
                <input id="search" type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Enter keywords to search in scan content...">
                <div class="scan-actions">
                    <button type="submit" class="btn-scan">Search</button>
                    <?php if ($search): ?>
                        <a href="scan_history.php" class="btn-scan">Clear Search</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <section class="history-section">
            <div class="section-heading">
                <h2>Your full history</h2>
                <p>All scans stored for your account are shown below. Use the dashboard to submit a new scan.</p>
            </div>
            <div class="history-table">
                <table>
                    <thead>
                        <tr>
                            <th>Content</th>
                            <th>Verdict</th>
                            <th>Confidence</th>
                            <th>Model</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentScans): ?>
                            <?php foreach ($recentScans as $scan): ?>
                                <?php
                                    $historyLabel = $scan['verdict'];
                                    $historyClass = in_array($historyLabel, ['REAL', 'VERIFIED'], true)
                                        ? 'status-safe'
                                        : ($historyLabel === 'NEEDS_REVIEW' ? 'status-warning' : 'status-danger');
                                    $historyText = [
                                        'VERIFIED' => 'Verified',
                                        'NEEDS_REVIEW' => 'Needs Review',
                                        'REAL' => 'Authentic',
                                        'FAKE' => 'Fake',
                                    ][$historyLabel] ?? $historyLabel;
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(preview_text($scan['content'])); ?></td>
                                    <td class="<?php echo $historyClass; ?>"><?php echo htmlspecialchars($historyText); ?></td>
                                    <td><?php echo $scan['confidence'] !== null ? htmlspecialchars($scan['confidence'] . '%') : 'N/A'; ?></td>
                                    <td><?php echo htmlspecialchars($scan['model_name'] ?? 'unknown'); ?></td>
                                    <td><?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($scan['created_at']))); ?></td>
                                    <td>
                                        <form action="" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this scan?');">
                                            <input type="hidden" name="scan_id" value="<?php echo htmlspecialchars($scan['scan_id']); ?>">
                                            <button type="submit" name="delete_scan" class="btn-delete">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">No scans yet<?php echo $search ? ' matching your search' : ''; ?>. Head back to the dashboard to run your first verification.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
