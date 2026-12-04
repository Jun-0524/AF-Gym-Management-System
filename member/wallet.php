<?php
require_once '../auth.php';
requireRole('member');
require_once __DIR__ . '/../notification_helpers.php';
require_once '../wallet_helpers.php';
// Wallet transaction timestamps are displayed in Malaysia Time.
$conn->query("SET time_zone = '+08:00'");

$memberId = (int) $_SESSION['user_id'];
$error = '';
$balance = '0.00';
$transactions = [];
walletCsrfToken();

// A one-use form request key makes retries and double-clicks idempotent.
if (empty($_SESSION['wallet_topup_key'])) {
    $_SESSION['wallet_topup_key'] = bin2hex(random_bytes(16));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    walletCheckCsrf();
    $amountInput = $_POST['amount'] ?? null;
    $amountCents = walletTopupCents($amountInput);
    $requestKey = $_POST['request_key'] ?? null;
    if (($_POST['action'] ?? '') !== 'demo_top_up') {
        $error = 'Invalid wallet action.';
    } elseif ($amountCents === null) {
        $error = 'Enter an amount from RM 10.00 to RM 1,000.00 (up to two decimal places).';
    } elseif (!is_string($requestKey) || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)) {
        $error = 'Invalid top-up request. Refresh the page and try again.';
    } elseif (!hash_equals($_SESSION['wallet_topup_key'], $requestKey)) {
        // A previously successful form must not be replayed.
        $error = 'This top-up request was already used. Refresh to start a new one.';
    } else {
        $amount = walletDecimal($amountCents);
        $inTransaction = false;
        try {
            $conn->begin_transaction();
            $inTransaction = true;

            // Serialize top-ups for this member and reject disabled accounts.
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'member' AND status = 'active' FOR UPDATE");
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $active = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$active) {
                throw new DomainException('Your member account is inactive.');
            }

            // First visit may create an empty wallet; no charge or credit occurs.
            $stmt = $conn->prepare('INSERT INTO member_wallets (member_id) VALUES (?) ON DUPLICATE KEY UPDATE member_id = VALUES(member_id)');
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare('SELECT wallet_id, balance FROM member_wallets WHERE member_id = ? FOR UPDATE');
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $wallet = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$wallet) {
                throw new RuntimeException('Wallet is unavailable.');
            }
            $walletId = (int) $wallet['wallet_id'];

            // Check the idempotency record under the locked wallet row.
            $stmt = $conn->prepare('SELECT transaction_id FROM wallet_transactions WHERE request_key = ? LIMIT 1');
            $stmt->bind_param('s', $requestKey);
            $stmt->execute();
            $alreadyProcessed = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($alreadyProcessed) {
                $conn->rollback();
                $inTransaction = false;
                $_SESSION['wallet_topup_key'] = bin2hex(random_bytes(16));
                header('Location: wallet.php?duplicate=1');
                exit();
            }

            $stmt = $conn->prepare('UPDATE member_wallets SET balance = balance + ? WHERE wallet_id = ? AND balance + ? <= 9999999999.99');
            $stmt->bind_param('sis', $amount, $walletId, $amount);
            $stmt->execute();
            $updated = $stmt->affected_rows;
            $stmt->close();
            if ($updated !== 1) {
                throw new DomainException('Wallet balance limit reached.');
            }

            $stmt = $conn->prepare('SELECT balance FROM member_wallets WHERE wallet_id = ?');
            $stmt->bind_param('i', $walletId);
            $stmt->execute();
            $newBalance = (string) $stmt->get_result()->fetch_assoc()['balance'];
            $stmt->close();

            $description = 'Virtual credit top-up (no real payment)';
            $stmt = $conn->prepare("INSERT INTO wallet_transactions
                  (wallet_id, transaction_type, amount, balance_after, request_key, description)
                  VALUES (?, 'top_up', ?, ?, ?, ?)");
            $stmt->bind_param('issss', $walletId, $amount, $newBalance, $requestKey, $description);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $inTransaction = false;
            $_SESSION['wallet_topup_key'] = bin2hex(random_bytes(16));
            header('Location: wallet.php?topped_up=1');
            exit();
        } catch (DomainException $ex) {
            $error = $ex->getMessage();
        } catch (mysqli_sql_exception $ex) {
            $error = 'Could not update wallet. Please import database/install_fresh.sql first.';
        } catch (Throwable $ex) {
            $error = 'Unable to complete wallet top-up. Please try again.';
        } finally {
            if ($inTransaction) {
                $conn->rollback();
            }
        }
    }
}

try {
    // Do not create a wallet for a member just viewing the balance.
    // Before the first top-up, the displayed balance is RM 0.00.
    $stmt = $conn->prepare('SELECT wallet_id, balance FROM member_wallets WHERE member_id = ? LIMIT 1');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $wallet = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($wallet) {
        $balance = (string) $wallet['balance'];
        $walletId = (int) $wallet['wallet_id'];
        $stmt = $conn->prepare('SELECT transaction_id, transaction_type, amount, balance_after, description, created_at
                                FROM wallet_transactions WHERE wallet_id = ? ORDER BY transaction_id DESC LIMIT 100');
        $stmt->bind_param('i', $walletId);
        $stmt->execute();
        $transactions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (mysqli_sql_exception $ex) {
    $error = 'Wallet tables could not be loaded. Import database/install_fresh.sql in phpMyAdmin.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Wallet | AF Gym</title>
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
        <a href="membership.php">My Membership</a>
        <a href="trainers.php">Trainers</a>
        <a href="my_bookings.php">My Bookings</a>
        <a href="wallet.php" aria-current="page">My Wallet</a>
        <a href="../articles.php">Articles</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="wallet-page">
    <div class="wallet-heading">
        <p class="subtitle">MEMBER ACCOUNT</p>
        <h1>My Wallet</h1>
        <p>View your balance, top-ups, membership payments, trainer bookings and refunds. This project wallet uses virtual credits; no real money is collected.</p>
    </div>
    <?php if (($_GET['topped_up'] ?? '') === '1'): ?>
        <div class="admin-success-message" role="status">Wallet top-up completed successfully. Your wallet balance has been updated.</div>
    <?php elseif (($_GET['duplicate'] ?? '') === '1'): ?>
        <div class="membership-demo-notice" role="status">This request was already processed; no extra credit was added.</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo walletEscape($error); ?></div>
    <?php endif; ?>
    <div class="wallet-summary">
        <div>
            <p class="wallet-overline">AVAILABLE BALANCE</p>
            <p class="wallet-balance">RM <?php echo walletEscape(walletAmount($balance)); ?></p>
            <p class="wallet-caption">Virtual wallet balance · shown in Malaysian Ringgit (MYR)</p>
        </div>
        <span class="wallet-balance-icon" aria-hidden="true">RM</span>
    </div>
    <div class="wallet-layout">
        <section class="wallet-panel" aria-labelledby="topup-title">
            <h2 id="topup-title">Top Up Wallet</h2>
            <p>Add virtual credits to your wallet. Choose an amount from RM 10 to RM 1,000.</p>
            <form method="POST" action="wallet.php" class="wallet-topup-form">
                <input type="hidden" name="csrf_token" value="<?php echo walletEscape(walletCsrfToken()); ?>">
                <input type="hidden" name="request_key" value="<?php echo walletEscape($_SESSION['wallet_topup_key']); ?>">
                <input type="hidden" name="action" value="demo_top_up">
                <label for="topup-amount">Amount (RM)</label>
                <input id="topup-amount" type="number" name="amount" min="10" max="1000" step="0.01" value="50.00" inputmode="decimal" required>
                <button type="submit" class="wallet-topup-button" onclick="return confirm('Add virtual credits to your wallet? No real payment will be made.');">Add Credit</button>
                <p class="wallet-form-help">Virtual credits for system testing only. No bank or card payment is processed.</p>
            </form>
        </section>
        <section class="wallet-panel" aria-labelledby="wallet-info-title">
            <h2 id="wallet-info-title">Wallet Information</h2>
            <div class="wallet-facts">
                <div><span>Currency</span><strong>MYR (RM)</strong></div>
                <div><span>Top-Up Type</span><strong>Virtual credits</strong></div>
                <div><span>Membership Payment</span><strong>Wallet enabled</strong></div>
                <div><span>Trainer Booking Payment</span><strong>Wallet enabled</strong></div>
            </div>
            <p class="wallet-info-note">Membership activations, renewals and switches deduct virtual wallet credits and appear in Transaction History. Legacy memberships are not retroactively charged. New trainer bookings charge wallet credits unless a VIP free session is available. Cancelled or declined future bookings receive an automatic wallet-credit refund, or the VIP allowance is restored. Legacy bookings remain uncharged.</p>
        </section>
    </div>
    <section class="wallet-history" aria-labelledby="transactions-heading">
        <div class="wallet-history-head">
            <h2 id="transactions-heading">Transaction History</h2>
            <span>Latest 100 records</span>
        </div>
        <?php if (!$transactions): ?>
            <div class="booking-empty">No wallet transactions yet. Try a wallet top-up above.</div>
        <?php else: ?>
            <p class="af-table-hint">↔ Swipe sideways to see all columns.</p>
            <div class="membership-table-wrap" role="region" aria-label="Scrollable data table" tabindex="0">
                <table class="membership-table wallet-table">
                    <thead><tr><th>Transaction ID</th><th>Type</th><th>Description</th><th>Amount</th><th>Balance After</th><th>Date (MYT)</th></tr></thead>
                    <tbody>
                    <?php foreach ($transactions as $transaction): ?>
                        <?php $isCredit = in_array($transaction['transaction_type'], ['top_up', 'refund'], true); ?>
                        <tr>
                            <td>#<?php echo (int) $transaction['transaction_id']; ?></td>
                            <td><?php echo walletEscape(walletTypeLabel($transaction['transaction_type'])); ?></td>
                            <td><?php echo walletEscape(walletDisplayDescription($transaction['description'])); ?></td>
                            <td class="<?php echo $isCredit ? 'wallet-credit' : 'wallet-debit'; ?>"><?php echo $isCredit ? '+' : '-'; ?> RM <?php echo walletEscape(walletAmount($transaction['amount'])); ?></td>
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
