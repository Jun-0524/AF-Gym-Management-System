<?php
/** Shared Support Center: members/trainers can ask for help; admins can respond. */
require_once __DIR__ . '/auth.php';
requireLogin();
$role = (string) ($_SESSION['role'] ?? '');
if (!in_array($role, ['member', 'trainer', 'admin'], true)) {
    http_response_code(403);
    exit('Access denied.');
}
requireRole($role);
require_once __DIR__ . '/support_helpers.php';
require_once __DIR__ . '/notification_helpers.php';
$conn->query("SET time_zone = '+08:00'");
$userId = (int) $_SESSION['user_id'];
$isAdmin = $role === 'admin';
$ticketId = supportPositiveId($_GET['ticket'] ?? null);
$selectedTicket = null;
$messages = [];
$tickets = [];
$errors = [];
$databaseReady = true;
$formCategory = '';
$formSubject = '';
$formMessage = '';

// Admins use the inbox to find requests; the same conversation page handles replies.
if ($isAdmin && $ticketId === null) {
    header('Location: admin/support_messages.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!gymCsrfValid($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Invalid security token. Refresh the page and try again.');
    }
    $action = gymPostString('action') ?? '';
    $postedMessage = trim(gymPostString('message') ?? '');
    try {
        if ($action === 'create' && !$isAdmin) {
            $formCategory = trim(gymPostString('category') ?? '');
            $formSubject = trim(gymPostString('subject') ?? '');
            $formMessage = $postedMessage;
            if (!array_key_exists($formCategory, supportCategories())) $errors[] = 'Select a valid category.';
            if (supportLength($formSubject) < 5 || supportLength($formSubject) > 150) $errors[] = 'Subject must be 5 to 150 characters.';
            if (supportLength($postedMessage) < 10 || supportLength($postedMessage) > 3000) $errors[] = 'Message must be 10 to 3000 characters.';
            if (!$errors) {
                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare('INSERT INTO support_tickets (requester_id, category, subject) VALUES (?, ?, ?)');
                    $stmt->bind_param('iss', $userId, $formCategory, $formSubject);
                    $stmt->execute();
                    $newId = (int) $conn->insert_id;
                    $stmt->close();
                    $stmt = $conn->prepare('INSERT INTO support_messages (ticket_id, sender_id, message) VALUES (?, ?, ?)');
                    $stmt->bind_param('iis', $newId, $userId, $postedMessage);
                    $stmt->execute();
                    $stmt->close();
                    supportNotifyAdmins($conn, $newId, 'new');
                    $conn->commit();
                } catch (Throwable $ex) {
                    $conn->rollback();
                    throw $ex;
                }
                header('Location: contact_admin.php?ticket=' . $newId . '&sent=1');
                exit;
            }
        } elseif ($ticketId !== null && in_array($action, ['reply', 'resolve', 'reopen'], true)) {
            if (!$isAdmin && $action !== 'reply') {
                http_response_code(403);
                exit('Only admins may change the ticket status.');
            }
            if ($action === 'reply' && (supportLength($postedMessage) < 2 || supportLength($postedMessage) > 3000)) {
                $errors[] = 'Reply must be 2 to 3000 characters.';
                $formMessage = $postedMessage;
            }
            if (!$errors) {
                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare('SELECT ticket_id, requester_id, status FROM support_tickets WHERE ticket_id = ? FOR UPDATE');
                    $stmt->bind_param('i', $ticketId);
                    $stmt->execute();
                    $t = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if (!$t) {
                        $conn->rollback();
                        http_response_code(404);
                        exit('Support ticket not found.');
                    }
                    if (!$isAdmin && (int) $t['requester_id'] !== $userId) {
                        $conn->rollback();
                        http_response_code(403);
                        exit('Access denied.');
                    }
                    if ($action === 'reply') {
                        $stmt = $conn->prepare('INSERT INTO support_messages (ticket_id, sender_id, message) VALUES (?, ?, ?)');
                        $stmt->bind_param('iis', $ticketId, $userId, $postedMessage);
                        $stmt->execute();
                        $stmt->close();
                        $newStatus = $isAdmin ? 'answered' : 'open';
                        $stmt = $conn->prepare('UPDATE support_tickets SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE ticket_id = ?');
                        $stmt->bind_param('si', $newStatus, $ticketId);
                        $stmt->execute();
                        $stmt->close();
                        if ($isAdmin) supportNotifyRequester($conn, (int) $t['requester_id'], $ticketId, 'reply');
                        else supportNotifyAdmins($conn, $ticketId, 'user_reply');
                    } else {
                        $status = $action === 'resolve' ? 'resolved' : 'open';
                        if ($t['status'] !== $status) {
                            $stmt = $conn->prepare('UPDATE support_tickets SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE ticket_id = ?');
                            $stmt->bind_param('si', $status, $ticketId);
                            $stmt->execute();
                            $stmt->close();
                            supportNotifyRequester($conn, (int) $t['requester_id'], $ticketId, $action === 'resolve' ? 'resolved' : 'reopened');
                        }
                    }
                    $conn->commit();
                } catch (Throwable $ex) {
                    try { $conn->rollback(); } catch (Throwable $ignored) {}
                    throw $ex;
                }
                header('Location: contact_admin.php?ticket=' . $ticketId . '&updated=1');
                exit;
            }
        } else {
            http_response_code(400);
            exit('Invalid support action.');
        }
    } catch (mysqli_sql_exception $ex) {
        error_log('AF Gym support error: ' . $ex->getMessage());
        $errors[] = 'Support request could not be saved. Check that database/support_upgrade.sql has been imported.';
    } catch (Throwable $ex) {
        error_log('AF Gym support error: ' . $ex->getMessage());
        $errors[] = 'Unable to process your request. Please try again.';
    }
}

try {
    if ($ticketId !== null) {
        $stmt = $conn->prepare('SELECT t.ticket_id, t.requester_id, t.subject, t.category, t.status, t.created_at, t.updated_at, u.full_name AS requester_name, u.role AS requester_role FROM support_tickets t JOIN users u ON u.user_id = t.requester_id WHERE t.ticket_id = ?');
        $stmt->bind_param('i', $ticketId);
        $stmt->execute();
        $selectedTicket = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$selectedTicket) {
            http_response_code(404);
            exit('Support ticket not found.');
        }
        if (!$isAdmin && (int) $selectedTicket['requester_id'] !== $userId) {
            http_response_code(403);
            exit('Access denied.');
        }
        $stmt = $conn->prepare('SELECT m.message_id, m.sender_id, m.message, m.created_at, u.full_name AS sender_name, u.role AS sender_role FROM support_messages m JOIN users u ON u.user_id = m.sender_id WHERE m.ticket_id = ? ORDER BY m.message_id DESC LIMIT 200');
        $stmt->bind_param('i', $ticketId);
        $stmt->execute();
        $messages = array_reverse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        $stmt->close();
    } elseif (!$isAdmin) {
        $stmt = $conn->prepare('SELECT ticket_id, category, subject, status, created_at, updated_at FROM support_tickets WHERE requester_id = ? ORDER BY updated_at DESC, ticket_id DESC LIMIT 100');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $tickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (mysqli_sql_exception $ex) {
    error_log('AF Gym support read error: ' . $ex->getMessage());
    $databaseReady = false;
}
$backUrl = $isAdmin ? 'admin/support_messages.php' : supportDashboardPath($role);
$homeUrl = supportDashboardPath($role);
$pageTitle = $selectedTicket ? 'Support Ticket #' . (int) $selectedTicket['ticket_id'] : 'Contact Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= supportEscape($pageTitle) ?> | AF Gym</title>
<link rel="stylesheet" href="style.css?v=support_v1">
<script src="assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar afdash-navbar">
    <a class="logo" href="index.php">AF<span>GYM</span></a>
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu"><span class="af-nav-toggle-bars" aria-hidden="true"></span><span class="af-nav-toggle-text">Menu</span></button>
    <nav id="af-primary-nav" aria-label="Primary navigation">
        <a href="<?= supportEscape($homeUrl) ?>">Dashboard</a>
        <a href="<?= supportEscape($isAdmin ? 'admin/support_messages.php' : 'contact_admin.php') ?>" aria-current="page"><?= $isAdmin ? 'Support Inbox' : 'Contact Admin' ?></a>
        <a href="notifications.php">Notifications</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>
<main class="afdash-page gym-support-page">
    <div class="afdash-hero">
        <div><p class="afdash-eyebrow">AF GYM · SUPPORT CENTER</p><h1><?= supportEscape($pageTitle) ?></h1>
        <p><?= $selectedTicket ? 'Review your conversation and send an update.' : 'Questions about bookings, membership or wallet? Contact the Admin team here.' ?></p></div>
        <span class="afdash-role"><?= $isAdmin ? 'Admin Support' : 'Member & Trainer Help' ?></span>
    </div>
    <?php if (!$databaseReady): ?>
        <div class="error-message" role="alert">Support Center is not installed yet. Ask an administrator to import <code>database/support_upgrade.sql</code> in phpMyAdmin.</div>
    <?php else: ?>
        <?php foreach ($errors as $error): ?><div class="error-message" role="alert"><?= supportEscape($error) ?></div><?php endforeach; ?>
        <?php if (isset($_GET['sent'])): ?><div class="admin-success-message">Your message was sent to the Admin team.</div><?php endif; ?>
        <?php if (isset($_GET['updated'])): ?><div class="admin-success-message">Support ticket updated successfully.</div><?php endif; ?>
        <?php if ($selectedTicket): ?>
            <p class="gym-support-back"><a href="<?= supportEscape($backUrl) ?>">← Back to <?= $isAdmin ? 'Support Inbox' : 'My Support Requests' ?></a></p>
            <section class="afdash-panel gym-support-thread" aria-label="Support ticket conversation">
                <div class="gym-support-ticket-head"><div><span class="gym-support-tag"><?= supportEscape($selectedTicket['category']) ?></span><h2><?= supportEscape($selectedTicket['subject']) ?></h2><p class="afdash-subtle">Opened by <?= supportEscape($selectedTicket['requester_name']) ?> · <?= supportEscape($selectedTicket['created_at']) ?> MYT</p></div><span class="gym-support-status gym-support-status-<?= supportEscape($selectedTicket['status']) ?>"><?= supportEscape(supportStatusLabel($selectedTicket['status'])) ?></span></div>
                <div class="gym-support-conversation">
                    <?php foreach ($messages as $message): ?>
                        <article class="gym-support-bubble <?= $message['sender_role'] === 'admin' ? 'gym-support-bubble-admin' : '' ?>">
                            <div class="gym-support-bubble-meta"><strong><?= supportEscape($message['sender_name']) ?><?= $message['sender_role'] === 'admin' ? ' · Admin' : '' ?></strong><small><?= supportEscape($message['created_at']) ?> MYT</small></div>
                            <p><?= nl2br(supportEscape($message['message'])) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
                <form method="post" action="contact_admin.php?ticket=<?= (int) $ticketId ?>" class="gym-support-reply-form">
                    <input type="hidden" name="csrf_token" value="<?= supportEscape(gymCsrfToken()) ?>">
                    <input type="hidden" name="action" value="reply">
                    <label for="support-message">Your reply</label>
                    <textarea id="support-message" name="message" rows="4" maxlength="3000" minlength="2" required placeholder="Type your response here..."><?= supportEscape($formMessage) ?></textarea>
                    <div class="gym-support-form-footer"><small><?= $selectedTicket['status'] === 'resolved' ? 'Replying will reopen this ticket.' : 'Only you and the Admin team can see this conversation.' ?></small><button class="auth-button" type="submit">Send Reply</button></div>
                </form>
                <?php if ($isAdmin): ?>
                    <div class="gym-support-admin-controls">
                        <form method="post" action="contact_admin.php?ticket=<?= (int) $ticketId ?>">
                            <input type="hidden" name="csrf_token" value="<?= supportEscape(gymCsrfToken()) ?>">
                            <input type="hidden" name="action" value="<?= $selectedTicket['status'] === 'resolved' ? 'reopen' : 'resolve' ?>">
                            <button class="gym-support-secondary-button" type="submit"><?= $selectedTicket['status'] === 'resolved' ? 'Reopen Ticket' : 'Mark as Resolved' ?></button>
                        </form>
                    </div>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <div class="gym-support-layout">
                <section class="afdash-panel">
                    <h2>Send a Support Request</h2>
                    <p class="afdash-subtle">Our Admin team can help with your account, bookings, wallet or trainer sessions.</p>
                    <form method="post" action="contact_admin.php" class="gym-support-form">
                        <input type="hidden" name="csrf_token" value="<?= supportEscape(gymCsrfToken()) ?>">
                        <input type="hidden" name="action" value="create">
                        <label for="support-category">Category</label>
                        <select id="support-category" name="category" required>
                            <option value="">Choose an issue</option>
                            <?php foreach (supportCategories() as $key => $label): ?><option value="<?= supportEscape($key) ?>" <?= $formCategory === $key ? 'selected' : '' ?>><?= supportEscape($label) ?></option><?php endforeach; ?>
                        </select>
                        <label for="support-subject">Subject</label>
                        <input id="support-subject" type="text" name="subject" maxlength="150" minlength="5" value="<?= supportEscape($formSubject) ?>" required placeholder="e.g. Need help with trainer booking">
                        <label for="support-message">Message</label>
                        <textarea id="support-message" name="message" rows="6" maxlength="3000" minlength="10" required placeholder="Describe your question or issue..."><?= supportEscape($formMessage) ?></textarea>
                        <button class="auth-button" type="submit">Send to Admin</button>
                    </form>
                </section>
                <section class="afdash-panel">
                    <h2>My Support Requests</h2>
                    <p class="afdash-subtle">Select a request to read your Admin replies or send another message.</p>
                    <?php if (!$tickets): ?><p class="afdash-empty">No support requests yet.</p><?php else: ?>
                        <div class="gym-support-ticket-list">
                        <?php foreach ($tickets as $ticket): ?><a class="gym-support-ticket" href="contact_admin.php?ticket=<?= (int) $ticket['ticket_id'] ?>"><div><strong>#<?= (int) $ticket['ticket_id'] ?> · <?= supportEscape($ticket['subject']) ?></strong><small><?= supportEscape($ticket['category']) ?> · Updated <?= supportEscape($ticket['updated_at']) ?> MYT</small></div><span class="gym-support-status gym-support-status-<?= supportEscape($ticket['status']) ?>"><?= supportEscape(supportStatusLabel($ticket['status'])) ?></span></a><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main></body></html>
