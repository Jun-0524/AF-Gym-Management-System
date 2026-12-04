<?php
require_once '../auth.php';
requireRole('trainer');
require_once __DIR__ . '/../notification_helpers.php';
require_once '../booking_helpers.php';
require_once '../booking_payment_helpers.php';
require_once '../notification_helpers.php';
$conn->query("SET time_zone = '+08:00'");

$trainerId = (int) $_SESSION['user_id'];
$now = bookingNow();
$zone = new DateTimeZone('Asia/Kuala_Lumpur');
$error = '';
bookingCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    bookingValidateCsrf();
    $bookingId = bookingPositiveId($_POST['booking_id'] ?? null);
    $action = $_POST['action'] ?? '';
    if ($bookingId === null || !in_array($action, ['confirm', 'decline', 'cancel'], true)) {
        $error = 'Invalid booking action.';
    } else {
        $inTransaction = false;
        try {
            $conn->begin_transaction();
            $inTransaction = true;
            // Read target member first without a row lock, then lock their users
            // row before the booking: same ordering as wallet and member booking.
            $stmt = $conn->prepare('SELECT member_id FROM trainer_bookings WHERE booking_id = ? AND trainer_id = ?');
            $stmt->bind_param('ii', $bookingId, $trainerId);
            $stmt->execute();
            $target = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$target) throw new DomainException('Booking not found.');
            $memberId = (int) $target['member_id'];

            $stmt = $conn->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE');
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $lockedMember = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$lockedMember) throw new DomainException('Member account no longer exists.');

            $stmt = $conn->prepare(
                'SELECT booking_id, member_id, availability_id, start_time, status,
                        payment_method, payment_status, amount_paid, payment_transaction_id, vip_membership_id
                 FROM trainer_bookings WHERE booking_id = ? AND trainer_id = ? FOR UPDATE'
            );
            $stmt->bind_param('ii', $bookingId, $trainerId);
            $stmt->execute();
            $booking = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$booking || (int) $booking['member_id'] !== $memberId
                || $booking['start_time'] <= bookingNow()->format('Y-m-d H:i:s')) {
                throw new DomainException('This booking cannot be changed now.');
            }
            if ($action === 'confirm' && $booking['status'] === 'pending') {
                $nextStatus = 'confirmed';
            } elseif ($action === 'decline' && $booking['status'] === 'pending') {
                $nextStatus = 'declined';
            } elseif ($action === 'cancel' && $booking['status'] === 'confirmed') {
                $nextStatus = 'cancelled_trainer';
            } else {
                throw new DomainException('Action not allowed for the current booking status.');
            }

            $stmt = $conn->prepare('UPDATE trainer_bookings SET status = ? WHERE booking_id = ? AND trainer_id = ? AND status = ?');
            $stmt->bind_param('siis', $nextStatus, $bookingId, $trainerId, $booking['status']);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();
            if ($changed !== 1) throw new DomainException('This booking already changed. Refresh the page.');

            if ($nextStatus !== 'confirmed') {
                if ($booking['availability_id'] === null) throw new DomainException('Availability slot no longer exists.');
                $slotId = (int) $booking['availability_id'];
                $stmt = $conn->prepare("UPDATE trainer_availability SET status = 'available' WHERE availability_id = ? AND trainer_id = ? AND status = 'booked'");
                $stmt->bind_param('ii', $slotId, $trainerId);
                $stmt->execute();
                $released = $stmt->affected_rows;
                $stmt->close();
                if ($released !== 1) throw new DomainException('Unable to release the booked time slot.');
                bookingReversePayment($conn, $booking, $memberId);
            }
            $messageMap = [
                'confirmed' => ['booking_confirmed', 'Booking confirmed', 'Your personal training booking #' . $bookingId . ' has been confirmed.'],
                'declined' => ['booking_declined', 'Booking declined', 'Your booking #' . $bookingId . ' was declined. Any eligible payment or VIP session has been restored.'],
                'cancelled_trainer' => ['booking_cancelled_trainer', 'Session cancelled by trainer', 'Your booking #' . $bookingId . ' was cancelled by the trainer. Any eligible payment or VIP session has been restored.'],
            ];
            [$kind, $noticeTitle, $noticeBody] = $messageMap[$nextStatus];
            gymNotifyBooking($conn, $memberId, $bookingId, $kind, $noticeTitle, $noticeBody);
            $conn->commit();
            $inTransaction = false;
            header('Location: bookings.php?updated=1');
            exit();
        } catch (DomainException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            $error = 'Unable to change the booking or reverse its payment. No changes were saved. Please try again.';
        } finally {
            if ($inTransaction) $conn->rollback();
        }
    }
}

$bookings = [];
try {
    $stmt = $conn->prepare(
        "SELECT b.booking_id, b.start_time, b.end_time, b.session_price, b.status,
                b.payment_method, b.payment_status, b.amount_paid, b.priority_booking,
                b.created_at, u.full_name AS member_name, u.email AS member_email
         FROM trainer_bookings b
         INNER JOIN users u ON u.user_id = b.member_id
         WHERE b.trainer_id = ?
         ORDER BY CASE b.status WHEN 'pending' THEN 0 WHEN 'confirmed' THEN 1 ELSE 2 END,
                  CASE WHEN b.status = 'pending' THEN b.priority_booking ELSE 0 END DESC,
                  CASE WHEN b.status = 'pending' THEN b.created_at END ASC,
                  b.start_time ASC, b.booking_id DESC LIMIT 150"
    );
    $stmt->bind_param('i', $trainerId);
    $stmt->execute();
    $bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Could not load bookings. Please import Step 15 SQL first.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Member Bookings | AF Gym</title>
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
        <a href="profile.php">My Profile</a>
        <a href="availability.php">Availability</a>
        <a href="bookings.php" aria-current="page">Bookings</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="booking-page">
    <div class="booking-heading">
        <p class="subtitle">TRAINER SCHEDULE</p>
        <h1>Member Bookings</h1>
        <p>VIP membership requests appear first in the Pending Approval queue (oldest VIP request first). Standard requests follow in request order. This does not cancel, bypass, or replace any existing booking. Times are MYT.</p>
    </div>
    <?php if (($_GET['updated'] ?? '') === '1'): ?>
        <div class="admin-success-message">Booking updated. Any declined or cancelled future session was refunded or its VIP entitlement restored automatically.</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo bookingEscape($error); ?></div>
    <?php endif; ?>
    <?php if (!$bookings): ?>
        <div class="booking-empty">No bookings yet. When members request a session, it will appear here.</div>
    <?php else: ?>
        <div class="booking-list">
            <?php foreach ($bookings as $booking): ?>
                <?php
                    $start = new DateTimeImmutable($booking['start_time'], $zone);
                    $end = new DateTimeImmutable($booking['end_time'], $zone);
                    $future = $start > $now;
                    $pending = $future && $booking['status'] === 'pending';
                    $confirmed = $future && $booking['status'] === 'confirmed';
                ?>
                <article class="booking-card">
                    <div class="booking-card-main">
                        <div class="booking-card-title">
                            <h2><?php echo bookingEscape($booking['member_name']); ?></h2>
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
                            <span>Listed price: RM <?php echo bookingEscape(walletAmount((string) $booking['session_price'])); ?></span>
                            <span class="booking-payment-summary"><?php echo bookingEscape(bookingPaymentLabel($booking)); ?></span>
                            <span>Contact: <?php echo bookingEscape($booking['member_email']); ?></span>
                            <span>Booking #<?php echo (int) $booking['booking_id']; ?></span>
                        </div>
                    </div>
                    <?php if ($pending || $confirmed): ?>
                        <div class="booking-actions">
                            <?php if ($pending): ?>
                                <form method="POST" action="bookings.php">
                                    <input type="hidden" name="csrf_token" value="<?php echo bookingEscape(bookingCsrfToken()); ?>">
                                    <input type="hidden" name="booking_id" value="<?php echo (int) $booking['booking_id']; ?>">
                                    <input type="hidden" name="action" value="confirm">
                                    <button class="booking-confirm-button" type="submit">Confirm</button>
                                </form>
                                <form method="POST" action="bookings.php" onsubmit="return confirm('Decline this booking? The session will be refunded or its VIP entitlement returned.');">
                                    <input type="hidden" name="csrf_token" value="<?php echo bookingEscape(bookingCsrfToken()); ?>">
                                    <input type="hidden" name="booking_id" value="<?php echo (int) $booking['booking_id']; ?>">
                                    <input type="hidden" name="action" value="decline">
                                    <button class="booking-secondary-button" type="submit">Decline</button>
                                </form>
                            <?php elseif ($confirmed): ?>
                                <form method="POST" action="bookings.php" onsubmit="return confirm('Cancel this confirmed booking? The session will be refunded or its VIP entitlement returned.');">
                                    <input type="hidden" name="csrf_token" value="<?php echo bookingEscape(bookingCsrfToken()); ?>">
                                    <input type="hidden" name="booking_id" value="<?php echo (int) $booking['booking_id']; ?>">
                                    <input type="hidden" name="action" value="cancel">
                                    <button class="booking-secondary-button" type="submit">Cancel Session</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="booking-footnote">Legacy bookings remain uncharged. Future cancellations and declines automatically refund wallet payment or restore a VIP session within the same transaction.</div>
</main>
</body>
</html>
