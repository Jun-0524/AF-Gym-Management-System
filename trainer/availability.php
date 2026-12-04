<?php
require_once "../auth.php";
requireRole("trainer");
require_once __DIR__ . '/../notification_helpers.php';

// Availability times are entered and shown in Malaysia local time.
date_default_timezone_set("Asia/Kuala_Lumpur");
$zone = new DateTimeZone("Asia/Kuala_Lumpur");
$now = new DateTimeImmutable("now", $zone);
$trainerId = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$dateInput = "";
$startInput = "09:00";
$endInput = "10:00";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Invalid request. Please refresh the page and try again.");
    }

    $action = $_POST["action"] ?? "";
    if ($action === "add") {
        $dateInput = is_string($_POST["slot_date"] ?? null) ? trim($_POST["slot_date"]) : "";
        $startInput = is_string($_POST["start_time"] ?? null) ? trim($_POST["start_time"]) : "";
        $endInput = is_string($_POST["end_time"] ?? null) ? trim($_POST["end_time"]) : "";

        if (
            !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dateInput) ||
            !preg_match('/^\d{2}:\d{2}$/D', $startInput) ||
            !preg_match('/^\d{2}:\d{2}$/D', $endInput)
        ) {
            $error = "Please enter a valid date, start time, and end time.";
        } else {
            $start = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i', "$dateInput $startInput", $zone
            );
            $end = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i', "$dateInput $endInput", $zone
            );

            if (
                !$start || !$end ||
                $start->format('Y-m-d H:i') !== "$dateInput $startInput" ||
                $end->format('Y-m-d H:i') !== "$dateInput $endInput"
            ) {
                $error = "Please enter a valid date and time.";
            } elseif ($start <= $now) {
                $error = "The slot must start in the future.";
            } elseif ($end <= $start) {
                $error = "End time must be later than start time on the same day.";
            } elseif (($end->getTimestamp() - $start->getTimestamp()) < 30 * 60 ||
                      ($end->getTimestamp() - $start->getTimestamp()) > 240 * 60) {
                $error = "Each session must last between 30 minutes and 4 hours.";
            } else {
                $startSql = $start->format("Y-m-d H:i:s");
                $endSql = $end->format("Y-m-d H:i:s");
                // VIP first access: 60 minutes after publishing a NEW slot that
                // is at least 24 hours away. Near-term sessions open to everyone.
                // NULL denotes general availability (including all pre-Step16 slots).
                $priorityReleaseSql = $start >= $now->modify('+24 hours')
                    ? $now->modify('+60 minutes')->format('Y-m-d H:i:s')
                    : null;
                try {
                    // Serialize changes to one trainer's availability, including the
                    // overlap check (two simultaneous submissions cannot clash).
                    $lockName = "afgym_availability_" . $trainerId;
                    $lockStmt = $conn->prepare("SELECT GET_LOCK(?, 5) AS acquired");
                    $lockStmt->bind_param("s", $lockName);
                    $lockStmt->execute();
                    $lockResult = $lockStmt->get_result()->fetch_assoc();
                    $lockStmt->close();
                    if ((int) ($lockResult["acquired"] ?? 0) !== 1) {
                        $error = "Schedule is busy. Please try saving again.";
                    } else {
                        $created = false;
                        try {
                            // Include 'booked' slots so they cannot be overwritten.
                            $stmt = $conn->prepare(
                                "SELECT availability_id
                                 FROM trainer_availability
                                 WHERE trainer_id = ? AND start_time < ? AND end_time > ?
                                 LIMIT 1"
                            );
                            $stmt->bind_param("iss", $trainerId, $endSql, $startSql);
                            $stmt->execute();
                            $overlap = $stmt->get_result()->fetch_assoc();
                            $stmt->close();

                            if ($overlap) {
                                $error = "This time overlaps an existing slot. Choose another time.";
                            } else {
                                $stmt = $conn->prepare(
                                    "INSERT INTO trainer_availability
                                        (trainer_id, start_time, end_time, status, priority_release_at)
                                     VALUES (?, ?, ?, 'available', ?)"
                                );
                                $stmt->bind_param("isss", $trainerId, $startSql, $endSql, $priorityReleaseSql);
                                $stmt->execute();
                                $stmt->close();
                                $created = true;
                            }
                        } finally {
                            $release = $conn->prepare("SELECT RELEASE_LOCK(?)");
                            $release->bind_param("s", $lockName);
                            $release->execute();
                            $release->close();
                        }
                        if ($created) {
                            header("Location: availability.php?added=1");
                            exit();
                        }
                    }
                } catch (mysqli_sql_exception $ex) {
                    $error = "Unable to save the slot. Check that the Step 10 SQL was imported.";
                }
            }
        }
    } elseif ($action === "delete") {
        $slotId = filter_var(
            $_POST["availability_id"] ?? null,
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );
        if ($slotId === false || $slotId === null) {
            $error = "Invalid availability slot.";
        } else {
            try {
                $nowSql = $now->format("Y-m-d H:i:s");
                $stmt = $conn->prepare(
                    "DELETE FROM trainer_availability
                     WHERE availability_id = ? AND trainer_id = ?
                       AND status = 'available' AND start_time > ?"
                );
                $stmt->bind_param("iis", $slotId, $trainerId, $nowSql);
                $stmt->execute();
                $deleted = $stmt->affected_rows;
                $stmt->close();
                if ($deleted === 1) {
                    header("Location: availability.php?deleted=1");
                    exit();
                }
                $error = "Unable to remove the slot. It may be booked, in the past, or already removed.";
            } catch (mysqli_sql_exception $ex) {
                $error = "Unable to remove the slot. Check that the Step 10 SQL was imported.";
            }
        }
    } else {
        $error = "Unknown action.";
    }
}

$slots = [];
try {
    $nowSql = $now->format("Y-m-d H:i:s");
    $stmt = $conn->prepare(
        "SELECT availability_id, start_time, end_time, status, priority_release_at
         FROM trainer_availability
         WHERE trainer_id = ? AND end_time > ?
         ORDER BY start_time ASC
         LIMIT 100"
    );
    $stmt->bind_param("is", $trainerId, $nowSql);
    $stmt->execute();
    $slots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = "Could not load availability. Import database/install_fresh.sql first.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Availability | AF Gym</title>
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
        <a href="availability.php" aria-current="page">Availability</a>
        <a href="bookings.php">Bookings</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="availability-page">
    <div class="availability-heading">
        <p class="subtitle">SET YOUR SCHEDULE</p>
        <h1>My Availability</h1>
        <p>Create training time slots for members to book. Newly published sessions at least 24 hours away offer VIP members the first 60 minutes of booking access; after that, everyone with an eligible membership can book. Existing and near-term slots remain open to all. Reserved slots cannot be deleted here; manage requests from <a href="bookings.php" class="booking-inline-link">My Bookings</a>. Times are Malaysia Time (MYT, UTC+8).</p>
    </div>

    <?php if (isset($_GET["added"]) && $_GET["added"] === "1"): ?>
        <div class="admin-success-message">Availability slot added successfully!</div>
    <?php endif; ?>
    <?php if (isset($_GET["deleted"]) && $_GET["deleted"] === "1"): ?>
        <div class="admin-success-message">Availability slot removed successfully!</div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="error-message" role="alert"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="availability-layout">
        <section class="availability-panel">
            <h2>Add Available Time</h2>
            <p class="availability-panel-note">Choose a future date and a session duration from 30 minutes to 4 hours. Slots cannot overlap.</p>
            <form class="availability-form" action="availability.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label for="slot_date">Date</label>
                    <input type="date" id="slot_date" name="slot_date"
                           min="<?php echo $now->format('Y-m-d'); ?>"
                           value="<?php echo e($dateInput); ?>" required>
                </div>
                <div class="availability-time-fields">
                    <div class="form-group">
                        <label for="start_time">Start Time</label>
                        <input type="time" id="start_time" name="start_time"
                               value="<?php echo e($startInput); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="end_time">End Time</label>
                        <input type="time" id="end_time" name="end_time"
                               value="<?php echo e($endInput); ?>" required>
                    </div>
                </div>
                <button class="auth-button" type="submit">Add Time Slot</button>
            </form>
        </section>

        <section class="availability-panel">
            <div class="availability-list-heading">
                <div>
                    <h2>Upcoming Slots</h2>
                    <p class="availability-panel-note"><?php echo count($slots); ?> upcoming slot(s), showing up to 100.</p>
                </div>
            </div>
            <?php if (count($slots) === 0): ?>
                <div class="availability-empty">No upcoming slots yet. Add your first session time on the left.</div>
            <?php else: ?>
                <div class="availability-list">
                <?php foreach ($slots as $slot): ?>
                    <?php
                        $start = new DateTimeImmutable($slot['start_time'], $zone);
                        $end = new DateTimeImmutable($slot['end_time'], $zone);
                        $isBooked = $slot["status"] === "booked";
                    ?>
                    <div class="availability-item">
                        <div class="availability-item-info">
                            <strong><?php echo e($start->format('D, d M Y')); ?></strong>
                            <span><?php echo e($start->format('H:i')); ?> – <?php echo e($end->format('H:i')); ?> MYT</span>
                            <?php if (!$isBooked && is_string($slot['priority_release_at']) && $slot['priority_release_at'] > $now->format('Y-m-d H:i:s')): ?>
                                <span class="booking-priority-info">
                                    <span class="booking-priority-pill">VIP Early Access</span>
                                    <small>Open to all from <?php echo e((new DateTimeImmutable($slot['priority_release_at'], $zone))->format('d M, H:i')); ?> MYT</small>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="availability-actions">
                            <span class="availability-status <?php echo $isBooked ? 'availability-booked' : 'availability-open'; ?>">
                                <?php echo $isBooked ? 'Booked' : 'Available'; ?>
                            </span>
                            <?php if (!$isBooked && $start > $now): ?>
                                <form action="availability.php" method="POST"
                                      onsubmit="return confirm('Remove this available slot?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="availability_id" value="<?php echo (int) $slot["availability_id"]; ?>">
                                    <button class="availability-delete-button" type="submit">Remove</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
</body>
</html>
