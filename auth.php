<?php
require_once __DIR__ . "/security.php";
gymStartSession();
require_once __DIR__ . "/db.php";

// Check whether user is logged in
function requireLogin() {
    if (!isset($_SESSION["user_id"]) || !filter_var($_SESSION["user_id"], FILTER_VALIDATE_INT)) {
        header("Location: /af_gymmanagement/login.php");
        exit();
    }
    // Two-hour inactivity timeout; existing sessions receive a fresh timestamp.
    $last = (int) ($_SESSION['gym_last_activity'] ?? time());
    if (time() - $last > 7200) {
        gymEndSession();
        header("Location: /af_gymmanagement/login.php?expired=1");
        exit();
    }
    $_SESSION['gym_last_activity'] = time();
}

// Check whether user has the required role
function requireRole($role) {
    requireLogin();

    $allowedRoles = ["admin", "trainer", "member"];

    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        exit("403 Forbidden: Access denied.");
    }

    // Read the latest account permissions from database
    global $conn;

    $stmt = $conn->prepare(
        "SELECT role, admin_level, status
         FROM users
         WHERE user_id = ?"
    );

    $userId = (int) $_SESSION["user_id"];
    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Reject deleted or inactive accounts
    if (!$user || $user["status"] !== "active") {
        gymEndSession();

        header("Location: /af_gymmanagement/login.php");
        exit();
    }

    // Update session with current database permissions
    $_SESSION["role"] = $user["role"];
    $_SESSION["admin_level"] = $user["admin_level"];

    if ($user["role"] !== $role) {
        http_response_code(403);
        exit("403 Forbidden: Access denied.");
    }
}

// Only Super Admin can access
function requireSuperAdmin() {
    requireRole("admin");

    if (
        ($_SESSION["admin_level"] ?? null) !== "super"
    ) {
        http_response_code(403);
        exit("403 Forbidden: Super Admin only.");
    }
}
