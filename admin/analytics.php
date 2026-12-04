<?php
require_once __DIR__ . '/../auth.php';
requireRole('admin');
require_once __DIR__ . '/../dashboard_helpers.php';
$nowSql = dashboardNow()->format('Y-m-d H:i:s');
$conn->query("SET time_zone = '+08:00'");
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gym Analytics | AF Gym</title><link rel="stylesheet" href="../style.css?v=afgym_stats_1"><script src="../assets/ui.js?v=step19_ui_1" defer></script></head>
<body><header class="navbar"><a href="../index.php" class="logo">AF<span>GYM</span></a><button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu"><span class="af-nav-toggle-bars" aria-hidden="true"></span><span class="af-nav-toggle-text">Menu</span></button><nav id="af-primary-nav" aria-label="Primary navigation"><a href="dashboard.php">Dashboard</a><a href="analytics.php" aria-current="page">Analytics</a><a href="export_reports.php">Export Reports</a><a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a></nav></header>
<main class="afdash-page"><div class="afdash-hero"><div><p class="afdash-eyebrow">ADMIN REPORTING</p><h1>Gym Analytics</h1><p>Booking activity, current membership plans and virtual wallet payments.</p></div></div>
<?php include __DIR__ . '/analytics_panels.php'; ?>
<p class="af-analytics-footnote">This report refreshes when you open the page. Historic activity is grouped using the MySQL session timezone (+08:00).</p>
</main></body></html>
