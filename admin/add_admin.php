<?php
require_once "../auth.php";
requireSuperAdmin();

$error = "";
$name = "";
$email = "";
$phone = "";

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $name = trim(gymPostString("full_name") ?? "");
    $email = trim(gymPostString("email") ?? "");
    $phone = trim(gymPostString("phone") ?? "");
    $password = gymPostString("password") ?? "";
    $confirmPassword = gymPostString("confirm_password") ?? "";

    if (
        $name === "" ||
        $email === "" ||
        $password === "" ||
        $confirmPassword === ""
    ) {
        $error = "Please fill in all required fields.";

    } elseif (strlen($name) > 100 ||
              strlen($email) > 150 ||
              strlen($phone) > 20) {
        $error = "One or more fields are too long.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address.";

    } elseif ((strlen($password) < 12 || strlen($password) > 72)) {
        $error = "Password must be 12 to 72 bytes long.";

    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";

    } else {

        $stmt = $conn->prepare(
            "SELECT user_id FROM users WHERE email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existing) {
            $error = "This email is already registered.";
        } else {

            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // New accounts are always Normal Admin
            $stmt = $conn->prepare(
                "INSERT INTO users
                (full_name, email, phone, password,
                 role, admin_level, status)
                VALUES (?, ?, ?, ?, 'admin', 'normal', 'active')"
            );

            $stmt->bind_param(
                "ssss",
                $name,
                $email,
                $phone,
                $hashedPassword
            );

            try {
                $stmt->execute();
                $stmt->close();

                // Prevent re-submission on refresh
                header("Location: manage_admins.php?created=1");
                exit();

            } catch (mysqli_sql_exception $e) {
                $stmt->close();
                $error = "Unable to create admin account.";
            }
        }
    }
}

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Add Admin | AF Gym</title>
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
        <a href="manage_admins.php">Manage Admins</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="auth-container">

    <div class="auth-box">

        <h2>Add New Admin</h2>

        <p class="auth-subtitle">
            Create a Normal Admin account.
        </p>

        <?php if ($error !== ""): ?>
            <div class="error-message">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="add_admin.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION["csrf_token"]); ?>"
            >

            <div class="form-group">
                <label for="full_name">Full Name</label>
                <input type="text"
                       id="full_name"
                       name="full_name"
                       maxlength="100"
                       value="<?php echo e($name); ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input type="email"
                       id="email"
                       name="email"
                       maxlength="150"
                       value="<?php echo e($email); ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="tel"
                       id="phone"
                       name="phone"
                       maxlength="20"
                       value="<?php echo e($phone); ?>">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password"
                       id="password"
                       name="password"
                       minlength="12"
                       autocomplete="new-password"
                       required>
            </div>

            <div class="form-group">
                <label for="confirm_password">
                    Confirm Password
                </label>
                <input type="password"
                       id="confirm_password"
                       name="confirm_password"
                       minlength="12"
                       autocomplete="new-password"
                       required>
            </div>

            <button type="submit" class="auth-button">
                Create Admin
            </button>

        </form>

        <p class="auth-login-link">
            <a href="manage_admins.php">
                Back to Manage Admins
            </a>
        </p>

    </div>

</main>

</body>
</html>
