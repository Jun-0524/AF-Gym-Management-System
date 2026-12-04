<?php
require_once "../auth.php";

requireSuperAdmin();
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$sql = "SELECT user_id, full_name, email,
               admin_level, status, created_at
        FROM users
        WHERE role = 'admin'
        ORDER BY user_id ASC";

$result = $conn->query($sql);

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

    <title>Manage Admins | AF Gym</title>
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
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="manage-admins-page">

    <div class="manage-admins-header">

        <div>
            <h1>Manage Admins</h1>
            <p>View and manage administrator accounts.</p>
        </div>

        <div class="admin-header-actions">

            <span class="admin-role-badge">
                Super Admin Only
            </span>

            <a href="add_admin.php"
               class="admin-manage-button">
                + Add Admin
            </a>

        </div>

    </div>

    <?php if (isset($_GET["created"]) &&
              $_GET["created"] === "1"): ?>

        <div class="admin-success-message">
            Admin account created successfully!
        </div>
        <?php endif; ?>

     <?php if (
        isset($_GET["updated"]) &&
        $_GET["updated"] === "1"
        ): ?>

        <div class="admin-success-message">
            Admin account updated successfully!
        </div>
        <?php endif; ?>

    <?php if (
        isset($_GET["status_updated"]) &&
        $_GET["status_updated"] === "1"
        ): ?>
        <div class="admin-success-message">
            Admin account status updated successfully!
        </div>
        <?php endif; ?>
    

    <p class="af-table-hint">↔ Swipe sideways to see all columns.</p>
    

    <div class="admin-table-container" role="region" aria-label="Scrollable data table" tabindex="0">

        <table class="admin-table">

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Admin Level</th>
                    <th>Status</th>
                    <th>Created At</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($result->num_rows > 0): ?>

                <?php while ($admin = $result->fetch_assoc()): ?>

                    <tr>
                        <td>
                            <?php echo e($admin["user_id"]); ?>
                        </td>

                        <td>
                            <?php echo e($admin["full_name"]); ?>
                        </td>

                        <td>
                            <?php echo e($admin["email"]); ?>
                        </td>

                        <td>
                            <span class="level-badge">
                                <?php
                                echo $admin["admin_level"] === "super"
                                    ? "Super Admin"
                                    : "Normal Admin";
                                ?>
                            </span>
                        </td>

                        <td>
                            <span class="<?php
                                echo $admin["status"] === "active"
                                    ? "status-active"
                                    : "status-inactive";
                            ?>">
                                <?php echo e($admin["status"]); ?>
                            </span>
                        </td>

                        <td>
                            <?php echo e($admin["created_at"]); ?>
                        </td>
                        
                        <td>
                            <div class="admin-action-buttons">
                                <a href="edit_admin.php?id=<?php
                                echo (int) $admin["user_id"];
                                ?>" class="admin-edit-button">
                                Edit
                            </a>
                            
                            <?php if (
                                (int) $admin["user_id"] !==
                                (int) $_SESSION["user_id"]
                                ): ?>
                                
                                <form method="POST"
                                action="toggle_admin_status.php"
                                onsubmit="return confirm('Are you sure you want to change this admin account status?');">
                                
                                <input type="hidden"
                                name="csrf_token"
                                value="<?php
                                echo e($_SESSION["csrf_token"]);
                                ?>">
                                
                                <input type="hidden"
                                name="admin_id"
                                value="<?php
                                echo (int) $admin["user_id"];
                                ?>">
                                
                                <?php if ($admin["status"] === "active"): ?>
                                    <input type="hidden"
                                    name="action"
                                    value="deactivate">
                                    
                                    <button type="submit"
                                    class="admin-deactivate-button">
                                    Deactivate
                                </button>
                                
                                <?php else: ?>
                                    <input type="hidden"
                                    name="action"
                                    value="activate">
                                    <button type="submit"
                                    class="admin-activate-button">
                                    Activate
                                </button>
                                <?php endif; ?>
                            </form>
                            <?php else: ?>
                                
                                <span class="admin-self-label">
                                    Your Account
                                </span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="7">
                        No admin accounts found.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</main>

</body>
</html>
