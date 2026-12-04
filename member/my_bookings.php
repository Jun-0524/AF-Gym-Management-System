<?php
require_once '../auth.php';
requireRole('member');
require_once __DIR__ . '/../notification_helpers.php';
require_once '../booking_helpers.php';
require_once '../booking_payment_helpers.php';
require_once '../notification_helpers.php';
$conn->query("SET time_zone = '+08:00'");

$memberId = (int) $_SESSION['user_id'];
$now = bookingNow();
$error = '';
$zone = new DateTimeZone('Asia/Kuala_Lumpur');
bookingCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    bookingValidateCsrf();
    $bookingId = bookingPositiveId($_POST['booking_id'] ?? null);
    if (($_POST['action'] ?? '') !== 'cancel' || $bookingId === null) {
        $error = 'Invalid cancellation request.';
    } else {
        $inTransaction = false;
        try {
            $conn->begin_transaction();
            $inTransaction = true;
            // Same lock order as booking payments and wallet top-ups: member first.
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'member' AND status = 'active' FOR UPDATE");
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $activeMember = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$activeMember) throw new DomainException('Member account is inactive.');

            $stmt = $conn->prepare(
                'SELECT booking_id, availability_id, trainer_id, start_time, status,
                        payment_method, payment_status, amount_paid, payment_transaction_id, vip_membership_id
                 FROM trainer_bookings WHERE booking_id = ? AND member_id = ? FOR UPDATE'
            );
            $stmt->bind_param('ii', $bookingId, $memberId);
            $stmt->execute();
            $booking = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$booking || !in_array($booking['status'], ['pending', 'confirmed'], true)
                || $booking['start_time'] <= bookingNow()->format('Y-m-d H:i:s')
                || $booking['availability_id'] === null) {
                throw new DomainException('This booking can no longer be cancelled online.');
            }

            $stmt = $conn->prepare("UPDATE trainer_bookings SET status = 'cancelled_member' WHERE booking_id = ? AND member_id = ? AND status IN ('pending', 'confirmed')");
            $stmt->bind_param('ii', $bookingId, $memberId);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();
            if ($changed !== 1) throw new DomainException('Booking already changed. Refresh the page.');

            $slotId = (int) $booking['availability_id'];
            $trainerId = (int) $booking['trainer_id'];
            $stmt = $conn->prepare("UPDATE trainer_availability SET status = 'available' WHERE availability_id = ? AND trainer_id = ? AND status = 'booked'");
            $stmt->bind_param('ii', $slotId, $trainerId);
            $stmt->execute();
            $released = $stmt->affected_rows;
            $stmt->close();
            if ($released !== 1) throw new DomainException('The time slot has changed. Please contact Admin.');

            // Wallet refund or return VIP entitlement; legacy bookings remain uncharged.
            bookingReversePayment($conn, $booking, $memberId);
            gymNotifyBooking(
                $conn, $trainerId, $bookingId, 'booking_cancelled_member',
                'Member cancelled a booking',
                'Booking #' . $bookingId . ' was cancelled by the member. The time slot is available again.'
            );
            $conn->commit();
            $inTransaction = false;
            header('Location: my_bookings.php?cancelled=1');
            exit();
        } catch (DomainException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            $error = 'Unable to cancel or refund this booking. No changes were saved. Please try again.';
        } finally {
            if ($inTransaction) $conn->rollback();
        }
    }
}

$bookings = [];
try {
    $nowSql = $now->format('Y-m-d H:i:s');
    $stmt = $conn->prepare(
        "SELECT b.booking_id, b.start_time, b.end_time, b.session_price, b.status,
                b.payment_method, b.payment_status, b.amount_paid, b.priority_booking,
                b.created_at, u.full_name AS trainer_name
         FROM trainer_bookings b
         INNER JOIN users u ON u.user_id = b.trainer_id
         WHERE b.member_id = ?
         ORDER BY (b.start_time >= ?) DESC,
                  CASE WHEN b.start_time >= ? THEN b.start_time END ASC,
                  b.start_time DESC, b.booking_id DESC
         LIMIT 150"
    );
    $stmt->bind_param('iss', $memberId, $nowSql, $nowSql);
    $stmt->execute();
    $bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Could not load bookings. Import database/install_fresh.sql first.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings | AF Gym</title>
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
        <a href="my_bookings.php" aria-current="page">My Bookings</a>
        <a href="wallet.php">My Wallet</a>
        <a href="../articles.php">Articles</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="booking-page">
    <div class="booking-heading">
        <p class="subtitle">YOUR TRAINING SESSIONS</p>
        <h1>My Bookings</h1>
        <p>See trainer approval, booking payments, VIP free-session usage and refunds (Malaysia Time, MYT).</p>
    </div>
    <?php if (($_GET['booked'] ?? '') === 'wallet'): ?>
        <div class="admin-success-message">Booking requested. The session fee was deducted from your wallet. Your trainer can confirm or decline.</div>
    <?php elseif (($_GET['booked'] ?? '') === 'vip'): ?>
        <div class="admin-success-message">Booking requested using one VIP complimentary session. No wallet charge was made.</div>
    <?php elseif (($_GET['booked'] ?? '') === '1'): ?>
        <div class="admin-success-message">Booking request submitted.</div>
    <?php endif; ?>
    <?php if (($_GET['cancelled'] ?? '') === '1'): ?>
        <div class="admin-success-message">Booking cancelled. The time slot was reopened and any wallet payment refunded or VIP entitlement restored.</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo bookingEscape($error); ?></div>
    <?php endif; ?>
    <div class="booking-top-actions">
        <a href="trainers.php" class="admin-manage-button">Browse Trainers</a>
        <span>New booking payments use wallet credits; cancelled future sessions receive an automatic refund.</span>
    </div>
    <?php if (!$bookings): ?>
        <div class="booking-empty">No bookings yet. Browse trainers and choose an available session to get started.</div>
    <?php else: ?>
        <div class="booking-list">
            <?php foreach ($bookings as $booking): ?>
                <?php
                    $start = new DateTimeImmutable($booking['start_time'], $zone);
                    $end = new DateTimeImmutable($booking['end_time'], $zone);
                    $cancellable = in_array($booking['status'], ['pending', 'confirmed'], true) && $start > $now;
                ?>
                <article class="booking-card">
                    <div class="booking-card-main">
                        <div class="booking-card-title">
                            <h2><?php echo bookingEscape($booking['trainer_name']); ?></h2>
                            <?php if ((int) $booking['priority_booking'] === 1): ?>
                                <span class="booking-priority-pill">VIP Priority</span>
                            <?php endif; ?>
                            <span class="booking-badge <?php echo bookingEscape(bookingStatusClass($booking['status'])); ?>">
                                <?php echo bookingEscape(bookingStatusLabel($booking['status'])); ?>
                            </span>
                        </div>
                        <div class="booking-meta">
                            <span>📅 <?php echo bookingEscape($start->format('D, d M Y')); ?></span>
                            <span>🕒 <?php echo bookingEscape($start->format('H:i') . ' – ' . $end->format('H:i')); ?> MYT</span>
                            <span>Listed session price: RM <?php echo bookingEscape(walletAmount((string) $booking['session_price'])); ?></span>
                            <span class="booking-payment-summary"><?php echo bookingEscape(bookingPaymentLabel($booking)); ?></span>
                            <span>Booking #<?php echo (int) $booking['booking_id']; ?></span>
                        </div>
                    </div>
                    <?php if ($cancellable): ?>
                        <form method="POST" action="my_bookings.php"
                              onsubmit="return confirm('Cancel and reopen this future slot? Paid wallet credits will be refunded, or a VIP free session restored.');">
                            <input type="hidden" name="csrf_token" value="<?php echo bookingEscape(bookingCsrfToken()); ?>">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="booking_id" value="<?php echo (int) $booking['booking_id']; ?>">
                            <button class="booking-secondary-button" type="submit">Cancel Booking</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="booking-footnote">Step 11 bookings created before this update remain legacy unpaid records. No charges or refunds are applied to those historical bookings.</div>
</main>
</body>
</html>
