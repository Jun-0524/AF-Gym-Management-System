<?php
require_once '../auth.php';
requireRole('admin');
require_once '../membership_helpers.php';

$now = membershipNow();
$nowSql = $now->format('Y-m-d H:i:s');
$search = trim((string) ($_GET['q'] ?? ''));
if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}
$members = [];
$error = '';
try {
    // The correlated lookup picks ONE currently effective period per member.
    $sql = "SELECT u.user_id, u.full_name, u.email, u.phone, u.status,
                   p.name AS plan_name, m.start_at AS membership_start,
                   m.end_at AS membership_end, m.source AS membership_source,
                   (SELECT COUNT(*) FROM member_memberships future
                    WHERE future.member_id = u.user_id AND future.status = 'valid'
                      AND future.start_at > ?) AS queued_cycles
            FROM users u
            LEFT JOIN member_memberships m ON m.membership_id = (
                SELECT m2.membership_id FROM member_memberships m2
                WHERE m2.member_id = u.user_id AND m2.status = 'valid'
                  AND m2.start_at <= ? AND m2.end_at > ?
                ORDER BY m2.start_at DESC, m2.membership_id DESC LIMIT 1
            )
            LEFT JOIN membership_plans p ON p.plan_id = m.plan_id
            WHERE u.role = 'member'";
    if ($search !== '') {
        $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ?)';
    }
    $sql .= ' ORDER BY u.created_at DESC, u.user_id DESC LIMIT 200';
    $stmt = $conn->prepare($sql);
    if ($search !== '') {
        $like = '%' . $search . '%';
        $stmt->bind_param('sssss', $nowSql, $nowSql, $nowSql, $like, $like);
    } else {
        $stmt->bind_param('sss', $nowSql, $nowSql, $nowSql);
    }
    $stmt->execute();
    $members = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Could not load membership records. Import database/install_fresh.sql first.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Member Memberships | AF Gym</title>
    <link rel="stylesheet" href="../style.css?v=step22_ui_1">
    <script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar">
    <a href="../index.php" class="logo">AF<span>GYM</span></a>
    
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation">
        <a href="dashboard.php">Dashboard</a>
        <a href="manage_memberships.php" aria-current="page">Members</a>
        <a href="membership_plans.php">Membership Plans</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="membership-page">
    <div class="membership-heading">
        <p class="subtitle">ADMIN CONTROL PANEL</p>
        <h1>Member Memberships</h1>
        <p>View member accounts and their currently effective 30-day memberships.</p>
    </div>
    <?php if ($error !== ''): ?><div class="error-message" role="alert"><?php echo membershipEscape($error); ?></div><?php endif; ?>
    <div class="membership-admin-tools">
        <form method="GET" action="manage_memberships.php" class="membership-search-form">
            <label for="member_search">Search members</label>
            <div class="membership-search-row">
                <input id="member_search" type="search" name="q" maxlength="100" value="<?php echo membershipEscape($search); ?>" placeholder="Name or email">
                <button type="submit" class="booking-confirm-button">Search</button>
                <a href="manage_memberships.php" class="membership-reset-link">Clear</a>
            </div>
        </form>
        <a href="membership_plans.php" class="admin-manage-button">Manage Plan Prices</a>
    </div>
    <p class="membership-admin-note">New membership purchases, renewals and switches deduct wallet credits. This view is read-only; earlier Step 12 memberships remain Previous activation with no retroactive charge.</p>
    <?php if (!$members): ?>
        <div class="booking-empty">No members matched this search.</div>
    <?php else: ?>
        <p class="af-table-hint">↔ Swipe sideways to see all columns.</p>
        <div class="membership-table-wrap" role="region" aria-label="Scrollable data table" tabindex="0">
            <table class="membership-table">
                <thead><tr><th>Member</th><th>Email / Phone</th><th>Account</th><th>Current Plan</th><th>Payment</th><th>Expires (MYT)</th><th>Scheduled Cycles</th></tr></thead>
                <tbody>
                <?php foreach ($members as $member): ?>
                    <tr>
                        <td><?php echo membershipEscape($member['full_name']); ?> <small>#<?php echo (int) $member['user_id']; ?></small></td>
                        <td><?php echo membershipEscape($member['email']); ?><small><?php echo membershipEscape($member['phone'] ?: '—'); ?></small></td>
                        <td><?php echo membershipEscape(ucfirst($member['status'])); ?></td>
                        <td><?php echo $member['plan_name'] ? membershipEscape($member['plan_name']) : '<span class="membership-muted">No active plan</span>'; ?></td>
                        <td><?php echo $member['membership_source'] === 'wallet_payment' ? 'Wallet' : ($member['membership_source'] === 'demo_activation' ? 'Previous activation' : '—'); ?></td>
                        <td><?php echo $member['membership_end'] ? membershipEscape(membershipDate($member['membership_end'])) : '—'; ?></td>
                        <td><?php echo (int) $member['queued_cycles']; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
