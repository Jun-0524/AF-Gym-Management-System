<?php
require_once __DIR__ . '/security.php';
gymStartSession();
require_once __DIR__ . '/db.php';

$error = '';
$email = '';
gymCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawEmail = gymPostString('email');
    $password = gymPostString('password');
    $email = $rawEmail === null ? '' : trim($rawEmail);

    if (!gymCsrfValid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Invalid form request. Refresh the page and try again.';
    } elseif (gymLoginLimited()) {
        $error = 'Too many login attempts. Please try again in a few minutes.';
    } elseif ($email === '' || $password === null || $password === '' ||
              strlen($email) > 150 || strlen($password) > 4096 ||
              !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email and password.';
        gymLoginFailed();
    } else {
        $stmt = $conn->prepare('SELECT user_id, full_name, email, password, role, status, admin_level FROM users WHERE email = ? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Invalid email or password.';
            gymLoginFailed();
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account is inactive.';
            gymLoginFailed();
        } else {
            // Clear any old role/session state before elevating authentication.
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['admin_level'] = $user['admin_level'];
            $_SESSION['gym_last_activity'] = time();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            if ($user['role'] === 'admin') {
                header('Location: admin/dashboard.php');
            } elseif ($user['role'] === 'trainer') {
                header('Location: trainer/dashboard.php');
            } else {
                header('Location: member/dashboard.php');
            }
            exit();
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

    <title>Login | AF Gym</title>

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
        <a href="register.php">Register</a>
    </nav>
</header>

<main class="auth-container">
    <div class="auth-box">

        <h2>Welcome Back</h2>

        <p class="auth-subtitle">
            Login to your AF Gym account.
        </p>

        <?php if ($error !== ""): ?>
            <div class="error-message">
                <?php echo display($error); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET["expired"])): ?><div class="error-message">Your session expired due to inactivity. Please log in again.</div><?php endif; ?>

        <form action="login.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo display(gymCsrfToken()); ?>">

            <div class="form-group">
                <label for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    value="<?php echo display($email); ?>"
                    autocomplete="email"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    maxlength="4096"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button type="submit" class="auth-button">
                Login
            </button>

        </form>

        <p class="auth-login-link">
            Don't have an account?
            <a href="register.php">Register here</a>
        </p>

    </div>
</main>

</body>
</html>
