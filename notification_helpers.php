<?php
/** AF Gym: transaction-safe, role-scoped in-app booking notifications. */
function gymNotifyBooking(mysqli $conn, int $recipientId, int $bookingId, string $kind, string $title, string $message): void {
    if ($recipientId < 1 || $bookingId < 1) {
        throw new InvalidArgumentException('Notification requires a valid recipient and booking.');
    }
    $allowed = ['booking_requested', 'booking_confirmed', 'booking_declined', 'booking_cancelled_member', 'booking_cancelled_trainer'];
    if (!in_array($kind, $allowed, true)) {
        throw new InvalidArgumentException('Invalid notification type.');
    }
    $stmt = $conn->prepare('INSERT INTO user_notifications (user_id, booking_id, notification_type, title, message) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('iisss', $recipientId, $bookingId, $kind, $title, $message);
    $stmt->execute();
    $stmt->close();
}
function gymNotificationCount(mysqli $conn, int $userId): int {
    $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM user_notifications WHERE user_id = ? AND is_read = 0');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $count = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    return $count;
}
function gymNotificationNav(mysqli $conn, int $userId): string {
    $count = gymNotificationCount($conn, $userId);
    $badge = $count > 0 ? ' <span class="gym-notification-count" aria-label="' . $count . ' unread">' . ($count > 99 ? '99+' : $count) . '</span>' : '';
    return '<a href="../notifications.php" class="gym-notification-link">Notifications' . $badge . '</a>';
}
