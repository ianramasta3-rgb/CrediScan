<?php
require 'auth.php';
require_login();
require 'connection.php';
require 'database_setup.php';

ensure_database_schema($conn);

$scanInput = '';
$scanResult = null;
$scanError = '';
$modelAccuracy = null;
$bestModelName = null;
$datasetRows = null;
$labelCounts = [];
$recentScans = [];

function preview_text(string $content, int $limit = 95): string
{
    return strlen($content) > $limit ? substr($content, 0, $limit) . '...' : $content;
}

function percent_value(?array $probabilities, string $label): string
{
    if (!$probabilities || !isset($probabilities[$label])) {
        return '0';
    }

    return (string) round($probabilities[$label] * 100, 2);
}

$reportPath = __DIR__ . DIRECTORY_SEPARATOR . 'models' . DIRECTORY_SEPARATOR . 'training_report.json';
if (is_file($reportPath)) {
    $report = json_decode(file_get_contents($reportPath), true);
    if (is_array($report) && isset($report['best_model'], $report['models'])) {
        $bestModelName = $report['best_model'];
        $datasetRows = $report['dataset']['rows'] ?? null;
        $labelCounts = $report['dataset']['label_counts'] ?? [];
        foreach ($report['models'] as $modelReport) {
            if (($modelReport['model'] ?? '') === $report['best_model']) {
                $modelAccuracy = round(($modelReport['accuracy'] ?? 0) * 100, 2);
                break;
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $scanInput = trim($_POST['scan_input'] ?? '');

    if ($scanInput === '') {
        $scanError = 'Please enter a headline or article text to scan.';
    } else {
        $pythonPath = 'C:\Users\User\AppData\Local\Programs\Python\Python313\python.exe';
        $scriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'predict_news_enhanced.py';
        $modelPath = __DIR__ . DIRECTORY_SEPARATOR . 'models' . DIRECTORY_SEPARATOR . 'best_fake_news_model.joblib';

        if (!is_file($scriptPath) || !is_file($modelPath)) {
            $scanError = 'The fake news model is not ready yet. Train it first.';
        } else {
            $command = escapeshellarg($pythonPath)
                . ' ' . escapeshellarg($scriptPath)
                . ' --model ' . escapeshellarg($modelPath)
                . ' --text ' . escapeshellarg($scanInput);

            $output = shell_exec($command);
            $decoded = json_decode($output ?? '', true);

            if (is_array($decoded) && isset($decoded['label'])) {
                $scanResult = $decoded;
                $confidencePercent = isset($decoded['confidence']) ? round($decoded['confidence'] * 100, 2) : null;
                $storedVerdict = $decoded['final_label'] ?? $decoded['label'];

                $stmt = $conn->prepare("
                    INSERT INTO scan_history (user_id, content, verdict, confidence, model_name)
                    VALUES (:user_id, :content, :verdict, :confidence, :model_name)
                ");
                $stmt->execute([
                    ':user_id' => $_SESSION['user_id'],
                    ':content' => $scanInput,
                    ':verdict' => $storedVerdict,
                    ':confidence' => $confidencePercent,
                    ':model_name' => $decoded['model'] ?? $bestModelName,
                ]);
            } else {
                $scanError = 'The scanner could not read the model response.';
            }
        }
    }
}

$search = trim($_GET['search'] ?? '');
$query = "
    SELECT content, verdict, confidence, model_name, created_at
    FROM scan_history
    WHERE user_id = :user_id
";
$params = [':user_id' => $_SESSION['user_id']];

if ($search !== '') {
    $query .= " AND content LIKE :search";
    $params[':search'] = '%' . $search . '%';
}

$query .= " ORDER BY created_at DESC LIMIT 8";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$recentScans = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CrediScan | AI News Verification</title>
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
                    <li><a class="nav-item active" href="#scanner">Dashboard</a></li>
                    <li><a class="nav-item" href="scan_history.php">Scan History</a></li>
                    <li><a class="nav-item" href="#model">Model Report</a></li>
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
                <span class="eyebrow">Verification Workspace</span>
                <h1>News Verification</h1>
                <p>Analyze suspicious headlines and article text with your trained model.</p>
            </div>
            <div class="model-pill">
                <span>Active model</span>
                <strong><?php echo htmlspecialchars(str_replace('_', ' ', $bestModelName ?? 'not trained')); ?></strong>
            </div>
        </header>

        <section id="scanner" class="scanner-container">
            <form action="" method="POST" class="scan-form">
                <div class="scanner-header">
                    <div>
                        <span class="section-kicker">Scanner</span>
                        <h2>Article Analysis</h2>
                    </div>
                    <span class="model-status<?php echo $bestModelName ? '' : ' model-status-warning'; ?>"><?php echo $bestModelName ? 'Model ready' : 'Training needed'; ?></span>
                </div>
                <label for="scan_input">Article text</label>
                <textarea id="scan_input" name="scan_input" placeholder="Paste a headline, paragraph, or full article here..."><?php echo htmlspecialchars($scanInput); ?></textarea>
                <div class="scan-actions">
                    <span><?php echo htmlspecialchars(number_format(strlen($scanInput))); ?> characters</span>
                    <button type="submit" class="btn-scan">Scan Article</button>
                </div>
            </form>
        </section>

        <?php if ($scanError): ?>
            <section class="scan-message scan-error">
                <?php echo htmlspecialchars($scanError); ?>
            </section>
        <?php endif; ?>

        <section class="stats-grid" id="model">
            <div class="card verdict-card">
                <h3>Model Verdict</h3>
                <?php
                    $label = $scanResult['label'] ?? 'READY';
                    $finalLabel = $scanResult['final_label'] ?? $label;
                    $isReal = $label === 'REAL';
                    $statusClass = in_array($finalLabel, ['REAL', 'VERIFIED'], true) ? 'status-safe' : (in_array($finalLabel, ['FAKE'], true) ? 'status-danger' : 'status-warning');
                    $verdictMap = [
                        'VERIFIED' => 'Verified',
                        'NEEDS_REVIEW' => 'Needs Review',
                        'REAL' => 'Authentic',
                        'FAKE' => 'Fake',
                        'READY' => 'Waiting',
                    ];
                    $verdictText = $verdictMap[$finalLabel] ?? $finalLabel;
                    $confidence = isset($scanResult['confidence']) ? round($scanResult['confidence'] * 100, 2) : null;
                ?>
                <div class="result-value <?php echo $statusClass; ?>"><?php echo htmlspecialchars($verdictText); ?></div>
                <p class="card-note">
                    <?php echo $scanResult ? htmlspecialchars($scanResult['final_summary'] ?? 'Model and verification result') : 'Submit text to scan'; ?>
                </p>
            </div>

            <div class="card">
                <h3>Confidence Level</h3>
                <div class="result-value"><?php echo $confidence !== null ? htmlspecialchars($confidence . '%') : 'N/A'; ?></div>
                <div class="confidence-track">
                    <div class="confidence-fill" style="width: <?php echo $confidence !== null ? htmlspecialchars((string) $confidence) : '0'; ?>%;"></div>
                </div>
                <p class="card-note">Calibrated probability for this verdict</p>
            </div>

            <div class="card">
                <h3>Test Accuracy</h3>
                <div class="result-value"><?php echo $modelAccuracy ? htmlspecialchars($modelAccuracy . '%') : 'N/A'; ?></div>
                <p class="card-note">Held-out dataset performance</p>
            </div>
        </section>

        <?php if ($scanResult): ?>
            <?php
                $analysis = $scanResult['analysis'] ?? [];
                $verification = $scanResult['verification'] ?? [];
                $stats = $analysis['text_stats'] ?? [];
                $probabilities = $scanResult['probabilities'] ?? [];
                $fakePercent = percent_value($probabilities, 'FAKE');
                $realPercent = percent_value($probabilities, 'REAL');
            ?>
            <section class="analysis-panel">
                <div class="analysis-header">
                    <div>
                        <h2>Smart Analysis</h2>
                        <p>The system checks model confidence, text structure, and the strongest matched signals.</p>
                    </div>
                    <span class="risk-badge <?php echo $label === 'FAKE' ? 'risk-danger' : 'risk-safe'; ?>">
                        <?php echo htmlspecialchars($analysis['risk_level'] ?? 'Needs review'); ?>
                    </span>
                </div>

                <div class="verification-box">
                    <div>
                        <h3>Live Verification</h3>
                        <p><?php echo htmlspecialchars($verification['status'] ?? 'Verification not available'); ?></p>
                        <?php if (!empty($verification['query'])): ?>
                            <small>Search query: <?php echo htmlspecialchars($verification['query']); ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="verification-counts">
                        <span><strong><?php echo htmlspecialchars(number_format($verification['trusted_matches'] ?? 0)); ?></strong> trusted matches</span>
                        <span><strong><?php echo htmlspecialchars(number_format($verification['total_matches'] ?? 0)); ?></strong> related results</span>
                    </div>
                </div>

                <?php if (!empty($verification['sources'])): ?>
                    <div class="source-list">
                        <?php foreach ($verification['sources'] as $source): ?>
                            <a href="<?php echo htmlspecialchars($source['url']); ?>" target="_blank" rel="noopener">
                                <span><?php echo htmlspecialchars(preview_text($source['title'], 70)); ?></span>
                                <small><?php echo htmlspecialchars($source['domain']); ?><?php echo !empty($source['trusted']) ? ' - trusted' : ''; ?></small>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="probability-grid">
                    <div>
                        <div class="probability-row">
                            <span>Fake probability</span>
                            <strong><?php echo htmlspecialchars($fakePercent); ?>%</strong>
                        </div>
                        <div class="confidence-track">
                            <div class="confidence-fill danger-fill" style="width: <?php echo htmlspecialchars($fakePercent); ?>%;"></div>
                        </div>
                    </div>
                    <div>
                        <div class="probability-row">
                            <span>Real probability</span>
                            <strong><?php echo htmlspecialchars($realPercent); ?>%</strong>
                        </div>
                        <div class="confidence-track">
                            <div class="confidence-fill safe-fill" style="width: <?php echo htmlspecialchars($realPercent); ?>%;"></div>
                        </div>
                    </div>
                </div>

                <div class="analysis-grid">
                    <div class="analysis-card">
                        <h3>Text Diagnostics</h3>
                        <div class="metric-list">
                            <span>Words <strong><?php echo htmlspecialchars(number_format($stats['words'] ?? 0)); ?></strong></span>
                            <span>Sentences <strong><?php echo htmlspecialchars(number_format($stats['sentences'] ?? 0)); ?></strong></span>
                            <span>Reading time <strong><?php echo htmlspecialchars(number_format($stats['reading_time_minutes'] ?? 0)); ?> min</strong></span>
                            <span>Emphasis marks <strong><?php echo htmlspecialchars(number_format(($stats['exclamation_marks'] ?? 0) + ($stats['question_marks'] ?? 0))); ?></strong></span>
                        </div>
                    </div>

                    <div class="analysis-card">
                        <h3>Model Signal Terms</h3>
                        <?php if (!empty($analysis['signal_terms'])): ?>
                            <div class="term-list">
                                <?php foreach ($analysis['signal_terms'] as $term): ?>
                                    <span><?php echo htmlspecialchars($term['term']); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="muted-line">No strong signal terms were isolated for this scan.</p>
                        <?php endif; ?>
                    </div>

                    <div class="analysis-card recommendations-card">
                        <h3>Recommended Checks</h3>
                        <?php if (!empty($analysis['recommendations'])): ?>
                            <ul class="recommendation-list">
                                <?php foreach ($analysis['recommendations'] as $recommendation): ?>
                                    <li><?php echo htmlspecialchars($recommendation); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <section class="insight-grid">
            <div class="card">
                <h3>Dataset</h3>
                <div class="result-value"><?php echo $datasetRows ? htmlspecialchars(number_format($datasetRows)) : 'N/A'; ?></div>
                <p class="muted-line">Rows used for model training</p>
            </div>
            <div class="card">
                <h3>Label Balance</h3>
                <div class="split-metric">
                    <span>Fake: <?php echo htmlspecialchars(number_format($labelCounts['FAKE'] ?? 0)); ?></span>
                    <span>Real: <?php echo htmlspecialchars(number_format($labelCounts['REAL'] ?? 0)); ?></span>
                </div>
                <p class="muted-line">Balanced source dataset</p>
            </div>
        </section>

        <section id="history" class="history-section">
            <div class="section-heading">
                <h2>Recent Scans</h2>
                <p>Your latest verification checks are saved automatically.</p>
            </div>

            <section class="scanner-container">
                <form action="" method="GET" class="scan-form">
                    <div class="scanner-header">
                        <div>
                            <span class="section-kicker">Search</span>
                            <h2>Filter Your Scans</h2>
                        </div>
                    </div>
                    <label for="search">Search content</label>
                    <input id="search" type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Enter keywords to search in your scan content...">
                    <div class="scan-actions">
                        <button type="submit" class="btn-scan">Search</button>
                        <?php if ($search): ?>
                            <a href="dashboard.php#history" class="btn-scan">Clear Search</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <div class="history-table">
                <table>
                    <thead>
                        <tr>
                            <th>Content</th>
                            <th>Verdict</th>
                            <th>Confidence</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentScans): ?>
                            <?php foreach ($recentScans as $scan): ?>
                                <?php
                                    $historyLabel = $scan['verdict'];
                                    $historyClass = in_array($historyLabel, ['REAL', 'VERIFIED'], true) ? 'status-safe' : ($historyLabel === 'NEEDS_REVIEW' ? 'status-warning' : 'status-danger');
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
                                    <td><?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($scan['created_at']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="empty-state">No scans yet<?php echo $search ? ' matching your search' : ''; ?>. Submit an article above to begin.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

</body>
</html>
