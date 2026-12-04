<?php
/**
 * AF Gym first-time administrator bootstrap (CLI only).
 * Run once after database/install_fresh.sql is imported.
 * Subsequent normal administrators are created by a logged-in Super Admin.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied.');
}
require_once __DIR__ . '/db.php';

// Never create a new privileged account if administrators already exist.
$stmt = $conn->prepare("SELECT COUNT(*) AS admin_count FROM users WHERE role = 'admin'");
$stmt->execute();
$existingAdmins = (int) $stmt->get_result()->fetch_assoc()['admin_count'];
$stmt->close();
if ($existingAdmins > 0) {
    exit("An Admin account already exists. Use Manage Admins after logging in as Super Admin.\n");
}

fwrite(STDOUT, "=== AF Gym: Create First Super Admin ===\n");
fwrite(STDOUT, "Full name: ");
$name = trim((string) fgets(STDIN));
fwrite(STDOUT, "Email: ");
$email = trim((string) fgets(STDIN));
fwrite(STDOUT, "Password (12-72 bytes; input visible in console): ");
$password = rtrim((string) fgets(STDIN), "\r\n");

if ($name === '' || strlen($name) > 100 ||
    strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($password) < 12 || strlen($password) > 72) {
    exit("Invalid details. Use a valid email and a 12-72-byte password.\n");
}
$hash = password_hash($password, PASSWORD_DEFAULT);
$password = '';
try {
    $stmt = $conn->prepare(
        "INSERT INTO users (full_name, email, password, role, admin_level, status)
         VALUES (?, ?, ?, 'admin', 'super', 'active')"
    );
    $stmt->bind_param('sss', $name, $email, $hash);
    $stmt->execute();
    $stmt->close();
    fwrite(STDOUT, "Super Admin created. Sign in at http://localhost/af_gymmanagement/login.php\n");
} catch (mysqli_sql_exception $exception) {
    fwrite(STDERR, "Could not create Super Admin. Check database access and account details.\n");
    exit(1);
}
