<?php
require_once "../auth.php";
requireRole("member");
require_once __DIR__ . '/../notification_helpers.php';
require_once "../trainer_image.php";

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

// Only active trainers who have a profile are displayed.
// Inactive trainers cannot be booked or viewed by members.
$stmt = $conn->prepare(
    "SELECT u.user_id, u.full_name, p.specialization,
            p.experience_years, p.session_price, p.profile_image
     FROM users AS u
     INNER JOIN trainer_profiles AS p ON p.trainer_id = u.user_id
     WHERE u.role = 'trainer' AND u.status = 'active'
     ORDER BY u.full_name ASC, u.user_id ASC"
);
$stmt->execute();
$trainers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Our Trainers | AF Gym</title>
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
        <a href="trainers.php" aria-current="page">Trainers</a>
        <a href="my_bookings.php">My Bookings</a>
        <a href="wallet.php">My Wallet</a>
        <a href="../articles.php">Articles</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="member-trainers-page">
    <div class="member-page-heading">
        <p class="subtitle">MEET YOUR COACH</p>
        <h1>Our Trainers</h1>
        <p>Find a professional trainer who matches your fitness goals.</p>
    </div>

    <?php if (count($trainers) === 0): ?>
        <div class="member-empty-state">
            <h2>Trainer profiles are coming soon</h2>
            <p>No active trainer profiles are available yet. Please check back later.</p>
            <a class="admin-manage-button" href="dashboard.php">Back to Dashboard</a>
        </div>
    <?php else: ?>
        <div class="member-trainers-grid">
            <?php foreach ($trainers as $trainer): ?>
                <?php
                    $name = trim((string) $trainer["full_name"]);
                    $initial = $name === "" ? "T" : strtoupper(substr($name, 0, 1));
                    $specialization = trim((string) ($trainer["specialization"] ?? ""));
                    $price = (float) $trainer["session_price"];
                    $avatar = trainerAvatarPath($trainer["profile_image"] ?? null);
                ?>
                <article class="member-trainer-card">
                    <div class="member-trainer-cover">
                        <div class="member-trainer-avatar">
                            <?php if ($avatar !== null): ?>
                                <img src="../<?php echo e($avatar); ?>" onerror="this.onerror=null;this.src='../assets/trainer-avatar-placeholder.svg'"
                                     alt="<?php echo e($name); ?> profile photo"
                                     loading="lazy" width="112" height="112">
                            <?php else: ?>
                                <img src="../assets/trainer-avatar-placeholder.svg" alt="Default trainer avatar" width="112" height="112">
                            <?php endif; ?>
                        </div>
                    </div>
                    <h2><?php echo e($name); ?></h2>
                    <p class="member-trainer-specialization">
                        <?php echo e($specialization !== "" ? $specialization : "Specialization to be updated"); ?>
                    </p>
                    <div class="member-trainer-stats">
                        <p><strong>Experience</strong><span><?php echo (int) $trainer["experience_years"]; ?> years</span></p>
                        <p><strong>Session Price</strong>
                            <span><?php echo $price > 0 ? "RM " . e(number_format($price, 2)) : "Price to be confirmed"; ?></span>
                        </p>
                    </div>
                    <a class="admin-manage-button" href="trainer_details.php?id=<?php echo (int) $trainer["user_id"]; ?>">View Profile</a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
