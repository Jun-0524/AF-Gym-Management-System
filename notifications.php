<?php
require_once __DIR__ . '/auth.php';
requireLogin();
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['member', 'trainer', 'admin'], true)) {
    http_response_code(403);
    exit('Access denied.');
}
requireRole($role); // Re-check active account against database.
require_once __DIR__ . '/notification_helpers.php';
require_once __DIR__ . '/booking_helpers.php';
$conn->query("SET time_zone = '+08:00'");
$userId = (int) $_SESSION['user_id'];
$success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    bookingValidateCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'read_all') {
        $stmt = $conn->prepare('UPDATE user_notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->bind_param('i', $userId);
    } elseif ($action === 'read_one') {
        $id = bookingPositiveId($_POST['notification_id'] ?? null);
        if ($id === null) { http_response_code(400); exit('Invalid notification.'); }
        $stmt = $conn->prepare('UPDATE user_notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?');
        $stmt->bind_param('ii', $id, $userId);
    } else {
        http_response_code(400);
        exit('Invalid action.');
    }
    $stmt->execute();
    $stmt->close();
    header('Location: notifications.php?updated=1');
    exit();
}
$stmt = $conn->prepare('SELECT notification_id, booking_id, notification_type, title, message, is_read, created_at FROM user_notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 100');
$stmt->bind_param('i', $userId);
$stmt->execute();
$notices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$unread = gymNotificationCount($conn, $userId);
$dashboard = $role === 'admin' ? 'admin/dashboard.php' : ($role === 'trainer' ? 'trainer/dashboard.php' : 'member/dashboard.php');
$bookings = $role === 'admin' ? '' : ($role === 'trainer' ? 'trainer/bookings.php' : 'member/my_bookings.php');
$support = $role === 'admin' ? 'admin/support_messages.php' : 'contact_admin.php';
$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifications | AF Gym</title>
<link rel="stylesheet" href="style.css?v=booking_notifications_1">
<script src="assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar">
<a class="logo" href="index.php">AF<span>GYM</span></a>
<button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu"><span class="af-nav-toggle-bars" aria-hidden="true"></span><span class="af-nav-toggle-text">Menu</span></button>
<nav id="af-primary-nav" aria-label="Primary navigation"><a href="<?= $escape($dashboard) ?>">Dashboard</a><?php if ($bookings !== ''): ?><a href="<?= $escape($bookings) ?>">My Bookings</a><?php endif; ?><a href="<?= $escape($support) ?>"><?= $role === 'admin' ? 'Support Inbox' : 'Contact Admin' ?></a><a href="notifications.php" aria-current="page">Notifications<?php if ($unread): ?> (<?= $unread ?>)<?php endif; ?></a><a href="logout.php">Logout</a></nav>
</header>
<main class="gym-notification-page">
<div class="gym-notification-heading"><div><p class="subtitle">ACCOUNT UPDATES</p><h1>Notifications</h1><p>Booking updates and Support Center replies appear here. Refresh to check for new messages.</p></div>
<?php if ($unread): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $escape(bookingCsrfToken()) ?>"><input type="hidden" name="action" value="read_all"><button type="submit" class="gym-notification-button">Mark all as read (<?= $unread ?>)</button></form><?php endif; ?></div>
<?php if (isset($_GET['updated'])): ?><div class="admin-success-message">Notification status updated.</div><?php endif; ?>
<?php if (!$notices): ?><div class="gym-notification-item"><h2>No notifications yet</h2><p>Booking and support updates will appear here.</p></div><?php else: ?>
<div class="gym-notification-list">
<?php foreach ($notices as $notice):
$isSupport = str_starts_with((string) $notice['notification_type'], 'support_');
$viewUrl = $isSupport ? $support : ($bookings !== '' ? $bookings : $support);
if ($isSupport && preg_match('/^Ticket #([1-9][0-9]*)\b/', (string) $notice['message'], $parts)) {
    $viewUrl = 'contact_admin.php?ticket=' . (int) $parts[1];
}
?>
<article class="gym-notification-item <?= (int)$notice['is_read'] === 0 ? 'gym-notification-unread' : '' ?>">
<div class="gym-notification-item-head"><strong><?= $escape($notice['title']) ?></strong><?php if (!(int)$notice['is_read']): ?><span class="gym-notification-dot">New</span><?php endif; ?></div>
<p><?= $escape($notice['message']) ?></p>
<div class="gym-notification-bottom"><small><?= $escape($notice['created_at']) ?> <?php if ($notice['booking_id'] !== null): ?> · Booking #<?= (int) $notice['booking_id'] ?><?php elseif ($isSupport): ?> · Support Center<?php endif; ?></small><div class="gym-notification-actions"><a href="<?= $escape($viewUrl) ?>"><?= $isSupport ? 'View support' : 'View bookings' ?></a>
<?php if (!(int)$notice['is_read']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $escape(bookingCsrfToken()) ?>"><input type="hidden" name="action" value="read_one"><input type="hidden" name="notification_id" value="<?= (int)$notice['notification_id'] ?>"><button type="submit">Mark read</button></form><?php endif; ?></div></div>
</article>
<?php endforeach; ?></div><?php endif; ?>
</main></body></html>
