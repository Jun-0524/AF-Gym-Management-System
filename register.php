<?php
require_once __DIR__ . '/security.php';
gymStartSession();
require_once __DIR__ . '/db.php';

$error = '';
$success = '';
$full_name = '';
$email = '';
$phone = '';
gymCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nameInput = gymPostString('full_name');
    $emailInput = gymPostString('email');
    $phoneInput = gymPostString('phone');
    $password = gymPostString('password');
    $confirm = gymPostString('confirm_password');
    $full_name = trim($nameInput ?? '');
    $email = trim($emailInput ?? '');
    $phone = trim($phoneInput ?? '');

    if (!gymCsrfValid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Invalid form request. Refresh the page and try again.';
    } elseif ($nameInput === null || $emailInput === null || $phoneInput === null ||
              $password === null || $confirm === null) {
        $error = 'Invalid form values.';
    } elseif ($full_name === '' || $email === '' || $password === '' || $confirm === '') {
        $error = 'Please fill in all required fields.';
    } elseif (strlen($full_name) > 100 || strlen($email) > 150 || strlen($phone) > 20) {
        $error = 'One or more fields are too long.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Password must contain 8 to 72 bytes.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $stmt = $conn->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($exists) {
                $error = 'This email is already registered.';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (full_name, email, password, phone, role) VALUES (?, ?, ?, ?, 'member')");
                $stmt->bind_param('ssss', $full_name, $email, $hashed, $phone);
                $stmt->execute();
                $stmt->close();
                $success = 'Registration successful! You can now log in.';
                $full_name = $email = $phone = '';
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
        } catch (mysqli_sql_exception $ex) {
            $error = $ex->getCode() == 1062
                ? 'This email is already registered.'
                : 'Registration failed. Please try again.';
        }
    }
}

function display($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Register | AF Gym</title>

    <link rel="stylesheet" href="style.css?v=step20_security_1">
    <script src="assets/ui.js?v=step20_security_1" defer></script>
</head>

<body>

<header class="navbar">
    <a href="index.php" class="logo">
        AF<span>GYM</span>
    </a>

    
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation">
        <a href="index.php">Home</a>
        <a href="login.php">Login</a>
    </nav>
</header>

<main class="auth-container">

    <div class="auth-box">

        <h2>Create Account</h2>

        <p class="auth-subtitle">
            Join AF Gym and start your fitness journey.
        </p>

        <?php if ($error !== ""): ?>
            <div class="error-message">
                <?php echo display($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <div class="success-message">
                <?php echo display($success); ?>
            </div>

            <p class="auth-login-link">
                <a href="login.php">Go to Login</a>
            </p>
        <?php endif; ?>

        <form action="register.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo display(gymCsrfToken()); ?>">

            <div class="form-group">
                <label for="full_name">Full Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="100"
                    value="<?php echo display($full_name); ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    value="<?php echo display($email); ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="phone">Phone Number</label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    maxlength="20"
                    value="<?php echo display($phone); ?>"
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    maxlength="72"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >
            </div>

            <div class="form-group">
                <label for="confirm_password">
                    Confirm Password
                </label>

                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    maxlength="72"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >
            </div>

            <button type="submit" class="auth-button">
                Create Account
            </button>

        </form>

        <p class="auth-login-link">
            Already have an account?
            <a href="login.php">Login here</a>
        </p>

    </div>

</main>

</body>
</html>
