<?php
require_once '../auth.php';
requireRole('member');
require_once __DIR__ . '/../notification_helpers.php';
require_once '../membership_helpers.php';
require_once '../wallet_helpers.php';

// Keep TIMESTAMP wallet history aligned with Malaysia time.
$conn->query("SET time_zone = '+08:00'");
$memberId = (int) $_SESSION['user_id'];
$now = membershipNow();
$nowSql = $now->format('Y-m-d H:i:s');
$error = '';
$walletBalance = '0.00';
membershipCsrfToken();
membershipPaymentKey();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    membershipValidateCsrf();
    $planId = filter_var($_POST['plan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $requestKey = $_POST['request_key'] ?? null;
    if ($planId === false || $planId === null) {
        $error = 'Please choose a valid membership plan.';
    } elseif (!is_string($requestKey) || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)) {
        $error = 'Invalid payment request. Please refresh the page.';
    } elseif (!hash_equals(membershipPaymentKey(), $requestKey)) {
        $error = 'This form was already submitted. Refresh before making a new purchase.';
    } else {
        $inTransaction = false;
        try {
            $conn->begin_transaction();
            $inTransaction = true;

            // All credit-changing actions lock the member account FIRST, same as
            // the existing wallet top-up. This serializes concurrent purchases.
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'member' AND status = 'active' FOR UPDATE");
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $validMember = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$validMember) {
                throw new DomainException('Your member account is inactive.');
            }

            // Request-key check in the database protects against retries even
            // when a request is duplicated across browser sessions.
            $stmt = $conn->prepare('SELECT transaction_id FROM wallet_transactions WHERE request_key = ? LIMIT 1');
            $stmt->bind_param('s', $requestKey);
            $stmt->execute();
            $alreadyPaid = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($alreadyPaid) {
                $conn->rollback();
                $inTransaction = false;
                $_SESSION['membership_payment_key'] = bin2hex(random_bytes(16));
                header('Location: membership.php?duplicate=1');
                exit();
            }

            // Never trust a submitted price. Read the CURRENT Admin-set price.
            $stmt = $conn->prepare('SELECT plan_id, name, price, duration_days, vip_free_sessions, priority_booking FROM membership_plans WHERE plan_id = ? AND is_active = 1 LIMIT 1 FOR UPDATE');
            $stmt->bind_param('i', $planId);
            $stmt->execute();
            $plan = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$plan) {
                throw new DomainException('This membership plan is currently unavailable.');
            }
            $price = (string) $plan['price'];
            $priceCents = walletStoredCents($price);
            $expectedCents = walletStoredCents($_POST['expected_price'] ?? null);
            if ($expectedCents !== $priceCents) {
                throw new DomainException('The plan price changed since you opened this page. Refresh and review the current price before paying.');
            }
            if ($priceCents === null || $priceCents < 1 || $priceCents > 9999999999) {
                throw new DomainException('This plan has no valid payable price. Please contact Admin.');
            }

            $now = membershipNow();
            $nowSql = $now->format('Y-m-d H:i:s');
            $stmt = $conn->prepare(
                "SELECT membership_id, plan_id, start_at, end_at, source FROM member_memberships
                 WHERE member_id = ? AND status = 'valid' AND end_at > ?
                 ORDER BY start_at ASC, membership_id ASC FOR UPDATE"
            );
            $stmt->bind_param('is', $memberId, $nowSql);
            $stmt->execute();
            $periods = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $activePeriod = null;
            foreach ($periods as $period) {
                if ($period['start_at'] <= $nowSql && $period['end_at'] > $nowSql) {
                    $activePeriod = $period;
                    break;
                }
            }
            $samePlan = $activePeriod && (int) $activePeriod['plan_id'] === (int) $planId;
            if ($samePlan) {
                $lastEnd = $activePeriod['end_at'];
                $futureCount = 0;
                foreach ($periods as $period) {
                    if ($period['end_at'] > $lastEnd) $lastEnd = $period['end_at'];
                    if ($period['start_at'] > $nowSql) $futureCount++;
                }
                if ($futureCount >= 3) {
                    throw new DomainException('You already have three upcoming renewals. Use those first.');
                }
                $start = new DateTimeImmutable($lastEnd, new DateTimeZone('Asia/Kuala_Lumpur'));
                $outcome = 'renewed';
            } else {
                // Switching is immediate and non-refundable for current time.
                // Prevent forfeiting an already PAID future renewal.
                foreach ($periods as $period) {
                    if ($period['start_at'] > $nowSql && $period['source'] === 'wallet_payment') {
                        throw new DomainException('A paid future renewal is scheduled. Please wait until it begins or expires before switching plans; prepaid future cycles will not be discarded.');
                    }
                }
                // Do not allow an immediate plan switch to invalidate an outstanding
                // complimentary VIP booking from a currently valid membership.
                if ($activePeriod) {
                    $stmt = $conn->prepare(
                        "SELECT b.booking_id FROM trainer_bookings b
                         JOIN member_memberships m ON m.membership_id = b.vip_membership_id
                         WHERE b.member_id = ? AND m.member_id = ? AND m.status = 'valid'
                           AND b.payment_method = 'vip_free' AND b.payment_status = 'complimentary'
                           AND b.status IN ('pending','confirmed') AND b.start_time > ?
                         LIMIT 1"
                    );
                    $stmt->bind_param('iis', $memberId, $memberId, $nowSql);
                    $stmt->execute();
                    $vipBookingOutstanding = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($vipBookingOutstanding) {
                        throw new DomainException('You have a future VIP complimentary booking. Cancel or complete it before switching plans so its benefit is not lost.');
                    }
                }
                $start = $now;
                $outcome = $activePeriod ? 'switched' : 'activated';
            }

            // No wallet => zero balance. Reject before modifying any membership.
            $stmt = $conn->prepare('SELECT wallet_id, balance FROM member_wallets WHERE member_id = ? LIMIT 1 FOR UPDATE');
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $wallet = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $balanceCents = $wallet ? walletStoredCents((string) $wallet['balance']) : 0;
            if ($balanceCents === null) {
                throw new RuntimeException('Unexpected wallet balance format.');
            }
            if ($balanceCents < $priceCents) {
                throw new DomainException('Insufficient wallet balance. This plan costs RM ' . walletAmount($price) . ', but you have RM ' . walletAmount(walletDecimal($balanceCents)) . '. Please top up My Wallet first.');
            }
            $walletId = (int) $wallet['wallet_id'];

            if (!$samePlan) {
                $stmt = $conn->prepare(
                    "UPDATE member_memberships SET status = 'replaced'
                     WHERE member_id = ? AND status = 'valid' AND end_at > ?"
                );
                $stmt->bind_param('is', $memberId, $nowSql);
                $stmt->execute();
                $stmt->close();
            }

            $end = $start->add(new DateInterval('P' . (int) $plan['duration_days'] . 'D'));
            $startSql = $start->format('Y-m-d H:i:s');
            $endSql = $end->format('Y-m-d H:i:s');
            $free = (int) $plan['vip_free_sessions'];
            $priority = (int) $plan['priority_booking'];
            $stmt = $conn->prepare(
                "INSERT INTO member_memberships
                     (member_id, plan_id, list_price_snapshot, free_sessions_total,
                      priority_booking, start_at, end_at, status, source)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'valid', 'wallet_payment')"
            );
            $stmt->bind_param('iisiiss', $memberId, $planId, $price, $free, $priority, $startSql, $endSql);
            $stmt->execute();
            $membershipId = (int) $conn->insert_id;
            $stmt->close();

            $stmt = $conn->prepare('UPDATE member_wallets SET balance = balance - ? WHERE wallet_id = ? AND balance >= ?');
            $stmt->bind_param('sis', $price, $walletId, $price);
            $stmt->execute();
            $updated = $stmt->affected_rows;
            $stmt->close();
            if ($updated !== 1) {
                throw new DomainException('Insufficient wallet balance. Please top up and try again.');
            }
            $stmt = $conn->prepare('SELECT balance FROM member_wallets WHERE wallet_id = ?');
            $stmt->bind_param('i', $walletId);
            $stmt->execute();
            $newBalance = (string) $stmt->get_result()->fetch_assoc()['balance'];
            $stmt->close();

            $description = 'Membership #' . $membershipId . ': ' . $plan['name'] . ' (' . $outcome . ') - wallet credit payment';
            $description = substr($description, 0, 255);
            $stmt = $conn->prepare(
                "INSERT INTO wallet_transactions
                    (wallet_id, transaction_type, amount, balance_after, request_key, description)
                 VALUES (?, 'membership_payment', ?, ?, ?, ?)"
            );
            $stmt->bind_param('issss', $walletId, $price, $newBalance, $requestKey, $description);
            $stmt->execute();
            $transactionId = (int) $conn->insert_id;
            $stmt->close();

            $stmt = $conn->prepare('UPDATE member_memberships SET wallet_transaction_id = ? WHERE membership_id = ? AND member_id = ?');
            $stmt->bind_param('iii', $transactionId, $membershipId, $memberId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                throw new RuntimeException('Could not link the membership payment record.');
            }
            $stmt->close();

            $conn->commit();
            $inTransaction = false;
            $_SESSION['membership_payment_key'] = bin2hex(random_bytes(16));
            header('Location: membership.php?' . $outcome . '=1');
            exit();
        } catch (DomainException $ex) {
            $error = $ex->getMessage();
        } catch (mysqli_sql_exception $ex) {
            $error = 'Could not process membership payment. Check that the Step 14 SQL migration has been imported.';
        } catch (Throwable $ex) {
            $error = 'Membership payment could not be completed. Your balance and membership were not changed.';
        } finally {
            if ($inTransaction) $conn->rollback();
        }
    }
}

$plans = [];
$memberships = [];
$activeMembership = null;
try {
    $stmt = $conn->prepare("SELECT plan_id, code, name, price, duration_days, vip_free_sessions, priority_booking, description
                            FROM membership_plans WHERE is_active = 1
                            ORDER BY FIELD(code, 'basic', 'premium', 'vip'), plan_id");
    $stmt->execute();
    $plans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare(
        'SELECT m.membership_id, m.start_at, m.end_at, m.status, m.list_price_snapshot,
                m.free_sessions_total, m.free_sessions_used, m.priority_booking,
                m.source, m.wallet_transaction_id,
                p.name AS plan_name, p.code AS plan_code, m.plan_id
         FROM member_memberships m
         INNER JOIN membership_plans p ON p.plan_id = m.plan_id
         WHERE m.member_id = ?
         ORDER BY m.start_at DESC, m.membership_id DESC LIMIT 80'
    );
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $memberships = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($memberships as $m) {
        if (membershipStatus($m, $now) === 'Active') {
            $activeMembership = $m;
            break;
        }
    }
} catch (mysqli_sql_exception $ex) {
    $error = 'Membership data could not be loaded. Confirm Step 12, Step 13 and Step 14 SQL were imported.';
}
try {
    $stmt = $conn->prepare('SELECT balance FROM member_wallets WHERE member_id = ? LIMIT 1');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $walletRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($walletRow) $walletBalance = (string) $walletRow['balance'];
} catch (mysqli_sql_exception $ex) {
    if ($error === '') $error = 'Wallet data unavailable. Please import database/install_fresh.sql.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Membership | AF Gym</title>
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
        <a href="membership.php" aria-current="page">My Membership</a>
        <a href="trainers.php">Trainers</a>
        <a href="my_bookings.php">My Bookings</a>
        <a href="wallet.php">My Wallet</a>
        <a href="../articles.php">Articles</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="membership-page">
    <div class="membership-heading">
        <p class="subtitle">YOUR GYM ACCESS</p>
        <h1>My Membership</h1>
        <p>Choose a 30-day membership, pay using wallet credits, and track renewals.</p>
    </div>
    <?php if (($_GET['activated'] ?? '') === '1'): ?>
        <div class="admin-success-message">Membership activated! The plan price was deducted from your wallet.</div>
    <?php elseif (($_GET['renewed'] ?? '') === '1'): ?>
        <div class="admin-success-message">Paid renewal scheduled after your current coverage. Your wallet was charged once.</div>
    <?php elseif (($_GET['switched'] ?? '') === '1'): ?>
        <div class="admin-success-message">Your plan switched immediately and the new plan price was charged to your wallet. Previous coverage was replaced without a refund.</div>
    <?php elseif (($_GET['duplicate'] ?? '') === '1'): ?>
        <div class="membership-demo-notice" role="status">This payment request was already processed; nothing was charged again.</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo membershipEscape($error); ?></div>
    <?php endif; ?>
    <div class="membership-summary">
        <div class="membership-summary-info">
            <div class="membership-overline">CURRENT MEMBERSHIP</div>
            <?php if ($activeMembership): ?>
                <h2><?php echo membershipEscape($activeMembership['plan_name']); ?> <span class="membership-pill membership-pill-active">Active</span></h2>
                <p>Valid until <?php echo membershipEscape(membershipDate($activeMembership['end_at'])); ?> MYT</p>
                <?php if ((int) $activeMembership['free_sessions_total'] > 0): ?>
                    <p>VIP free sessions remaining: <?php echo max(0, (int) $activeMembership['free_sessions_total'] - (int) $activeMembership['free_sessions_used']); ?> / <?php echo (int) $activeMembership['free_sessions_total']; ?> this cycle (reserved sessions count as used until cancelled).</p>
                <?php endif; ?>
            <?php else: ?>
                <h2>No active membership</h2>
                <p>Choose a plan below and pay using your wallet credits.</p>
            <?php endif; ?>
        </div>
        <div class="membership-summary-label">30-DAY PLANS</div>
    </div>

    <div class="membership-wallet-strip" role="status">
        <div><span>YOUR WALLET BALANCE</span><strong>RM <?php echo membershipEscape(walletAmount($walletBalance)); ?></strong></div>
        <a href="wallet.php" class="admin-manage-button">Top Up Wallet</a>
    </div>
    <div class="membership-demo-notice" role="note">
        <strong>Wallet payment:</strong> Activate, Renew and Switch now deduct the plan's current price from your <em>wallet</em>, and create a transaction record. This project uses virtual credits; no real payment is processed. A plan switch takes effect immediately and <strong>does not refund unused time</strong>. Already-paid upcoming renewals cannot be forfeited by switching. Trainer bookings now charge wallet credits or use available VIP free sessions. Cancelled or declined future sessions are refunded or their free allowance returned. Switching away from a plan with outstanding VIP free bookings is blocked.
    </div>
    <h2 class="membership-section-title">Choose Your Plan</h2>
    <?php if (!$plans): ?>
        <div class="booking-empty">No membership plans are available right now.</div>
    <?php else: ?>
    <div class="membership-plan-grid">
        <?php foreach ($plans as $plan): ?>
            <?php $isCurrentPlan = $activeMembership && (int) $activeMembership['plan_id'] === (int) $plan['plan_id']; ?>
            <article class="membership-plan-card<?php echo $plan['code'] === 'premium' ? ' membership-plan-featured' : ''; ?>">
                <p class="membership-overline"><?php echo membershipEscape(strtoupper($plan['name'])); ?> PLAN</p>
                <h3><?php echo membershipEscape($plan['name']); ?></h3>
                <div class="membership-price">RM <?php echo membershipEscape(number_format((float) $plan['price'], 2)); ?><span> / <?php echo (int) $plan['duration_days']; ?> days</span></div>
                <p><?php echo membershipEscape($plan['description']); ?></p>
                <ul class="membership-benefits">
                    <li><?php echo (int) $plan['duration_days']; ?> days of gym access</li>
                    <?php if ((int) $plan['vip_free_sessions'] > 0): ?>
                        <li><?php echo (int) $plan['vip_free_sessions']; ?> complimentary personal training sessions per cycle</li>
                    <?php else: ?>
                        <li>Personal training booked separately</li>
                    <?php endif; ?>
                    <li><?php echo (int) $plan['priority_booking'] ? 'VIP early access to new slots + priority trainer approval queue' : 'Standard booking after VIP early-access window'; ?></li>
                </ul>
                <?php $paymentConfirm = $isCurrentPlan
                    ? 'Deduct RM ' . walletAmount((string) $plan['price']) . ' from your wallet for the next cycle?'
                    : ($activeMembership
                        ? 'Switch now and deduct RM ' . walletAmount((string) $plan['price']) . ' from your wallet? Any unused current-plan time will NOT be refunded.'
                        : 'Activate this plan and deduct RM ' . walletAmount((string) $plan['price']) . ' from your wallet?'); ?>
                <form method="POST" action="membership.php" onsubmit="return confirm(<?php echo membershipEscape(json_encode($paymentConfirm, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>);">
                    <input type="hidden" name="csrf_token" value="<?php echo membershipEscape(membershipCsrfToken()); ?>">
                    <input type="hidden" name="plan_id" value="<?php echo (int) $plan['plan_id']; ?>">
                    <input type="hidden" name="expected_price" value="<?php echo membershipEscape((string) $plan['price']); ?>">
                    <input type="hidden" name="request_key" value="<?php echo membershipEscape(membershipPaymentKey()); ?>">
                    <button type="submit" class="booking-confirm-button membership-select-button">
                        <?php echo $isCurrentPlan ? 'Renew for Next Cycle' : ($activeMembership ? 'Pay & Switch to ' . membershipEscape($plan['name']) : 'Pay & Activate Plan'); ?>
                    </button>
                    <p class="wallet-form-help">Wallet charge: RM <?php echo membershipEscape(walletAmount((string) $plan['price'])); ?> (virtual credit)</p>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <section class="membership-history">
        <h2 class="membership-section-title">Membership History & Upcoming Renewals</h2>
        <?php if (!$memberships): ?>
            <div class="booking-empty">No membership history yet.</div>
        <?php else: ?>
            <p class="af-table-hint">↔ Swipe sideways to see all columns.</p>
            <div class="membership-table-wrap" role="region" aria-label="Scrollable data table" tabindex="0">
                <table class="membership-table">
                    <thead><tr><th>Plan</th><th>Start (MYT)</th><th>End (MYT)</th><th>Price</th><th>Payment Source</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($memberships as $membership): ?>
                        <?php $status = membershipStatus($membership, $now); ?>
                        <tr>
                            <td><?php echo membershipEscape($membership['plan_name']); ?></td>
                            <td><?php echo membershipEscape(membershipDate($membership['start_at'])); ?></td>
                            <td><?php echo membershipEscape(membershipDate($membership['end_at'])); ?></td>
                            <td>RM <?php echo membershipEscape(walletAmount($membership['list_price_snapshot'])); ?></td>
                            <td><?php if ($membership['source'] === 'wallet_payment'): ?>
                                Wallet #<?php echo (int) $membership['wallet_transaction_id']; ?>
                            <?php else: ?>
                                Previous activation (no charge)
                            <?php endif; ?></td>
                            <td><span class="membership-pill membership-pill-<?php echo strtolower($status); ?>"><?php echo membershipEscape($status); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <p class="booking-footnote">Project wallet: payments use virtual credits only, not real money. Trainer bookings charge wallet credits or consume one VIP free session; future cancellations restore the original payment or allowance. A real payment gateway is not connected. VIP priority ordering and early access are active for newly published sessions.</p>
</main>
</body>
</html>
