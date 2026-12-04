<?php
require_once __DIR__ . '/../auth.php';
requireRole('admin');
require_once __DIR__ . '/export_report_queries.php';
$definitions = gymReportDefinitions();
$csrf = gymCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Export Reports | AF Gym</title>
    <link rel="stylesheet" href="../style.css?v=export_reports_v1">
    <script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar">
    <a href="../index.php" class="logo">AF<span>GYM</span></a>
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span><span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation">
        <a href="dashboard.php">Dashboard</a>
        <a href="analytics.php">Analytics</a>
        <a href="export_reports.php" aria-current="page">Export Reports</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="afdash-page af-export-page">
    <div class="afdash-hero">
        <div>
            <p class="afdash-eyebrow">ADMIN CONTROL PANEL</p>
            <h1>Export Reports</h1>
            <p>Download current AF Gym database reports in one Excel workbook. Select the worksheets you need.</p>
        </div>
        <span class="afdash-role">XLSX</span>
    </div>
    <div class="af-export-layout">
        <section class="afdash-panel">
            <h2>Select Report Data</h2>
            <p class="af-export-help">All six reports are selected by default. Your download will contain a separate worksheet for each selection.</p>
            <form method="POST" action="download_reports.php" class="af-export-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="af-export-checks">
                    <?php foreach ($definitions as $key => $definition): ?>
                    <label class="af-export-option">
                        <input type="checkbox" name="sheets[]" value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>" checked>
                        <span><strong><?php echo htmlspecialchars($definition['name'], ENT_QUOTES, 'UTF-8'); ?></strong><small><?php echo htmlspecialchars($definition['note'], ENT_QUOTES, 'UTF-8'); ?></small></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="af-export-toolbar">
                    <span>Format: <strong>Microsoft Excel (.xlsx)</strong></span>
                    <button class="auth-button" type="submit">Download Excel Workbook</button>
                </div>
            </form>
        </section>
        <aside class="afdash-panel af-export-info">
            <h2>About this export</h2>
            <p><strong>Admin access only.</strong> Both Super Admin and Normal Admin can export reports.</p>
            <p>The exported workbook has purple headings, filters, frozen header rows, numeric amounts, and Malaysia-time date columns.</p>
            <p>All matching database records are exported (no 200-row dashboard limit). Analytics includes the latest six months and current plan distribution.</p>
            <p class="af-export-caution">This report may include names, emails, and payment history. Store the file privately and share it only with authorized staff. Passwords and password hashes are never exported.</p>
            <p class="af-export-caution">Wallet amounts are virtual credits used for testing, not real financial revenue.</p>
        </aside>
    </div>
</main>
</body>
</html>
