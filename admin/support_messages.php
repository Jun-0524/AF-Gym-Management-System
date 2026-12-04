<?php
require_once __DIR__ . '/../auth.php';
requireRole('admin');
require_once __DIR__ . '/../support_helpers.php';
require_once __DIR__ . '/../notification_helpers.php';
$conn->query("SET time_zone = '+08:00'");
$filter = $_GET['status'] ?? 'all';
if (!is_string($filter) || !in_array($filter, ['all', 'open', 'answered', 'resolved'], true)) $filter = 'all';
$error = '';
$requests = [];
$counts = ['open' => 0, 'answered' => 0, 'resolved' => 0];
try {
    $stmt = $conn->prepare('SELECT status, COUNT(*) AS total FROM support_tickets GROUP BY status');
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $counts[$row['status']] = (int) $row['total'];
    }
    $stmt->close();
    $stmt = $conn->prepare("SELECT t.ticket_id, t.subject, t.category, t.status, t.created_at, t.updated_at,
            u.full_name AS requester_name, u.role AS requester_role,
            (SELECT COUNT(*) FROM support_messages m WHERE m.ticket_id = t.ticket_id) AS message_count
        FROM support_tickets t
        JOIN users u ON u.user_id = t.requester_id
        WHERE (? = 'all' OR t.status = ?)
        ORDER BY CASE t.status WHEN 'open' THEN 0 WHEN 'answered' THEN 1 ELSE 2 END,
                 t.updated_at DESC, t.ticket_id DESC LIMIT 150");
    $stmt->bind_param('ss', $filter, $filter);
    $stmt->execute();
    $requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    error_log('AF Gym support inbox error: ' . $ex->getMessage());
    $error = 'Support Center has not been installed yet. Import database/support_upgrade.sql into af_gymmanagement_v2_db using phpMyAdmin.';
}
$total = array_sum($counts);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Support Messages | AF Gym</title>
<link rel="stylesheet" href="../style.css?v=support_v1">
<script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar afdash-navbar">
<a class="logo" href="../index.php">AF<span>GYM</span></a>
<button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu"><span class="af-nav-toggle-bars" aria-hidden="true"></span><span class="af-nav-toggle-text">Menu</span></button>
<nav id="af-primary-nav" aria-label="Primary navigation"><a href="dashboard.php">Dashboard</a><a href="manage_memberships.php">Members</a><a href="manage_trainers.php">Trainers</a><a href="support_messages.php" aria-current="page">Support Messages</a><?= gymNotificationNav($conn, (int) $_SESSION['user_id']) ?><a href="../logout.php">Logout</a></nav>
</header>
<main class="afdash-page gym-support-page">
<div class="afdash-hero"><div><p class="afdash-eyebrow">ADMIN CONTROL PANEL · HELP DESK</p><h1>Support Messages</h1><p>Reply to questions from Members and Trainers. Update ticket status when an issue is resolved.</p></div><span class="afdash-role">Admin Inbox</span></div>
<?php if ($error !== ''): ?>
    <div class="error-message" role="alert"><?= supportEscape($error) ?></div>
<?php else: ?>
    <div class="afdash-stats afdash-stats--four gym-support-stats">
        <div class="afdash-stat"><span>All Requests</span><strong><?= $total ?></strong><small>Lifetime tickets</small></div>
        <div class="afdash-stat"><span>Need Response</span><strong><?= $counts['open'] ?></strong><small>New or updated by requester</small></div>
        <div class="afdash-stat"><span>Admin Replied</span><strong><?= $counts['answered'] ?></strong><small>Awaiting member / trainer</small></div>
        <div class="afdash-stat"><span>Resolved</span><strong><?= $counts['resolved'] ?></strong><small>Closed requests</small></div>
    </div>
    <section class="afdash-panel">
        <div class="gym-support-inbox-top"><h2>Support Inbox</h2><div class="gym-support-filter" aria-label="Filter support tickets">
            <?php foreach (['all'=>'All','open'=>'Need Response','answered'=>'Replied','resolved'=>'Resolved'] as $key=>$label): ?>
                <a href="support_messages.php?status=<?= supportEscape($key) ?>" class="<?= $filter===$key ? 'gym-support-filter-active':'' ?>"><?= supportEscape($label) ?></a>
            <?php endforeach; ?>
        </div></div>
        <?php if (!$requests): ?><p class="afdash-empty">There are no support requests in this category.</p>
        <?php else: ?><div class="gym-support-ticket-list">
            <?php foreach ($requests as $ticket): ?>
            <a class="gym-support-ticket" href="../contact_admin.php?ticket=<?= (int) $ticket['ticket_id'] ?>">
                <div><strong>#<?= (int) $ticket['ticket_id'] ?> · <?= supportEscape($ticket['subject']) ?></strong>
                <small><?= supportEscape($ticket['requester_name']) ?> (<?= supportEscape(ucfirst($ticket['requester_role'])) ?>) · <?= supportEscape($ticket['category']) ?> · <?= (int) $ticket['message_count'] ?> message(s) · Updated <?= supportEscape($ticket['updated_at']) ?> MYT</small></div>
                <span class="gym-support-status gym-support-status-<?= supportEscape($ticket['status']) ?>"><?= supportEscape(supportStatusLabel($ticket['status'])) ?></span>
            </a>
            <?php endforeach; ?>
        </div><p class="afdash-subtle">Showing up to 150 most recently updated matching tickets.</p><?php endif; ?>
    </section>
<?php endif; ?>
</main></body></html>
