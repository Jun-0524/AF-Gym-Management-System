<?php
// Step 15: Atomic wallet booking charges, VIP entitlement and cancellation reversal.
require_once __DIR__ . '/wallet_helpers.php';

function bookingPaymentKey(): string {
    if (empty($_SESSION['booking_payment_key'])) {
        $_SESSION['booking_payment_key'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['booking_payment_key'];
}

function bookingPaymentLabel(array $booking): string {
    $method = (string) ($booking['payment_method'] ?? 'legacy_unpaid');
    $status = (string) ($booking['payment_status'] ?? 'none');
    if ($method === 'vip_free') {
        return $status === 'restored' ? 'VIP free session · entitlement restored' : 'VIP free session · RM 0.00';
    }
    if ($method === 'wallet') {
        $amount = walletAmount((string) ($booking['amount_paid'] ?? '0.00'));
        return $status === 'refunded' ? 'Wallet payment RM ' . $amount . ' · refunded' : 'Paid from wallet · RM ' . $amount;
    }
    return 'Legacy booking · no wallet charge';
}

/** Called within a transaction, after the member's users row and booking row are locked.
 *  Throws on any inconsistency so slot, booking and refund all roll back together.
 */
function bookingReversePayment(mysqli $conn, array $booking, int $memberId): void {
    $method = (string) ($booking['payment_method'] ?? 'legacy_unpaid');
    $status = (string) ($booking['payment_status'] ?? 'none');
    $bookingId = (int) $booking['booking_id'];

    if ($method === 'legacy_unpaid') {
        if ($status !== 'none') throw new RuntimeException('Unexpected legacy payment state.');
        return;
    }
    if ($method === 'vip_free') {
        if ($status !== 'complimentary' || empty($booking['vip_membership_id'])) {
            throw new RuntimeException('Unexpected VIP payment state.');
        }
        $membershipId = (int) $booking['vip_membership_id'];
        // Even if the plan later expires/replaces, restore its own historical counter.
        $stmt = $conn->prepare('UPDATE member_memberships SET free_sessions_used = free_sessions_used - 1 WHERE membership_id = ? AND member_id = ? AND free_sessions_used > 0');
        $stmt->bind_param('ii', $membershipId, $memberId);
        $stmt->execute();
        $restored = $stmt->affected_rows;
        $stmt->close();
        if ($restored !== 1) throw new RuntimeException('Unable to restore VIP entitlement.');
        $stmt = $conn->prepare("UPDATE trainer_bookings SET payment_status = 'restored' WHERE booking_id = ? AND payment_method = 'vip_free' AND payment_status = 'complimentary'");
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        if ($changed !== 1) throw new RuntimeException('VIP reversal was already processed.');
        return;
    }
    if ($method !== 'wallet' || $status !== 'paid' || empty($booking['payment_transaction_id'])) {
        throw new RuntimeException('Unexpected wallet payment state.');
    }
    $amount = (string) $booking['amount_paid'];
    $cents = walletStoredCents($amount);
    if ($cents === null || $cents < 1) throw new RuntimeException('Invalid refund amount.');

    $stmt = $conn->prepare('SELECT wallet_id, balance FROM member_wallets WHERE member_id = ? FOR UPDATE');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $wallet = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$wallet) throw new RuntimeException('Wallet not found for booking refund.');
    $walletId = (int) $wallet['wallet_id'];

    $stmt = $conn->prepare('UPDATE member_wallets SET balance = balance + ? WHERE wallet_id = ? AND balance + ? <= 9999999999.99');
    $stmt->bind_param('sis', $amount, $walletId, $amount);
    $stmt->execute();
    $changed = $stmt->affected_rows;
    $stmt->close();
    if ($changed !== 1) throw new RuntimeException('Wallet balance limit prevents the automatic refund.');

    $stmt = $conn->prepare('SELECT balance FROM member_wallets WHERE wallet_id = ?');
    $stmt->bind_param('i', $walletId);
    $stmt->execute();
    $newBalance = (string) $stmt->get_result()->fetch_assoc()['balance'];
    $stmt->close();

    // Stable per-booking refund key, in addition to the unique refund link below.
    $refundKey = substr(hash('sha256', 'af-gym-step15-booking-refund-' . $bookingId), 0, 32);
    $description = 'Booking #' . $bookingId . ': cancelled or declined · wallet refund';
    $stmt = $conn->prepare("INSERT INTO wallet_transactions
        (wallet_id, transaction_type, amount, balance_after, request_key, description)
        VALUES (?, 'refund', ?, ?, ?, ?)");
    $stmt->bind_param('issss', $walletId, $amount, $newBalance, $refundKey, $description);
    $stmt->execute();
    $refundId = (int) $conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("UPDATE trainer_bookings
        SET payment_status = 'refunded', refund_transaction_id = ?
        WHERE booking_id = ? AND payment_method = 'wallet' AND payment_status = 'paid' AND refund_transaction_id IS NULL");
    $stmt->bind_param('ii', $refundId, $bookingId);
    $stmt->execute();
    $changed = $stmt->affected_rows;
    $stmt->close();
    if ($changed !== 1) throw new RuntimeException('Booking refund was already processed.');
}
