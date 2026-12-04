
<?php
require_once "../auth.php";

// Only Trainer can access
requireRole("trainer");
require_once __DIR__ . '/../notification_helpers.php';
require_once "../trainer_image.php";

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

$trainerId = (int) $_SESSION["user_id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// Get trainer account name
$stmt = $conn->prepare(
    "SELECT full_name
     FROM users
     WHERE user_id = ?
       AND role = 'trainer'"
);

$stmt->bind_param("i", $trainerId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$trainerName = $user["full_name"] ?? "Trainer";

// Get existing profile
$stmt = $conn->prepare(
    "SELECT specialization, experience_years,
            bio, certifications, session_price, profile_image
     FROM trainer_profiles
     WHERE trainer_id = ?"
);

$stmt->bind_param("i", $trainerId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

$specialization = $profile["specialization"] ?? "";
$experience = $profile["experience_years"] ?? 0;
$bio = $profile["bio"] ?? "";
$certifications = $profile["certifications"] ?? "";
$sessionPrice = $profile["session_price"] ?? "0.00";
$currentAvatar = $profile["profile_image"] ?? null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $specialization = trim(gymPostString("specialization") ?? "");

    $experience = trim(gymPostString("experience_years") ?? "");

    $bio = trim(gymPostString("bio") ?? "");

    $certifications = trim(gymPostString("certifications") ?? "");

    // Session price is controlled by Admin
    // Trainer cannot edit it from this page

    if ($specialization === "") {
        $error = "Specialization is required.";

    } elseif (strlen($specialization) > 150) {
        $error = "Specialization is too long.";

    } elseif (
        filter_var(
            $experience,
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 0, "max_range" => 80]]
        ) === false
    ) {
        $error = "Experience must be between 0 and 80 years.";

    } elseif (strlen($bio) > 5000) {
        $error = "Bio is too long.";

    } elseif (strlen($certifications) > 3000) {
        $error = "Certifications are too long.";

    } else {
        $uploadError = "";
        $uploadedAvatar = uploadTrainerAvatar($_FILES["profile_image"] ?? null, $uploadError);
        if ($uploadError !== "") {
            $error = $uploadError;
        } else {
            $savedAvatar = $uploadedAvatar ?? $currentAvatar;
            try {
            // Create or update profile
            $stmt = $conn->prepare(
                "INSERT INTO trainer_profiles
                    (trainer_id, specialization,
                     experience_years, bio, certifications, profile_image)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    specialization = VALUES(specialization),
                    experience_years = VALUES(experience_years),
                    bio = VALUES(bio),
                    certifications = VALUES(certifications),
                    profile_image = VALUES(profile_image)"
            );

            $experienceInt = (int) $experience;

            $stmt->bind_param(
                "isisss",
                $trainerId,
                $specialization,
                $experienceInt,
                $bio,
                $certifications,
                $savedAvatar
            );

            $stmt->execute();
            $stmt->close();

            if ($uploadedAvatar !== null) {
                deleteTrainerAvatar($currentAvatar);
                $currentAvatar = $uploadedAvatar;
            }
            $success = "Profile updated successfully!";

            } catch (mysqli_sql_exception $ex) {
                if ($uploadedAvatar !== null) {
                    deleteTrainerAvatar($uploadedAvatar);
                }
                $error = "Unable to save trainer profile.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | AF Gym</title>

    <link rel="stylesheet" href="../style.css?v=step22_ui_1">
    <script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>

<body>

<header class="navbar">

    <a href="../index.php" class="logo">
        AF<span>GYM</span>
    </a>

    
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation">
        <a href="dashboard.php">Dashboard</a>
        <a href="profile.php">My Profile</a>
        <?php echo gymNotificationNav($conn, (int) $_SESSION['user_id']); ?>
        <a href="../contact_admin.php">Contact Admin</a>
        <a href="../logout.php">Logout</a>
    </nav>

</header>

<main class="auth-container">

    <div class="auth-box trainer-profile-box">

        <h2>My Trainer Profile</h2>

        <p class="auth-subtitle">
            Update your professional information.
        </p>

        <p class="trainer-profile-name">
            Trainer: <?php echo e($trainerName); ?>
        </p>

        <?php if ($error !== ""): ?>
            <div class="error-message">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <div class="admin-success-message">
                <?php echo e($success); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="profile.php" enctype="multipart/form-data">

            <input type="hidden"
                   name="csrf_token"
                   value="<?php
                       echo e($_SESSION["csrf_token"]);
                   ?>">

            <div class="form-group">
                <label for="profile_image">Trainer Photo</label>
                <?php if (!empty($currentAvatar) && trainerAvatarPath($currentAvatar) === null): ?>
                    <div class="gym-image-warning" role="status">Your previously uploaded photo is missing. The default avatar is shown. Please upload it again, and back up the uploads folder.</div>
                <?php endif; ?>
                <div class="trainer-image-upload">
                    <div class="trainer-image-preview">
                        <?php $avatarPreview = trainerAvatarPath($currentAvatar); ?>
                        <?php if ($avatarPreview !== null): ?>
                            <img src="../<?php echo e($avatarPreview); ?>" onerror="this.onerror=null;this.src='../assets/trainer-avatar-placeholder.svg'"
                                 alt="Current trainer profile photo" width="104" height="104">
                        <?php else: ?>
                            <img src="../assets/trainer-avatar-placeholder.svg" alt="Default trainer avatar" width="104" height="104">
                        <?php endif; ?>
                    </div>
                    <div class="trainer-image-controls">
                        <input type="file" id="profile_image" name="profile_image"
                               accept="image/jpeg,image/png,image/webp">
                        <small>JPG, PNG or WebP, maximum 2 MB. Leave blank to keep the current photo.</small>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Specialization</label>

                <input type="text"
                       name="specialization"
                       maxlength="150"
                       placeholder="e.g. Strength Training"
                       value="<?php
                           echo e($specialization);
                       ?>"
                       required>
            </div>

            <div class="form-group">
                <label>Experience (Years)</label>

                <input type="number"
                       name="experience_years"
                       min="0"
                       max="80"
                       step="1"
                       value="<?php
                           echo e($experience);
                       ?>"
                       required>
            </div>

            <div class="form-group">
                <label>Bio</label>

                <textarea name="bio"
                          rows="5"
                          maxlength="5000"
                          placeholder="Introduce yourself..."><?php
                    echo e($bio);
                ?></textarea>
            </div>

            <div class="form-group">
                <label>Certifications</label>

                <textarea name="certifications"
                          rows="4"
                          maxlength="3000"
                          placeholder="e.g. Certified Personal Trainer"><?php
                    echo e($certifications);
                ?></textarea>
            </div>

            <div class="form-group">
                <label>Session Price (RM)</label>

                <input type="text"
                       value="<?php
                           echo e(
                               number_format(
                                   (float) $sessionPrice,
                                   2
                               )
                           );
                       ?>"
                       disabled>

                <small>
                    Session price is managed by Admin.
                </small>
            </div>

            <button type="submit" class="auth-button">
                Save Profile
            </button>

        </form>

        <p class="auth-login-link">
            <a href="dashboard.php">
                Back to Dashboard
            </a>
        </p>

    </div>

</main>

</body>
</html>
