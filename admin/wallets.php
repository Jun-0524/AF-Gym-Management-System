<?php
require_once '../auth.php';
requireRole('admin');
require_once '../wallet_helpers.php';
// Wallet transaction timestamps are displayed in Malaysia Time.
$conn->query("SET time_zone = '+08:00'");

$search = trim((string) ($_GET['q'] ?? ''));
if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}
$error = '';
$members = [];
$recentTransactions = [];
$stats = ['wallet_count' => 0, 'total_balance' => '0.00', 'total_topups' => '0.00', 'total_membership_spend' => '0.00', 'total_booking_spend' => '0.00', 'total_refunds' => '0.00'];
try {
    $result = $conn->query("SELECT
      (SELECT COUNT(*) FROM member_wallets) AS wallet_count,
      (SELECT COALESCE(SUM(balance), 0) FROM member_wallets) AS total_balance,
      (SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE transaction_type = 'top_up') AS total_topups,
      (SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE transaction_type = 'membership_payment') AS total_membership_spend,
      (SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE transaction_type = 'booking_payment') AS total_booking_spend,
      (SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE transaction_type = 'refund') AS total_refunds");
    $stats = $result->fetch_assoc();

    $sql = "SELECT u.user_id, u.full_name, u.email, u.status,
                   COALESCE(w.balance, 0.00) AS balance,
                   w.updated_at AS wallet_updated
            FROM users u
            LEFT JOIN member_wallets w ON w.member_id = u.user_id
            WHERE u.role = 'member'";
    if ($search !== '') {
        $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ?)';
    }
    $sql .= ' ORDER BY u.user_id DESC LIMIT 200';
    $stmt = $conn->prepare($sql);
    if ($search !== '') {
        $like = '%' . $search . '%';
        $stmt->bind_param('ss', $like, $like);
    }
    $stmt->execute();
    $members = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT t.transaction_id, t.transaction_type, t.amount, t.balance_after,
                t.description, t.created_at, u.full_name
         FROM wallet_transactions t
         JOIN member_wallets w ON w.wallet_id = t.wallet_id
         JOIN users u ON u.user_id = w.member_id
         ORDER BY t.transaction_id DESC LIMIT 40"
    );
    $stmt->execute();
    $recentTransactions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Unable to load wallet data. Please import database/install_fresh.sql first.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wallet Overview | AF Gym</title>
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
        <a href="manage_memberships.php">Members</a>
        <a href="wallets.php" aria-current="page">Wallets</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="wallet-page">
    <div class="wallet-heading">
        <p class="subtitle">ADMIN CONTROL PANEL</p>
        <h1>Member Wallet Overview</h1>
        <p>View virtual wallet balances and transaction history. Admin cannot add credits or change wallet balances here.</p>
    </div>
    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo walletEscape($error); ?></div>
    <?php endif; ?>
    <div class="wallet-stats">
        <div class="wallet-stat-card"><span>Wallets Created</span><strong><?php echo (int) $stats['wallet_count']; ?></strong></div>
        <div class="wallet-stat-card"><span>Combined Wallet Balance</span><strong>RM <?php echo walletEscape(walletAmount($stats['total_balance'])); ?></strong></div>
        <div class="wallet-stat-card"><span>Total Wallet Top-Ups</span><strong>RM <?php echo walletEscape(walletAmount($stats['total_topups'])); ?></strong></div>
        <div class="wallet-stat-card"><span>Membership Credits Spent</span><strong>RM <?php echo walletEscape(walletAmount($stats['total_membership_spend'])); ?></strong></div>
        <div class="wallet-stat-card"><span>Booking Credits Charged</span><strong>RM <?php echo walletEscape(walletAmount($stats['total_booking_spend'])); ?></strong></div>
        <div class="wallet-stat-card"><span>Booking Credits Refunded</span><strong>RM <?php echo walletEscape(walletAmount($stats['total_refunds'])); ?></strong></div>
    </div>
    <div class="membership-demo-notice"><strong>Virtual wallet:</strong> Balances and transactions use virtual credits for testing; no real payments are processed. New membership purchases deduct wallet credits and appear below. New trainer bookings use wallet credits or VIP allowances, with automatic refunds for future cancellations and declines. Legacy bookings are not charged.</div>
    <section class="wallet-history" aria-labelledby="member-wallets-title">
        <h2 id="member-wallets-title">Member Balances</h2>
        <div class="membership-admin-tools wallet-admin-search">
            <form method="GET" action="wallets.php" class="membership-search-form">
                <label for="wallet-member-search">Search Member</label>
                <div class="membership-search-row">
                    <input id="wallet-member-search" type="search" name="q" maxlength="100" value="<?php echo walletEscape($search); ?>" placeholder="Name or email">
                    <button type="submit" class="booking-confirm-button">Search</button>
                    <a href="wallets.php" class="membership-reset-link">Clear</a>
                </div>
            </form>
        </div>
        <?php if (!$members): ?>
            <div class="booking-empty">No member accounts found.</div>
        <?php else: ?>
            <p class="af-table-hint">↔ Swipe sideways to see all columns.</p>
            <div class="membership-table-wrap" role="region" aria-label="Scrollable data table" tabindex="0">
                <table class="membership-table wallet-table">
                    <thead><tr><th>Member</th><th>Email</th><th>Account Status</th><th>Wallet Balance</th><th>Wallet Last Updated</th></tr></thead>
                    <tbody>
                    <?php foreach ($members as $member): ?>
                        <tr>
                            <td><?php echo walletEscape($member['full_name']); ?> <small>#<?php echo (int) $member['user_id']; ?></small></td>
                            <td><?php echo walletEscape($member['email']); ?></td>
                            <td><?php echo walletEscape(ucfirst($member['status'])); ?></td>
                            <td><strong>RM <?php echo walletEscape(walletAmount($member['balance'])); ?></strong></td>
                            <td><?php echo $member['wallet_updated'] ? walletEscape(walletDate($member['wallet_updated'])) : 'Not created'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="wallet-form-help">Showing up to 200 matching members. Totals above include all members.</p>
        <?php endif; ?>
    </section>
    <section class="wallet-history" aria-labelledby="all-wallet-transactions-title">
        <h2 id="all-wallet-transactions-title">Recent Transactions</h2>
        <?php if (!$recentTransactions): ?>
            <div class="booking-empty">No wallet transactions yet.</div>
        <?php else: ?>
            <p class="af-table-hint">↔ Swipe sideways to see all columns.</p>
            <div class="membership-table-wrap" role="region" aria-label="Scrollable data table" tabindex="0">
                <table class="membership-table wallet-table">
                    <thead><tr><th>ID</th><th>Member</th><th>Type</th><th>Description</th><th>Amount</th><th>Balance After</th><th>Date (MYT)</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentTransactions as $transaction): ?>
                        <tr>
                            <td>#<?php echo (int) $transaction['transaction_id']; ?></td>
                            <td><?php echo walletEscape($transaction['full_name']); ?></td>
                            <td><?php echo walletEscape(walletTypeLabel($transaction['transaction_type'])); ?></td>
                            <td><?php echo walletEscape(walletDisplayDescription($transaction['description'])); ?></td>
                            <td><?php echo in_array($transaction['transaction_type'], ['top_up', 'refund'], true) ? '+' : '-'; ?> RM <?php echo walletEscape(walletAmount($transaction['amount'])); ?></td>
                            <td>RM <?php echo walletEscape(walletAmount($transaction['balance_after'])); ?></td>
                            <td><?php echo walletEscape(walletDate($transaction['created_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
