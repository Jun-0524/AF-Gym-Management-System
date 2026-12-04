<?php
require_once '../auth.php';
requireRole('trainer');
require_once __DIR__ . '/../notification_helpers.php';
require_once '../dashboard_helpers.php';

$trainerId = (int) $_SESSION['user_id'];
$trainerName = $_SESSION['full_name'] ?? 'Trainer';
$nowSql = dashboardNow()->format('Y-m-d H:i:s');
$conn->query("SET time_zone = '+08:00'");

$error = '';
$stats = null;
$profile = null;
$nextSession = null;
$upcomingBookings = [];
try {
    $stmt = $conn->prepare(
        "SELECT
            (SELECT COUNT(*) FROM trainer_bookings WHERE trainer_id = ? AND status = 'pending' AND start_time > ?) AS pending_requests,
            (SELECT COUNT(*) FROM trainer_bookings WHERE trainer_id = ? AND status = 'confirmed' AND start_time > ?) AS confirmed_sessions,
            (SELECT COUNT(*) FROM trainer_availability WHERE trainer_id = ? AND status = 'available' AND start_time > ?) AS open_slots,
            (SELECT COUNT(*) FROM trainer_bookings WHERE trainer_id = ?) AS total_bookings"
    );
    $stmt->bind_param('isisisi', $trainerId, $nowSql, $trainerId, $nowSql, $trainerId, $nowSql, $trainerId);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare('SELECT specialization, experience_years, session_price, bio FROM trainer_profiles WHERE trainer_id = ? LIMIT 1');
    $stmt->bind_param('i', $trainerId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT b.booking_id, b.start_time, b.end_time, u.full_name AS member_name
           FROM trainer_bookings b JOIN users u ON u.user_id = b.member_id
          WHERE b.trainer_id = ? AND b.status = 'confirmed' AND b.start_time > ?
          ORDER BY b.start_time ASC, b.booking_id ASC LIMIT 1"
    );
    $stmt->bind_param('is', $trainerId, $nowSql);
    $stmt->execute();
    $nextSession = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Pending bookings first, with VIP priority before standard requests.
    $stmt = $conn->prepare(
        "SELECT b.booking_id, b.start_time, b.status, b.payment_method,
                b.payment_status, b.priority_booking, u.full_name AS member_name
           FROM trainer_bookings b JOIN users u ON u.user_id = b.member_id
          WHERE b.trainer_id = ? AND b.status IN ('pending','confirmed') AND b.start_time > ?
          ORDER BY CASE WHEN b.status = 'pending' THEN 0 ELSE 1 END ASC,
                   CASE WHEN b.status = 'pending' THEN b.priority_booking ELSE 0 END DESC,
                   CASE WHEN b.status = 'pending' THEN b.created_at END ASC,
                   b.start_time ASC, b.booking_id DESC LIMIT 6"
    );
    $stmt->bind_param('is', $trainerId, $nowSql);
    $stmt->execute();
    $upcomingBookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Unable to load your training overview. Please verify that Steps 10–16 database updates are installed.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trainer Dashboard | AF Gym</title>
    <link rel="stylesheet" href="../style.css?v=step22_ui_1">
    <script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar afdash-navbar">
    <a href="../index.php" class="logo">AF<span>GYM</span></a>
    
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation" class="afdash-nav">
        <a href="dashboard.php" aria-current="page">Dashboard</a>
        <a href="profile.php">My Profile</a>
        <a href="availability.php">Availability</a>
        <a href="bookings.php">Bookings</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="afdash-page">
    <div class="afdash-hero">
        <div>
            <p class="afdash-eyebrow">TRAINER WORKSPACE · MYT</p>
            <h1>Trainer Dashboard</h1>
            <p>Welcome back, <strong><?php echo dashboardEscape($trainerName); ?></strong>. Manage sessions and member requests.</p>
        </div>
        <span class="afdash-role">Trainer Account</span>
    </div>
    <?php if ($error !== ''): ?>
        <div class="error-message" role="alert"><?php echo dashboardEscape($error); ?></div>
    <?php else: ?>
        <section aria-labelledby="trainer-overview-heading">
            <div class="afdash-section-header"><h2 id="trainer-overview-heading">Your Training Overview</h2><small>Future sessions · <?php echo dashboardEscape(dashboardNow()->format('d M Y')); ?></small></div>
            <div class="afdash-stats afdash-stats--four">
                <div class="afdash-stat"><span>Pending Requests</span><strong><?php echo (int) $stats['pending_requests']; ?></strong><small>Awaiting your response</small></div>
                <div class="afdash-stat"><span>Confirmed Sessions</span><strong><?php echo (int) $stats['confirmed_sessions']; ?></strong><small>Upcoming appointments</small></div>
                <div class="afdash-stat"><span>Open Time Slots</span><strong><?php echo (int) $stats['open_slots']; ?></strong><small>Future available sessions</small></div>
                <div class="afdash-stat"><span>Total Bookings</span><strong><?php echo (int) $stats['total_bookings']; ?></strong><small>Includes booking history</small></div>
            </div>
        </section>
    <?php endif; ?>

    <section class="afdash-section" aria-labelledby="trainer-shortcuts-heading">
        <div class="afdash-section-header"><h2 id="trainer-shortcuts-heading">Quick Actions</h2></div>
        <div class="afdash-actions">
            <a href="profile.php" class="afdash-action"><strong>My Profile</strong><span>Edit your biography, experience and trainer photo</span><em>Manage →</em></a>
            <a href="availability.php" class="afdash-action"><strong>My Availability</strong><span>Publish and remove available time slots</span><em>Manage →</em></a>
            <a href="bookings.php" class="afdash-action"><strong>My Bookings</strong><span>Confirm, decline or cancel upcoming sessions</span><em>Manage →</em></a>
            <a href="#trainer-appointments" class="afdash-action"><strong>Training Sessions</strong><span>View your next appointments</span><em>View ↓</em></a>
            <a href="../contact_admin.php" class="afdash-action"><strong>Contact Admin</strong><span>Ask about schedules, bookings or account issues</span><em>Send message →</em></a>
        </div>
    </section>

    <?php if ($error === ''): ?>
    <div class="afdash-panels" id="trainer-appointments">
        <section class="afdash-panel" aria-labelledby="trainer-upcoming-title">
            <div class="afdash-section-header"><h2 id="trainer-upcoming-title">Pending &amp; Upcoming</h2><a href="bookings.php">View all →</a></div>
            <p class="afdash-subtle">Pending VIP requests appear first, followed by other pending requests and confirmed sessions.</p>
            <?php if (!$upcomingBookings): ?>
                <p class="afdash-empty">No upcoming requests or confirmed bookings. <a href="availability.php">Set your availability →</a></p>
            <?php else: ?>
                <div class="afdash-list">
                    <?php foreach ($upcomingBookings as $booking): ?>
                        <div class="afdash-list-item">
                            <div class="afdash-list-top"><strong>#<?php echo (int) $booking['booking_id']; ?> · <?php echo dashboardEscape($booking['member_name']); ?></strong>
                                <span class="afdash-pill <?php echo dashboardEscape(dashboardBookingStatusClass($booking['status'])); ?>"><?php echo dashboardEscape(dashboardBookingStatusLabel($booking['status'])); ?></span>
                            </div>
                            <p><?php echo dashboardEscape(dashboardDate($booking['start_time'])); ?> MYT</p>
                            <p><?php echo dashboardEscape(dashboardPaymentLabel($booking['payment_method'], $booking['payment_status'])); ?><?php if ((int) $booking['priority_booking'] === 1): ?> · <span class="afdash-vip">VIP Priority</span><?php endif; ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="afdash-panel" aria-labelledby="trainer-profile-title">
            <div class="afdash-section-header"><h2 id="trainer-profile-title">Profile &amp; Next Session</h2><a href="profile.php">Edit profile →</a></div>
            <?php if ($profile): ?>
                <p class="afdash-field-label">Specialization</p>
                <p class="afdash-emphasis"><?php echo dashboardEscape($profile['specialization'] ?: 'Not provided yet'); ?></p>
                <div class="afdash-details"><div><span>Experience</span><strong><?php echo (int) $profile['experience_years']; ?> years</strong></div><div><span>Session Price</span><strong>RM <?php echo dashboardEscape(dashboardMoney($profile['session_price'])); ?></strong></div></div>
            <?php else: ?>
                <p class="afdash-empty">Your trainer profile is not set up yet. <a href="profile.php">Create a profile →</a></p>
            <?php endif; ?>
            <div class="afdash-next">
                <p class="afdash-field-label">Next Confirmed Session</p>
                <?php if ($nextSession): ?>
                    <strong><?php echo dashboardEscape(dashboardDate($nextSession['start_time'])); ?> MYT</strong>
                    <p>With <?php echo dashboardEscape($nextSession['member_name']); ?> · Booking #<?php echo (int) $nextSession['booking_id']; ?></p>
                <?php else: ?>
                    <p class="afdash-subtle">No confirmed upcoming sessions.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <?php endif; ?>
</main>
</body>
</html>
