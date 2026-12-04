<?php
/** Support Center helpers for the existing AF Gym login / notification system. */
function supportEscape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function supportCategories(): array {
    return [
        'Booking Issue' => 'Booking Issue',
        'Membership' => 'Membership',
        'Wallet' => 'Wallet',
        'Trainer Schedule' => 'Trainer Schedule',
        'Account' => 'Account',
        'General Question' => 'General Question',
    ];
}
function supportPositiveId($value): ?int {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}
function supportLength(string $value): int {
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    $ok = preg_match_all('/./us', $value, $unused);
    return $ok === false ? strlen($value) : $ok;
}
function supportStatusLabel(string $status): string {
    return ['open' => 'Open', 'answered' => 'Admin Replied', 'resolved' => 'Resolved'][$status] ?? 'Unknown';
}
function supportDashboardPath(string $role): string {
    return $role === 'admin' ? 'admin/dashboard.php' : ($role === 'trainer' ? 'trainer/dashboard.php' : 'member/dashboard.php');
}
/** Called inside the same transaction as a support message. */
function supportNotifyAdmins(mysqli $conn, int $ticketId, string $action): void {
    $title = $action === 'new' ? 'New support request' : 'Support request updated';
    $message = 'Ticket #' . $ticketId . ($action === 'new' ? ' needs an admin response.' : ' has a new message from the requester.');
    $type = $action === 'new' ? 'support_new' : 'support_user_reply';
    $stmt = $conn->prepare("INSERT INTO user_notifications (user_id, notification_type, title, message)
         SELECT user_id, ?, ?, ? FROM users WHERE role = 'admin' AND status = 'active'");
    $stmt->bind_param('sss', $type, $title, $message);
    $stmt->execute();
    $stmt->close();
}
/** Called inside the same transaction as an admin response/status update. */
function supportNotifyRequester(mysqli $conn, int $requesterId, int $ticketId, string $action): void {
    $title = $action === 'resolved' ? 'Support request resolved' : ($action === 'reopened' ? 'Support request reopened' : 'Admin replied to your request');
    $message = 'Ticket #' . $ticketId . ($action === 'resolved' ? ' was marked as resolved.' : ($action === 'reopened' ? ' has been reopened.' : ' has a reply from the Admin team.'));
    $type = $action === 'resolved' ? 'support_resolved' : ($action === 'reopened' ? 'support_reopened' : 'support_reply');
    $stmt = $conn->prepare('INSERT INTO user_notifications (user_id, notification_type, title, message) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $requesterId, $type, $title, $message);
    $stmt->execute();
    $stmt->close();
}
