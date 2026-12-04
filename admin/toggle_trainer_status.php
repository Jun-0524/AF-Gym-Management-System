
<?php
require_once "../auth.php";

requireRole("admin");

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

$trainerId = filter_input(
    INPUT_POST,
    "trainer_id",
    FILTER_VALIDATE_INT
);

$action = $_POST["action"] ?? "";

if (
    !$trainerId ||
    !in_array($action, ["activate", "deactivate"], true)
) {
    http_response_code(400);
    exit("Invalid request.");
}

$newStatus = $action === "activate"
    ? "active"
    : "inactive";

try {
    $stmt = $conn->prepare(
        "UPDATE users
         SET status = ?
         WHERE user_id = ?
           AND role = 'trainer'"
    );

    $stmt->bind_param(
        "si",
        $newStatus,
        $trainerId
    );

    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        $stmt->close();

        // Check whether trainer exists or is already in target state
        $check = $conn->prepare(
            "SELECT user_id
             FROM users
             WHERE user_id = ?
               AND role = 'trainer'"
        );

        $check->bind_param("i", $trainerId);
        $check->execute();

        $exists = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$exists) {
            http_response_code(404);
            exit("Trainer account not found.");
        }
    } else {
        $stmt->close();
    }

    header(
        "Location: manage_trainers.php?status_updated=1"
    );
    exit();

} catch (mysqli_sql_exception $ex) {
    http_response_code(500);
    exit("Unable to update Trainer account status.");
}
?>
