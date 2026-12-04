<?php
require_once '../auth.php';
requireRole('admin');
require_once '../membership_helpers.php';
membershipCsrfToken();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    membershipValidateCsrf();
    $planId = filter_var($_POST['plan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $priceRaw = $_POST['price'] ?? null;
    $descriptionRaw = $_POST['description'] ?? null;
    $price = is_string($priceRaw) ? trim($priceRaw) : '';
    $description = is_string($descriptionRaw) ? trim($descriptionRaw) : '';
    if ($planId === false || $planId === null) {
        $error = 'Invalid membership plan.';
    } elseif (!preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $price) || (float) $price < 0.01 || (float) $price > 9999999.99) {
        $error = 'Enter a valid price between RM 0.01 and RM 9,999,999.99.';
    } elseif ($description === '' || (function_exists('mb_strlen') ? mb_strlen($description, 'UTF-8') : strlen($description)) > 500) {
        $error = 'Description must contain 1 to 500 characters.';
    } else {
        try {
            $stmt = $conn->prepare('UPDATE membership_plans SET price = ?, description = ? WHERE plan_id = ? AND is_active = 1');
            $stmt->bind_param('ssi', $price, $description, $planId);
            $stmt->execute();
            $stmt->close();
            // A no-op update is valid if Admin saved unchanged data.
            header('Location: membership_plans.php?updated=1');
            exit();
        } catch (mysqli_sql_exception $ex) {
            $error = 'Unable to save plan settings. Import Step 12 SQL first.';
        }
    }
}
$plans = [];
try {
    $stmt = $conn->prepare(
        "SELECT p.plan_id, p.code, p.name, p.price, p.duration_days,
                p.vip_free_sessions, p.priority_booking, p.description,
                (SELECT COUNT(*) FROM member_memberships mm
                 WHERE mm.plan_id = p.plan_id AND mm.status = 'valid'
                   AND mm.start_at <= ? AND mm.end_at > ?) AS active_members
         FROM membership_plans p
         ORDER BY FIELD(p.code, 'basic', 'premium', 'vip'), p.plan_id"
    );
    $now = membershipNow()->format('Y-m-d H:i:s');
    $stmt->bind_param('ss', $now, $now);
    $stmt->execute();
    $plans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Unable to load plans. Please import database/install_fresh.sql.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Membership Plans | AF Gym</title>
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
        <a href="manage_memberships.php">Members</a>
        <a href="membership_plans.php" aria-current="page">Membership Plans</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="membership-page">
    <div class="membership-heading">
        <p class="subtitle">ADMIN CONTROL PANEL</p>
        <h1>Membership Plans</h1>
        <p>Review Basic, Premium and VIP benefits, and update the listed price or description for future memberships.</p>
    </div>
    <?php if (($_GET['updated'] ?? '') === '1'): ?><div class="admin-success-message">Membership plan updated successfully! Existing membership snapshots are unchanged.</div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="error-message" role="alert"><?php echo membershipEscape($error); ?></div><?php endif; ?>
    <?php if (!$plans): ?><div class="booking-empty">No plans found. Import Step 12 SQL.</div><?php else: ?>
    <div class="membership-plan-grid membership-admin-plan-grid">
        <?php foreach ($plans as $plan): ?>
            <article class="membership-plan-card">
                <p class="membership-overline"><?php echo membershipEscape(strtoupper($plan['code'])); ?> PLAN</p>
                <h2><?php echo membershipEscape($plan['name']); ?></h2>
                <p class="membership-admin-note">Active members: <strong><?php echo (int) $plan['active_members']; ?></strong></p>
                <p class="membership-admin-note">Duration: <?php echo (int) $plan['duration_days']; ?> days</p>
                <p class="membership-admin-note">VIP free sessions per cycle: <?php echo (int) $plan['vip_free_sessions']; ?></p>
                <p class="membership-admin-note">Priority booking: <?php echo (int) $plan['priority_booking'] ? 'Yes — early access and review priority' : 'Standard access'; ?></p>
                <form method="POST" action="membership_plans.php" class="membership-admin-edit-form">
                    <input type="hidden" name="csrf_token" value="<?php echo membershipEscape(membershipCsrfToken()); ?>">
                    <input type="hidden" name="plan_id" value="<?php echo (int) $plan['plan_id']; ?>">
                    <label for="price-<?php echo (int) $plan['plan_id']; ?>">List price (RM)</label>
                    <input type="number" id="price-<?php echo (int) $plan['plan_id']; ?>" name="price" min="0.01" max="9999999.99" step="0.01" value="<?php echo membershipEscape($plan['price']); ?>" required>
                    <label for="description-<?php echo (int) $plan['plan_id']; ?>">Plan description</label>
                    <textarea id="description-<?php echo (int) $plan['plan_id']; ?>" name="description" maxlength="500" rows="5" required><?php echo membershipEscape($plan['description']); ?></textarea>
                    <button type="submit" class="booking-confirm-button">Save Plan</button>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</main>
</body>
</html>
