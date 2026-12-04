<?php
require_once '../auth.php';
requireRole('member');
require_once '../booking_helpers.php';
require_once '../booking_payment_helpers.php';
require_once '../notification_helpers.php';
$conn->query("SET time_zone = '+08:00'");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}
bookingValidateCsrf();
$trainerId = bookingPositiveId($_POST['trainer_id'] ?? null);
$slotId = bookingPositiveId($_POST['availability_id'] ?? null);
$requestKey = $_POST['request_key'] ?? null;
if ($trainerId === null || $slotId === null) {
    http_response_code(400);
    exit('Invalid trainer or time slot.');
}
if (!is_string($requestKey) || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)
    || !hash_equals(bookingPaymentKey(), $requestKey)) {
    header('Location: trainer_details.php?id=' . $trainerId . '&booking_error=duplicate');
    exit();
}

$memberId = (int) $_SESSION['user_id'];
$nowSql = bookingNow()->format('Y-m-d H:i:s');
$errorCode = 'unavailable';
$inTransaction = false;

try {
    $conn->begin_transaction();
    $inTransaction = true;
    // All wallet-changing actions serialize using the member's users row.
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'member' AND status = 'active' FOR UPDATE");
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $activeMember = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$activeMember) throw new DomainException('unavailable');

    $stmt = $conn->prepare('SELECT booking_id FROM trainer_bookings WHERE booking_request_key = ? LIMIT 1');
    $stmt->bind_param('s', $requestKey);
    $stmt->execute();
    $duplicate = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($duplicate) throw new DomainException('duplicate');

    $stmt = $conn->prepare(
        "SELECT a.availability_id, a.trainer_id, a.start_time, a.end_time, a.status,
                a.priority_release_at, u.status AS trainer_status, p.session_price
         FROM trainer_availability a
         INNER JOIN users u ON u.user_id = a.trainer_id AND u.role = 'trainer'
         LEFT JOIN trainer_profiles p ON p.trainer_id = a.trainer_id
         WHERE a.availability_id = ? AND a.trainer_id = ? FOR UPDATE"
    );
    $stmt->bind_param('ii', $slotId, $trainerId);
    $stmt->execute();
    $slot = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$slot || $slot['status'] !== 'available' || $slot['trainer_status'] !== 'active'
        || $slot['start_time'] <= $nowSql) throw new DomainException('unavailable');

    $sessionPrice = (string) ($slot['session_price'] ?? '');
    $priceCents = walletStoredCents($sessionPrice);
    if ($priceCents === null || $priceCents < 1) throw new DomainException('price');
    $expectedPrice = walletStoredCents($_POST['expected_price'] ?? null);
    if ($expectedPrice !== $priceCents) throw new DomainException('price_changed');

    $stmt = $conn->prepare(
        "SELECT booking_id FROM trainer_bookings
         WHERE member_id = ? AND status IN ('pending', 'confirmed')
           AND start_time < ? AND end_time > ? LIMIT 1"
    );
    $stmt->bind_param('iss', $memberId, $slot['end_time'], $slot['start_time']);
    $stmt->execute();
    $conflict = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($conflict) throw new DomainException('overlap');

    // The membership coverage must include the ENTIRE training session.
    // A paid scheduled renewal may cover a future slot. Each VIP cycle has its own counter.
    $stmt = $conn->prepare(
        "SELECT membership_id, free_sessions_total, free_sessions_used, priority_booking
         FROM member_memberships
         WHERE member_id = ? AND status = 'valid'
           AND start_at <= ? AND end_at >= ?
         ORDER BY start_at DESC, membership_id DESC LIMIT 1 FOR UPDATE"
    );
    $stmt->bind_param('iss', $memberId, $slot['start_time'], $slot['end_time']);
    $stmt->execute();
    $membership = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$membership) throw new DomainException('membership');
    // Security check in the SAME transaction as the slot lock and wallet debit.
    // Never trust the browser's disabled buttons or plan labels.
    $isVipPriority = bookingMembershipHasPriority($membership) ? 1 : 0;
    if (bookingVipEarlyAccessActive($slot, bookingNow()->format('Y-m-d H:i:s')) && !$isVipPriority) {
        throw new DomainException('priority');
    }

    $method = (int) $membership['free_sessions_used'] < (int) $membership['free_sessions_total']
        ? 'vip_free' : 'wallet';
    $walletId = null;
    $vipMembershipId = null;
    $amountPaid = '0.00';
    if ($method === 'wallet') {
        $stmt = $conn->prepare('SELECT wallet_id, balance FROM member_wallets WHERE member_id = ? FOR UPDATE');
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $wallet = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $balanceCents = $wallet ? walletStoredCents((string) $wallet['balance']) : 0;
        if ($balanceCents === null) throw new RuntimeException('Invalid wallet balance.');
        if ($balanceCents < $priceCents) throw new DomainException('balance');
        $walletId = (int) $wallet['wallet_id'];
        $amountPaid = $sessionPrice;
    } else {
        $vipMembershipId = (int) $membership['membership_id'];
    }

    $stmt = $conn->prepare(
        "UPDATE trainer_availability SET status = 'booked'
         WHERE availability_id = ? AND trainer_id = ? AND status = 'available' AND start_time > ?"
    );
    $stmt->bind_param('iis', $slotId, $trainerId, $nowSql);
    $stmt->execute();
    $claimed = $stmt->affected_rows;
    $stmt->close();
    if ($claimed !== 1) throw new DomainException('unavailable');

    if ($method === 'vip_free') {
        $stmt = $conn->prepare(
            'UPDATE member_memberships SET free_sessions_used = free_sessions_used + 1
             WHERE membership_id = ? AND member_id = ? AND status = \'valid\'
               AND free_sessions_used < free_sessions_total'
        );
        $stmt->bind_param('ii', $vipMembershipId, $memberId);
        $stmt->execute();
        $claimedBenefit = $stmt->affected_rows;
        $stmt->close();
        if ($claimedBenefit !== 1) throw new DomainException('benefit');
    }

    $payStatus = $method === 'vip_free' ? 'complimentary' : 'paid';
    $stmt = $conn->prepare(
        "INSERT INTO trainer_bookings
           (availability_id, member_id, trainer_id, start_time, end_time, session_price,
            status, payment_method, payment_status, amount_paid, vip_membership_id, booking_request_key, priority_booking)
         VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('iiissssssisi',
        $slotId, $memberId, $trainerId, $slot['start_time'], $slot['end_time'],
        $sessionPrice, $method, $payStatus, $amountPaid, $vipMembershipId, $requestKey, $isVipPriority);
    $stmt->execute();
    $bookingId = (int) $conn->insert_id;
    $stmt->close();

    if ($method === 'wallet') {
        $stmt = $conn->prepare('UPDATE member_wallets SET balance = balance - ? WHERE wallet_id = ? AND balance >= ?');
        $stmt->bind_param('sis', $amountPaid, $walletId, $amountPaid);
        $stmt->execute();
        $debited = $stmt->affected_rows;
        $stmt->close();
        if ($debited !== 1) throw new DomainException('balance');

        $stmt = $conn->prepare('SELECT balance FROM member_wallets WHERE wallet_id = ?');
        $stmt->bind_param('i', $walletId);
        $stmt->execute();
        $newBalance = (string) $stmt->get_result()->fetch_assoc()['balance'];
        $stmt->close();

        $description = 'Booking #' . $bookingId . ': personal training session · wallet payment';
        $stmt = $conn->prepare(
            "INSERT INTO wallet_transactions
                (wallet_id, transaction_type, amount, balance_after, request_key, description)
             VALUES (?, 'booking_payment', ?, ?, ?, ?)"
        );
        $stmt->bind_param('issss', $walletId, $amountPaid, $newBalance, $requestKey, $description);
        $stmt->execute();
        $transactionId = (int) $conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare('UPDATE trainer_bookings SET payment_transaction_id = ? WHERE booking_id = ?');
        $stmt->bind_param('ii', $transactionId, $bookingId);
        $stmt->execute();
        $linked = $stmt->affected_rows;
        $stmt->close();
        if ($linked !== 1) throw new RuntimeException('Unable to link booking payment.');
    }

    // Same transaction as the booking and wallet charge: no phantom notifications.
    gymNotifyBooking(
        $conn, $trainerId, $bookingId, 'booking_requested',
        'New booking request',
        'Booking #' . $bookingId . ' is awaiting your approval. Check My Bookings.'
    );
    $conn->commit();
    $inTransaction = false;
    $_SESSION['booking_payment_key'] = bin2hex(random_bytes(16));
    header('Location: my_bookings.php?booked=' . ($method === 'vip_free' ? 'vip' : 'wallet'));
    exit();
} catch (DomainException $ex) {
    $errorCode = $ex->getMessage();
} catch (Throwable $ex) {
    $errorCode = 'system';
} finally {
    if ($inTransaction) $conn->rollback();
}
header('Location: trainer_details.php?id=' . $trainerId . '&booking_error=' . rawurlencode($errorCode));
exit();
