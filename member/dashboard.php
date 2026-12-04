<?php
require_once '../auth.php';
requireRole('member');
require_once __DIR__ . '/../notification_helpers.php';
require_once '../dashboard_helpers.php';

$memberId = (int) $_SESSION['user_id'];
$memberName = $_SESSION['full_name'] ?? 'Member';
$nowSql = dashboardNow()->format('Y-m-d H:i:s');
$conn->query("SET time_zone = '+08:00'");

$error = '';
$membership = null;
$walletBalance = '0.00';
$pendingCount = 0;
$confirmedCount = 0;
$scheduledCycles = 0;
$upcomingBookings = [];
$latestArticles = [];
try {
    // Show only the currently effective membership; an upcoming paid renewal
    // is shown separately so we don't incorrectly label it active.
    $stmt = $conn->prepare(
        "SELECT m.membership_id, m.start_at, m.end_at, m.free_sessions_total,
                m.free_sessions_used, m.priority_booking, m.source, p.name AS plan_name
           FROM member_memberships m
           JOIN membership_plans p ON p.plan_id = m.plan_id
          WHERE m.member_id = ? AND m.status = 'valid'
            AND m.start_at <= ? AND m.end_at > ?
          ORDER BY m.start_at DESC, m.membership_id DESC LIMIT 1"
    );
    $stmt->bind_param('iss', $memberId, $nowSql, $nowSql);
    $stmt->execute();
    $membership = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total FROM member_memberships
          WHERE member_id = ? AND status = 'valid' AND start_at > ?"
    );
    $stmt->bind_param('is', $memberId, $nowSql);
    $stmt->execute();
    $scheduledCycles = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    $stmt = $conn->prepare('SELECT balance FROM member_wallets WHERE member_id = ? LIMIT 1');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $wallet = $stmt->get_result()->fetch_assoc();
    $walletBalance = $wallet ? (string) $wallet['balance'] : '0.00';
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT
           COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
           COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed_count
         FROM trainer_bookings
         WHERE member_id = ? AND start_time > ? AND status IN ('pending', 'confirmed')"
    );
    $stmt->bind_param('is', $memberId, $nowSql);
    $stmt->execute();
    $counts = $stmt->get_result()->fetch_assoc();
    $pendingCount = (int) $counts['pending_count'];
    $confirmedCount = (int) $counts['confirmed_count'];
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT b.booking_id, b.start_time, b.status, b.payment_method,
                b.payment_status, t.full_name AS trainer_name
           FROM trainer_bookings b
           JOIN users t ON t.user_id = b.trainer_id
          WHERE b.member_id = ? AND b.status IN ('pending','confirmed') AND b.start_time > ?
          ORDER BY b.start_time ASC, b.booking_id ASC LIMIT 5"
    );
    $stmt->bind_param('is', $memberId, $nowSql);
    $stmt->execute();
    $upcomingBookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT article_id, title, article_type, published_at
           FROM gym_articles WHERE status = 'published'
          ORDER BY published_at DESC, article_id DESC LIMIT 3"
    );
    $stmt->execute();
    $latestArticles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Unable to load your dashboard. Please verify the Membership, Wallet, Booking and Articles database updates.';
}
$vipTotal = $membership ? (int) $membership['free_sessions_total'] : 0;
$vipUsed = $membership ? (int) $membership['free_sessions_used'] : 0;
$vipRemaining = max(0, $vipTotal - $vipUsed);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Member Dashboard | AF Gym</title>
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
        <a href="membership.php">Membership</a>
        <a href="trainers.php">Trainers</a>
        <a href="my_bookings.php">Bookings</a>
        <a href="wallet.php">Wallet</a>
        <a href="../articles.php">Articles</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="afdash-page">
    <div class="afdash-hero">
        <div>
            <p class="afdash-eyebrow">MEMBER WORKSPACE · MYT</p>
            <h1>Member Dashboard</h1>
            <p>Welcome back, <strong><?php echo dashboardEscape($memberName); ?></strong>. Your membership and training at a glance.</p>
        </div>
        <span class="afdash-role"><?php echo $membership ? dashboardEscape($membership['plan_name']) . ' Member' : 'Member Account'; ?></span>
    </div>
    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo dashboardEscape($error); ?></div>
    <?php else: ?>
    <section aria-labelledby="member-overview-heading">
        <div class="afdash-section-header"><h2 id="member-overview-heading">Your Overview</h2><small>Updated on page load · MYT</small></div>
        <div class="afdash-stats afdash-stats--four">
            <div class="afdash-stat"><span>Current Plan</span><strong class="afdash-stat-text"><?php echo $membership ? dashboardEscape($membership['plan_name']) : 'No Active Plan'; ?></strong><small><?php echo $membership ? 'Expires ' . dashboardEscape(dashboardDate($membership['end_at'], 'd M Y')) : 'Choose a membership to start'; ?></small></div>
            <div class="afdash-stat"><span>Wallet Balance</span><strong class="afdash-stat-text">RM <?php echo dashboardEscape(dashboardMoney($walletBalance)); ?></strong><small>Test credits only</small></div>
            <div class="afdash-stat"><span>Pending Bookings</span><strong><?php echo $pendingCount; ?></strong><small>Awaiting trainer approval</small></div>
            <div class="afdash-stat"><span>Confirmed Sessions</span><strong><?php echo $confirmedCount; ?></strong><small>Upcoming training sessions</small></div>
        </div>
    </section>
    <?php endif; ?>

    <section class="afdash-section" aria-labelledby="member-shortcuts-heading">
        <div class="afdash-section-header"><h2 id="member-shortcuts-heading">Quick Actions</h2></div>
        <div class="afdash-actions">
            <a href="membership.php" class="afdash-action"><strong>My Membership</strong><span>View your current plan, renewals and benefits</span><em>Open →</em></a>
            <a href="trainers.php" class="afdash-action"><strong>Browse Trainers</strong><span>Explore profiles and book training sessions</span><em>Browse →</em></a>
            <a href="my_bookings.php" class="afdash-action"><strong>My Bookings</strong><span>Review requests, cancellations and refunds</span><em>Open →</em></a>
            <a href="wallet.php" class="afdash-action"><strong>My Wallet</strong><span>Wallet top-up and transaction history</span><em>Open →</em></a>
            <a href="../articles.php" class="afdash-action"><strong>Articles &amp; Stories</strong><span>Read fitness tips and community stories</span><em>Read →</em></a>
            <a href="../contact_admin.php" class="afdash-action"><strong>Contact Admin</strong><span>Ask for help and track support replies</span><em>Send message →</em></a>
        </div>
    </section>

    <?php if ($error === ''): ?>
    <div class="afdash-panels">
        <section class="afdash-panel" aria-labelledby="member-membership-heading">
            <div class="afdash-section-header"><h2 id="member-membership-heading">Membership Benefits</h2><a href="membership.php">Manage →</a></div>
            <?php if ($membership): ?>
                <p class="afdash-field-label">Active Plan</p>
                <p class="afdash-emphasis"><?php echo dashboardEscape($membership['plan_name']); ?> · until <?php echo dashboardEscape(dashboardDate($membership['end_at'], 'd M Y, H:i')); ?> MYT</p>
                <p class="afdash-subtle"><?php echo $scheduledCycles; ?> upcoming renewal cycle<?php echo $scheduledCycles === 1 ? '' : 's'; ?>.</p>
                <?php if ($vipTotal > 0): ?>
                    <div class="afdash-next">
                        <p class="afdash-field-label">VIP Complimentary Sessions</p>
                        <strong><?php echo $vipRemaining; ?> / <?php echo $vipTotal; ?> remaining</strong>
                        <div class="afdash-progress" role="progressbar" aria-label="VIP free sessions used" aria-valuenow="<?php echo $vipUsed; ?>" aria-valuemin="0" aria-valuemax="<?php echo $vipTotal; ?>"><span style="width: <?php echo $vipTotal > 0 ? min(100, ($vipUsed / $vipTotal) * 100) : 0; ?>%"></span></div>
                        <p class="afdash-subtle"><?php echo $vipUsed; ?> free session<?php echo $vipUsed === 1 ? '' : 's'; ?> used or reserved this cycle.</p>
                    </div>
                <?php else: ?>
                    <div class="afdash-next"><p class="afdash-subtle">VIP complimentary sessions and priority booking are available with the VIP plan.</p></div>
                <?php endif; ?>
            <?php else: ?>
                <p class="afdash-empty">You don't have an active membership. <?php if ($scheduledCycles > 0): ?><?php echo $scheduledCycles; ?> future cycle(s) are scheduled.<?php else: ?><a href="membership.php">Browse available plans →</a><?php endif; ?></p>
            <?php endif; ?>
        </section>
        <section class="afdash-panel" aria-labelledby="member-bookings-heading">
            <div class="afdash-section-header"><h2 id="member-bookings-heading">Upcoming Training</h2><a href="my_bookings.php">View all →</a></div>
            <?php if (!$upcomingBookings): ?>
                <p class="afdash-empty">No upcoming bookings. <a href="trainers.php">Explore trainers →</a></p>
            <?php else: ?>
                <div class="afdash-list">
                <?php foreach ($upcomingBookings as $booking): ?>
                    <div class="afdash-list-item">
                        <div class="afdash-list-top"><strong><?php echo dashboardEscape($booking['trainer_name']); ?></strong><span class="afdash-pill <?php echo dashboardEscape(dashboardBookingStatusClass($booking['status'])); ?>"><?php echo dashboardEscape(dashboardBookingStatusLabel($booking['status'])); ?></span></div>
                        <p><?php echo dashboardEscape(dashboardDate($booking['start_time'])); ?> MYT · Booking #<?php echo (int) $booking['booking_id']; ?></p>
                        <p><?php echo dashboardEscape(dashboardPaymentLabel($booking['payment_method'], $booking['payment_status'])); ?></p>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <section class="afdash-section" aria-labelledby="member-articles-heading">
        <div class="afdash-section-header"><h2 id="member-articles-heading">Latest Articles &amp; Stories</h2><a href="../articles.php">Browse all →</a></div>
        <?php if (!$latestArticles): ?>
            <p class="afdash-empty">No published articles yet. Check back soon.</p>
        <?php else: ?>
            <div class="afdash-articles">
                <?php foreach ($latestArticles as $article): ?>
                    <a class="afdash-article" href="../article.php?id=<?php echo (int) $article['article_id']; ?>">
                        <small><?php echo $article['article_type'] === 'story' ? 'Fitness Story' : 'Fitness Article'; ?></small>
                        <strong><?php echo dashboardEscape($article['title']); ?></strong>
                        <em>Read article →</em>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
