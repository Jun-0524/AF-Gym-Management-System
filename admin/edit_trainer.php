<?php
require_once "../auth.php";

requireRole("admin");

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";

// Validate Trainer ID
$trainerId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$trainerId || $trainerId < 1) {
    http_response_code(400);
    exit("Invalid Trainer ID.");
}

// Get Trainer information
$stmt = $conn->prepare(
    "SELECT user_id, full_name, email, phone, status
     FROM users
     WHERE user_id = ? AND role = 'trainer'"
);

$stmt->bind_param("i", $trainerId);
$stmt->execute();

$trainer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$trainer) {
    http_response_code(404);
    exit("Trainer account not found.");
}

$name = $trainer["full_name"];
$email = $trainer["email"];
$phone = $trainer["phone"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $name = trim(gymPostString("full_name") ?? "");
    $email = trim(gymPostString("email") ?? "");
    $phone = trim(gymPostString("phone") ?? "");

    if ($name === "" || $email === "") {
        $error = "Name and Email are required.";

    } elseif (
        strlen($name) > 100 ||
        strlen($email) > 150 ||
        strlen($phone) > 20
    ) {
        $error = "One or more fields are too long.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address.";

    } else {

        // Check duplicate email
        $stmt = $conn->prepare(
            "SELECT user_id
             FROM users
             WHERE email = ? AND user_id != ?
             LIMIT 1"
        );

        $stmt->bind_param("si", $email, $trainerId);
        $stmt->execute();

        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existing) {
            $error = "Email is already registered.";

        } else {

            try {
                $stmt = $conn->prepare(
                    "UPDATE users
                     SET full_name = ?,
                         email = ?,
                         phone = ?
                     WHERE user_id = ?
                       AND role = 'trainer'"
                );

                $stmt->bind_param(
                    "sssi",
                    $name,
                    $email,
                    $phone,
                    $trainerId
                );

                $stmt->execute();
                $stmt->close();

                header(
                    "Location: manage_trainers.php?updated=1"
                );
                exit();

            } catch (mysqli_sql_exception $ex) {
                $error = "Unable to update Trainer account.";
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

    <title>Edit Trainer | AF Gym</title>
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
        <a href="manage_trainers.php">Manage Trainers</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="auth-container">

    <div class="auth-box">

        <h2>Edit Trainer</h2>

        <p class="auth-subtitle">
            Update trainer account information.
        </p>

        <?php if ($error !== ""): ?>
            <div class="error-message">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST"
              action="edit_trainer.php?id=<?php
                  echo $trainerId;
              ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?php
                       echo e($_SESSION["csrf_token"]);
                   ?>">

            <div class="form-group">
                <label>Full Name</label>

                <input type="text"
                       name="full_name"
                       maxlength="100"
                       value="<?php echo e($name); ?>"
                       required>
            </div>

            <div class="form-group">
                <label>Email</label>

                <input type="email"
                       name="email"
                       maxlength="150"
                       value="<?php echo e($email); ?>"
                       required>
            </div>

            <div class="form-group">
                <label>Phone Number</label>

                <input type="tel"
                       name="phone"
                       maxlength="20"
                       value="<?php echo e($phone); ?>">
            </div>

            <div class="form-group">
                <label>Account Status</label>

                <input type="text"
                       value="<?php
                           echo e($trainer["status"]);
                       ?>"
                       disabled>
            </div>

            <button type="submit" class="auth-button">
                Save Changes
            </button>

        </form>

        <p class="auth-login-link">
            <a href="manage_trainers.php">
                Back to Manage Trainers
            </a>
        </p>

    </div>

</main>

</body>
</html>
