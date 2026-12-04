<?php
require_once '../auth.php';
requireRole('admin');
require_once '../dashboard_helpers.php';
require_once __DIR__ . '/../notification_helpers.php';

// The account's current admin_level is refreshed by requireRole().
$isSuperAdmin = ($_SESSION['admin_level'] ?? null) === 'super';
$adminType = $isSuperAdmin ? 'Super Admin' : 'Normal Admin';
$name = $_SESSION['full_name'] ?? 'Admin';
$nowSql = dashboardNow()->format('Y-m-d H:i:s');
$conn->query("SET time_zone = '+08:00'");

$error = '';
$stats = null;
$recentBookings = [];
$recentTransactions = [];
try {
    $stmt = $conn->prepare(
        "SELECT
            (SELECT COUNT(*) FROM users WHERE role = 'member' AND status = 'active') AS active_members,
            (SELECT COUNT(*) FROM users WHERE role = 'trainer' AND status = 'active') AS active_trainers,
            (SELECT COUNT(DISTINCT m.member_id)
               FROM member_memberships m
               JOIN users u ON u.user_id = m.member_id
              WHERE u.role = 'member' AND u.status = 'active'
                AND m.status = 'valid' AND m.start_at <= ? AND m.end_at > ?) AS active_memberships,
            (SELECT COUNT(*) FROM trainer_bookings
              WHERE status = 'pending' AND start_time > ?) AS pending_requests,
            (SELECT COUNT(*) FROM trainer_bookings
              WHERE status = 'confirmed' AND start_time > ?) AS upcoming_sessions,
            (SELECT COUNT(*) FROM gym_articles WHERE status = 'published') AS published_articles,
            (SELECT COALESCE(SUM(balance), 0) FROM member_wallets) AS demo_wallet_balance"
    );
    $stmt->bind_param('ssss', $nowSql, $nowSql, $nowSql, $nowSql);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT b.booking_id, b.start_time, b.status, b.priority_booking,
                b.payment_method, b.payment_status,
                u.full_name AS member_name, t.full_name AS trainer_name
           FROM trainer_bookings b
           JOIN users u ON u.user_id = b.member_id
           JOIN users t ON t.user_id = b.trainer_id
          ORDER BY b.created_at DESC, b.booking_id DESC LIMIT 6"
    );
    $stmt->execute();
    $recentBookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT x.transaction_type, x.amount, x.created_at, u.full_name AS member_name
           FROM wallet_transactions x
           JOIN member_wallets w ON w.wallet_id = x.wallet_id
           JOIN users u ON u.user_id = w.member_id
          ORDER BY x.transaction_id DESC LIMIT 5"
    );
    $stmt->execute();
    $recentTransactions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Unable to load dashboard statistics. Please verify that Steps 10–17 database updates are installed.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | AF Gym</title>
    <link rel="stylesheet" href="../style.css?v=step22_ui_1">
    <script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar afdash-navbar">
    <a href="../index.php" class="logo">AF<span>GYM</span></a>
    
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation" class="afdash-nav">
        <a href="dashboard.php" aria-current="page">Dashboard</a>
        <a href="manage_memberships.php">Members</a>
        <a href="manage_trainers.php">Trainers</a>
        <a href="articles.php">Articles</a>
        <a href="support_messages.php">Support Messages</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="afdash-page">
    <div class="afdash-hero">
        <div>
            <p class="afdash-eyebrow">ADMIN CONTROL PANEL · MYT</p>
            <h1>Admin Dashboard</h1>
            <p>Welcome back, <strong><?php echo dashboardEscape($name); ?></strong>. An overview of your gym's activity.</p>
        </div>
        <span class="afdash-role"><?php echo dashboardEscape($adminType); ?></span>
    </div>

    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo dashboardEscape($error); ?></div>
    <?php else: ?>
        <section aria-labelledby="admin-overview-heading">
            <div class="afdash-section-header"><h2 id="admin-overview-heading">System Overview</h2><small>Live data · <?php echo dashboardEscape(dashboardNow()->format('d M Y')); ?></small></div>
            <div class="afdash-stats">
                <div class="afdash-stat"><span>Active Members</span><strong><?php echo (int) $stats['active_members']; ?></strong><small>Active member accounts</small></div>
                <div class="afdash-stat"><span>Active Trainers</span><strong><?php echo (int) $stats['active_trainers']; ?></strong><small>Available trainer accounts</small></div>
                <div class="afdash-stat"><span>Current Memberships</span><strong><?php echo (int) $stats['active_memberships']; ?></strong><small>Currently effective plans</small></div>
                <div class="afdash-stat"><span>Pending Bookings</span><strong><?php echo (int) $stats['pending_requests']; ?></strong><small>Future requests to review</small></div>
                <div class="afdash-stat"><span>Confirmed Sessions</span><strong><?php echo (int) $stats['upcoming_sessions']; ?></strong><small>Upcoming confirmed sessions</small></div>
                <div class="afdash-stat"><span>Published Content</span><strong><?php echo (int) $stats['published_articles']; ?></strong><small>Articles and fitness stories</small></div>
            </div>
        </section>
    <?php endif; ?>

    <section aria-labelledby="admin-actions-heading" class="afdash-section">
        <div class="afdash-section-header"><h2 id="admin-actions-heading">Management Shortcuts</h2></div>
        <div class="afdash-actions">
            <?php if ($isSuperAdmin): ?>
                <a class="afdash-action" href="manage_admins.php"><strong>Manage Admins</strong><span>Create and manage administrator accounts</span><em>Open →</em></a>
            <?php endif; ?>
            <a class="afdash-action" href="manage_memberships.php"><strong>Member Memberships</strong><span>View member plans and expiry dates</span><em>Open →</em></a>
            <a class="afdash-action" href="manage_trainers.php"><strong>Trainers</strong><span>Profiles, accounts and session prices</span><em>Open →</em></a>
            <a class="afdash-action" href="#admin-recent-bookings"><strong>Booking Activity</strong><span>Review recent bookings (read-only)</span><em>View ↓</em></a>
            <a class="afdash-action" href="membership_plans.php"><strong>Membership Plans</strong><span>Manage Basic, Premium and VIP pricing</span><em>Open →</em></a>
            <a class="afdash-action" href="analytics.php"><strong>Gym Analytics</strong><span>Booking trends, active plans and membership credits</span><em>View charts →</em></a>
            <a class="afdash-action" href="export_reports.php"><strong>Export Reports</strong><span>Download members, trainers, bookings, wallet and analytics data in Excel</span><em>Download XLSX →</em></a>
            <a class="afdash-action" href="wallets.php"><strong>Member Wallets</strong><span>Review wallet balances and transactions</span><em>Open →</em></a>
            <a class="afdash-action" href="articles.php"><strong>Articles &amp; Stories</strong><span>Create, publish and manage content</span><em>Open →</em></a>
            <a class="afdash-action" href="support_messages.php"><strong>Support Messages</strong><span>Respond to Member and Trainer questions</span><em>Open inbox →</em></a>
        </div>
    </section>

    <?php if ($error === ''): ?>
    <div class="afdash-panels">
        <section class="afdash-panel" id="admin-recent-bookings" aria-labelledby="admin-bookings-heading">
            <div class="afdash-section-header"><h2 id="admin-bookings-heading">Recent Bookings</h2><small>Newest first · read-only</small></div>
            <?php if (!$recentBookings): ?>
                <p class="afdash-empty">No bookings recorded yet.</p>
            <?php else: ?>
                <div class="afdash-list">
                <?php foreach ($recentBookings as $booking): ?>
                    <div class="afdash-list-item">
                        <div class="afdash-list-top"><strong>#<?php echo (int) $booking['booking_id']; ?> · <?php echo dashboardEscape($booking['member_name']); ?></strong>
                            <span class="afdash-pill <?php echo dashboardEscape(dashboardBookingStatusClass($booking['status'])); ?>"><?php echo dashboardEscape(dashboardBookingStatusLabel($booking['status'])); ?></span></div>
                        <p>Trainer: <?php echo dashboardEscape($booking['trainer_name']); ?> · <?php echo dashboardEscape(dashboardDate($booking['start_time'])); ?> MYT</p>
                        <p><?php echo dashboardEscape(dashboardPaymentLabel($booking['payment_method'], $booking['payment_status'])); ?><?php if ((int) $booking['priority_booking'] === 1): ?> · <span class="afdash-vip">VIP Priority</span><?php endif; ?></p>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="afdash-panel" aria-labelledby="admin-wallet-heading">
            <div class="afdash-section-header"><h2 id="admin-wallet-heading">Wallet Activity</h2><a href="wallets.php">View all →</a></div>
            <p class="afdash-money">RM <?php echo dashboardEscape(dashboardMoney($stats['demo_wallet_balance'])); ?></p>
            <p class="afdash-subtle">Combined member test-credit balance, not real revenue.</p>
            <?php if (!$recentTransactions): ?>
                <p class="afdash-empty">No wallet transactions yet.</p>
            <?php else: ?>
                <div class="afdash-list">
                <?php foreach ($recentTransactions as $tx): ?>
                    <div class="afdash-transaction">
                        <div><strong><?php echo dashboardEscape($tx['member_name']); ?></strong><small><?php echo dashboardEscape(ucwords(str_replace('_', ' ', $tx['transaction_type']))); ?> · <?php echo dashboardEscape(dashboardDate($tx['created_at'], 'd M, H:i')); ?></small></div>
                        <strong class="<?php echo in_array($tx['transaction_type'], ['top_up', 'refund'], true) ? 'afdash-positive' : 'afdash-negative'; ?>"><?php echo in_array($tx['transaction_type'], ['top_up', 'refund'], true) ? '+' : '−'; ?> RM <?php echo dashboardEscape(dashboardMoney($tx['amount'])); ?></strong>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <?php endif; ?>
    <?php include __DIR__ . '/analytics_panels.php'; ?>
</main>
</body>
</html>
