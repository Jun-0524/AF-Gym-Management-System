<?php
require_once "../auth.php";
requireSuperAdmin();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method Not Allowed.");
}

$token = $_POST["csrf_token"] ?? "";

if (
    !is_string($token) ||
    !isset($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    http_response_code(403);
    exit("Invalid request.");
}

$adminId = filter_input(
    INPUT_POST,
    "admin_id",
    FILTER_VALIDATE_INT
);

$action = $_POST["action"] ?? "";

if (
    !$adminId ||
    !in_array($action, ["activate", "deactivate"], true)
) {
    http_response_code(400);
    exit("Invalid request.");
}

if (
    $action === "deactivate" &&
    $adminId === (int) $_SESSION["user_id"]
) {
    http_response_code(403);
    exit("You cannot deactivate your own account.");
}

$newStatus = $action === "activate"
    ? "active"
    : "inactive";

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare(
        "SELECT admin_level, status
         FROM users
         WHERE user_id = ? AND role = 'admin'
         FOR UPDATE"
    );

    $stmt->bind_param("i", $adminId);
    $stmt->execute();

    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$admin) {
        $conn->rollback();
        http_response_code(404);
        exit("Admin account not found.");
    }

    if (
        $action === "deactivate" &&
        $admin["admin_level"] === "super" &&
        $admin["status"] === "active"
    ) {
        $stmt = $conn->prepare(
            "SELECT user_id
             FROM users
             WHERE role = 'admin'
               AND admin_level = 'super'
               AND status = 'active'
             FOR UPDATE"
        );

        $stmt->execute();
        $superAdmins = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (count($superAdmins) <= 1) {
            $conn->rollback();
            http_response_code(403);
            exit("Cannot deactivate the last active Super Admin.");
        }
    }

    $stmt = $conn->prepare(
        "UPDATE users
         SET status = ?
         WHERE user_id = ?
           AND role = 'admin'"
    );

    $stmt->bind_param("si", $newStatus, $adminId);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    header("Location: manage_admins.php?status_updated=1");
    exit();

} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    exit("Unable to update administrator status.");
}
?>
