<?php
require_once "../auth.php";
requireRole("admin");
require_once "../trainer_image.php";
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
if (empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(400); exit("Invalid Trainer ID."); }
$stmt = $conn->prepare("SELECT full_name, email FROM users WHERE user_id = ? AND role = 'trainer'");
$stmt->bind_param("i", $id); $stmt->execute();
$trainer = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$trainer) { http_response_code(404); exit("Trainer not found."); }
$stmt = $conn->prepare("SELECT specialization, experience_years, bio, certifications, session_price, profile_image FROM trainer_profiles WHERE trainer_id = ?");
$stmt->bind_param("i", $id); $stmt->execute();
$profile = $stmt->get_result()->fetch_assoc() ?: []; $stmt->close();
$specialization = $profile["specialization"] ?? "";
$experience = $profile["experience_years"] ?? "0";
$bio = $profile["bio"] ?? "";
$certifications = $profile["certifications"] ?? "";
$price = $profile["session_price"] ?? "0.00";
$currentAvatar = $profile["profile_image"] ?? null;
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403); exit("Invalid request.");
    }
    $specialization = trim(gymPostString("specialization") ?? "");
    $experience = trim(gymPostString("experience_years") ?? "");
    $bio = trim(gymPostString("bio") ?? "");
    $certifications = trim(gymPostString("certifications") ?? "");
    $price = trim(gymPostString("session_price") ?? "");
    if ($specialization === "" || strlen($specialization) > 150) {
        $error = "Specialization is required (maximum 150 characters).";
    } elseif (filter_var($experience, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 80]]) === false) {
        $error = "Experience must be a whole number between 0 and 80.";
    } elseif (strlen($bio) > 5000 || strlen($certifications) > 3000) {
        $error = "Bio or certifications are too long.";
    } elseif (!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D', $price)) {
        $error = "Enter a valid nonnegative price (up to 2 decimal places).";
    } else {
        $uploadError = "";
        $uploadedAvatar = uploadTrainerAvatar($_FILES["profile_image"] ?? null, $uploadError);
        if ($uploadError !== "") {
            $error = $uploadError;
        } else {
        $savedAvatar = $uploadedAvatar ?? $currentAvatar;
        try {
            $years = (int)$experience;
            $stmt = $conn->prepare("INSERT INTO trainer_profiles (trainer_id, specialization, experience_years, bio, certifications, session_price, profile_image) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE specialization = VALUES(specialization), experience_years = VALUES(experience_years), bio = VALUES(bio), certifications = VALUES(certifications), session_price = VALUES(session_price), profile_image = VALUES(profile_image)");
            $stmt->bind_param("isissss", $id, $specialization, $years, $bio, $certifications, $price, $savedAvatar);
            $stmt->execute(); $stmt->close();
            if ($uploadedAvatar !== null) {
                deleteTrainerAvatar($currentAvatar);
            }
            header("Location: manage_trainers.php?profile_updated=1"); exit;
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
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Edit Trainer Profile | AF Gym</title><link rel="stylesheet" href="../style.css?v=step22_ui_1">    <script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar"><a href="../index.php" class="logo">AF<span>GYM</span></a>
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation"><a href="dashboard.php">Dashboard</a><a href="manage_trainers.php">Manage Trainers</a><a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a></nav></header>
<main class="auth-container"><div class="auth-box trainer-profile-box">
<h2>Edit Trainer Profile</h2><p class="auth-subtitle">Manage trainer information and session pricing.</p>
<p class="trainer-profile-name">Trainer: <?= e($trainer["full_name"]) ?></p>
<?php if ($error !== ""): ?><div class="error-message"><?= e($error) ?></div><?php endif; ?>
<form method="POST" enctype="multipart/form-data" action="edit_trainer_profile.php?id=<?= (int)$id ?>">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
<div class="form-group">
<label for="profile_image">Trainer Photo</label>
<?php if (!empty($currentAvatar) && trainerAvatarPath($currentAvatar) === null): ?>
                    <div class="gym-image-warning" role="status">Your previously uploaded photo is missing. The default avatar is shown. Please upload it again, and back up the uploads folder.</div>
                <?php endif; ?>
                <div class="trainer-image-upload">
  <div class="trainer-image-preview">
    <?php $avatarPreview = trainerAvatarPath($currentAvatar); ?>
    <?php if ($avatarPreview !== null): ?>
      <img src="../<?= e($avatarPreview) ?>" onerror="this.onerror=null;this.src='../assets/trainer-avatar-placeholder.svg'" alt="Current trainer profile photo" width="104" height="104">
    <?php else: ?><img src="../assets/trainer-avatar-placeholder.svg" alt="Default trainer avatar" width="104" height="104"><?php endif; ?>
  </div>
  <div class="trainer-image-controls">
    <input type="file" name="profile_image" id="profile_image" accept="image/jpeg,image/png,image/webp">
    <small>JPG, PNG or WebP, maximum 2 MB. Leave blank to keep the current photo.</small>
  </div>
</div>
</div>
<div class="form-group"><label for="specialization">Specialization</label><input id="specialization" type="text" name="specialization" maxlength="150" required value="<?= e($specialization) ?>"></div>
<div class="form-group"><label for="experience">Experience (Years)</label><input id="experience" type="number" name="experience_years" min="0" max="80" step="1" required value="<?= e($experience) ?>"></div>
<div class="form-group"><label for="bio">Bio</label><textarea id="bio" name="bio" rows="5" maxlength="5000"><?= e($bio) ?></textarea></div>
<div class="form-group"><label for="certifications">Certifications</label><textarea id="certifications" name="certifications" rows="4" maxlength="3000"><?= e($certifications) ?></textarea></div>
<div class="form-group"><label for="price">Session Price (RM)</label><input id="price" type="number" name="session_price" min="0" max="99999999.99" step="0.01" required value="<?= e($price) ?>"><small>Only Admin can change this price.</small></div>
<button type="submit" class="auth-button">Save Trainer Profile</button></form>
<p class="auth-login-link"><a href="manage_trainers.php">Back to Manage Trainers</a></p>
</div></main></body></html>
