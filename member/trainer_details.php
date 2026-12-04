<?php
require_once "../auth.php";
requireRole("member");
require_once __DIR__ . '/../notification_helpers.php';
require_once "../trainer_image.php";
require_once "../booking_helpers.php";
require_once "../booking_payment_helpers.php";
$conn->query("SET time_zone = '+08:00'");
bookingPaymentKey();
bookingCsrfToken();

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

$trainerId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
if (!$trainerId || $trainerId < 1) {
    http_response_code(400);
    exit("Invalid Trainer ID.");
}

$stmt = $conn->prepare(
    "SELECT u.full_name, p.specialization, p.experience_years,
            p.bio, p.certifications, p.session_price, p.profile_image
     FROM users AS u
     INNER JOIN trainer_profiles AS p ON p.trainer_id = u.user_id
     WHERE u.user_id = ? AND u.role = 'trainer' AND u.status = 'active'
     LIMIT 1"
);
$stmt->bind_param("i", $trainerId);
$stmt->execute();
$trainer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$trainer) {
    http_response_code(404);
    exit("Trainer profile not found.");
}

$name = trim((string) $trainer["full_name"]);
$initial = $name === "" ? "T" : strtoupper(substr($name, 0, 1));
$specialization = trim((string) ($trainer["specialization"] ?? ""));
$bio = trim((string) ($trainer["bio"] ?? ""));
$certifications = trim((string) ($trainer["certifications"] ?? ""));
$price = (float) $trainer["session_price"];
$priceRaw = (string) $trainer["session_price"];
$memberId = (int) $_SESSION["user_id"];
$avatar = trainerAvatarPath($trainer["profile_image"] ?? null);

// Future, unbooked slots set by this active trainer. Booking is now available.
date_default_timezone_set("Asia/Kuala_Lumpur");
$zone = new DateTimeZone("Asia/Kuala_Lumpur");
$nowLocal = (new DateTimeImmutable("now", $zone))->format("Y-m-d H:i:s");
$stmt = $conn->prepare(
    "SELECT availability_id, start_time, end_time, priority_release_at
     FROM trainer_availability
     WHERE trainer_id = ? AND status = 'available' AND start_time > ?
     ORDER BY start_time ASC
     LIMIT 8"
);
$stmt->bind_param("is", $trainerId, $nowLocal);
$stmt->execute();
$availableSlots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Membership coverage is based on the BOOKED SESSION DATE, not only today.
// Each paid scheduled VIP renewal has its own independent free-session counter.
$coverages = [];
$stmt = $conn->prepare(
    "SELECT m.membership_id, m.start_at, m.end_at, m.free_sessions_total, m.free_sessions_used,
            m.priority_booking, p.name AS plan_name
     FROM member_memberships m
     JOIN membership_plans p ON p.plan_id = m.plan_id
     WHERE m.member_id = ? AND m.status = 'valid' AND m.end_at > ?
     ORDER BY m.start_at DESC, m.membership_id DESC"
);
$stmt->bind_param('is', $memberId, $nowLocal);
$stmt->execute();
$coverages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$walletBalance = '0.00';
$stmt = $conn->prepare('SELECT balance FROM member_wallets WHERE member_id = ? LIMIT 1');
$stmt->bind_param('i', $memberId);
$stmt->execute();
$wallet = $stmt->get_result()->fetch_assoc();
$stmt->close();
if ($wallet) $walletBalance = (string) $wallet['balance'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($name); ?> | AF Gym</title>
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
        <a href="my_bookings.php">My Bookings</a>
        <a href="wallet.php">My Wallet</a>
        <a href="../articles.php">Articles</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="member-trainers-page">
    <div class="member-profile-layout">
        <a class="member-back-link" href="trainers.php">&larr; Back to All Trainers</a>
        <div class="member-profile-header">
            <div class="member-trainer-avatar">
                <?php if ($avatar !== null): ?>
                    <img src="../<?php echo e($avatar); ?>" onerror="this.onerror=null;this.src='../assets/trainer-avatar-placeholder.svg'"
                         alt="<?php echo e($name); ?> profile photo"
                         width="112" height="112">
                <?php else: ?>
                    <img src="../assets/trainer-avatar-placeholder.svg" alt="Default trainer avatar" width="112" height="112">
                <?php endif; ?>
            </div>
            <div>
                <p class="subtitle">TRAINER PROFILE</p>
                <h1><?php echo e($name); ?></h1>
                <p class="member-trainer-specialization"><?php echo e($specialization !== "" ? $specialization : "Specialization to be updated"); ?></p>
            </div>
        </div>

        <div class="member-trainer-stats member-profile-stats">
            <p><strong>Experience</strong><span><?php echo (int) $trainer["experience_years"]; ?> years</span></p>
            <p><strong>Session Price</strong><span><?php echo $price > 0 ? "RM " . e(number_format($price, 2)) : "Price to be confirmed"; ?></span></p>
        </div>

        <section class="member-profile-section">
            <h2>About Me</h2>
            <p><?php echo $bio !== "" ? nl2br(e($bio), false) : "This trainer has not added a biography yet."; ?></p>
        </section>
        <section class="member-profile-section">
            <h2>Certifications</h2>
            <p><?php echo $certifications !== "" ? nl2br(e($certifications), false) : "Certifications have not been added yet."; ?></p>
        </section>
        <?php
            $bookingErrors = [
                'unavailable' => 'This session is no longer available. Please select another time.',
                'overlap' => 'You already have an overlapping pending or confirmed session.',
                'price' => 'This trainer has not set a session price yet. Please choose another trainer.',
                'price_changed' => 'The trainer price changed. Review the new price before booking.',
                'membership' => 'You need a paid Membership covering the entire session date. Renew or activate a plan first.',
                'balance' => 'Insufficient wallet balance. Top up your wallet before booking this paid session.',
                'benefit' => 'VIP free sessions were used in another booking. Please refresh and try again.',
                'priority' => 'This newly published session is still in VIP early access. It opens to all eligible members at the displayed release time.',
                'duplicate' => 'This booking form was already used. Refresh to start a new request.',
                'system' => 'Unable to submit booking. Check that Step 15 SQL was imported or try again.',
            ];
            $errorKey = $_GET['booking_error'] ?? '';
        ?>
        <?php if (is_string($errorKey) && isset($bookingErrors[$errorKey])): ?>
            <div class="error-message" role="alert"><?php echo e($bookingErrors[$errorKey]); ?></div>
        <?php endif; ?>
        <section class="member-profile-section" aria-label="Upcoming trainer availability">
            <h2>Available Training Times</h2>
            <p>Select a future session (MYT / UTC+8). A valid Membership must cover its full duration. <strong>VIP Priority:</strong> newly published slots at least 24 hours away are VIP-only for their first 60 minutes, then available to all. Existing and near-term slots have no early-access restriction. VIP free-session credits and demo-wallet charges work as before.</p>
            <div class="booking-payment-info">Your wallet: <strong>RM <?php echo e(walletAmount($walletBalance)); ?></strong> · <a href="wallet.php">Top Up</a> · <a href="membership.php">My Membership</a></div>
            <?php if (count($availableSlots) === 0): ?>
                <div class="availability-empty availability-preview-empty">No available time slots have been added yet.</div>
            <?php else: ?>
                <div class="availability-preview-list">
                    <?php foreach ($availableSlots as $slot): ?>
                        <?php
                            $start = new DateTimeImmutable($slot["start_time"], $zone);
                            $end = new DateTimeImmutable($slot["end_time"], $zone);
                        ?>
                        <div class="availability-preview-item availability-booking-choice">
                            <div class="booking-slot-text">
                                <span><?php echo e($start->format("D, d M Y")); ?></span>
                                <strong><?php echo e($start->format("H:i")); ?> – <?php echo e($end->format("H:i")); ?> MYT</strong>
                            </div>
                            <?php
                                $coveredPlan = null;
                                foreach ($coverages as $period) {
                                    if ($period['start_at'] <= $slot['start_time'] && $period['end_at'] >= $slot['end_time']) {
                                        $coveredPlan = $period;
                                        break;
                                    }
                                }
                                $inPriorityWindow = bookingVipEarlyAccessActive($slot, $nowLocal);
                                $hasVipPriority = bookingMembershipHasPriority($coveredPlan);
                                $priorityLocked = $inPriorityWindow && !$hasVipPriority;
                                $freeVip = $coveredPlan && (int) $coveredPlan['free_sessions_used'] < (int) $coveredPlan['free_sessions_total'];
                                $remainingVip = $coveredPlan ? max(0, (int) $coveredPlan['free_sessions_total'] - (int) $coveredPlan['free_sessions_used']) : 0;
                                $bookingPriceText = $freeVip ? 'Use VIP free session (' . $remainingVip . ' left)' : 'Pay RM ' . walletAmount($priceRaw) . ' (wallet)';
                            ?>
                            <?php if ($inPriorityWindow): ?>
                                <div class="booking-priority-info">
                                    <span class="booking-priority-pill">VIP Early Access</span>
                                    <small>General booking opens <?php echo e((new DateTimeImmutable($slot['priority_release_at'], $zone))->format('d M, H:i')); ?> MYT</small>
                                </div>
                            <?php endif; ?>
                            <?php if ($price <= 0): ?>
                                <span class="booking-price-unset">Price not set</span>
                            <?php elseif (!$coveredPlan): ?>
                                <a href="membership.php" class="booking-membership-required">Membership Required</a>
                            <?php elseif ($priorityLocked): ?>
                                <span class="booking-priority-locked">VIP early access only. Come back after the time shown above.</span>
                            <?php else: ?>
                                <form method="POST" action="book_slot.php"
                                      onsubmit="return confirm(<?php echo e(json_encode($freeVip ? 'Use one VIP complimentary session to request this slot? Your trainer will review the request.' : 'Deduct RM ' . walletAmount($priceRaw) . ' from your wallet now to request this booking? If declined or cancelled before the session, it will be refunded.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>);">
                                    <input type="hidden" name="csrf_token" value="<?php echo e(bookingCsrfToken()); ?>">
                                    <input type="hidden" name="trainer_id" value="<?php echo (int) $trainerId; ?>">
                                    <input type="hidden" name="availability_id" value="<?php echo (int) $slot['availability_id']; ?>">
                                    <input type="hidden" name="expected_price" value="<?php echo e($priceRaw); ?>">
                                    <input type="hidden" name="request_key" value="<?php echo e(bookingPaymentKey()); ?>">
                                    <button class="booking-confirm-button" type="submit"><?php echo e($bookingPriceText); ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <div class="member-booking-notice">
            <strong>Request a Personal Training Session</strong>
            <p>Booking requests reserve the slot while Trainer approval is pending. VIP requests receive priority placement in the Trainer approval list, without displacing already reserved sessions. Basic and Premium (plus VIP after free credits) pay using wallet credits. Future cancellations or declines restore the original payment or allowance.</p>
            <a href="my_bookings.php" class="admin-manage-button">View My Bookings</a>
        </div>
    </div>
</main>
</body>
</html>
