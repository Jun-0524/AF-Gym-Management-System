<?php
require_once '../auth.php';
requireRole('admin');
require_once '../article_helpers.php';
$conn->query("SET time_zone = '+08:00'");
articleCsrfToken();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    articleVerifyCsrf();
    $id = articlePositiveId($_POST['article_id'] ?? null);
    $action = articleTextInput('action');
    if ($id === null || !in_array($action, ['publish', 'unpublish', 'delete'], true)) {
        $error = 'Invalid article action.';
    } else {
        try {
            $stmt = $conn->prepare('SELECT article_id, cover_image FROM gym_articles WHERE article_id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $existing = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$existing) {
                $error = 'Article not found. Please refresh the page.';
            } elseif ($action === 'delete') {
                $stmt = $conn->prepare('DELETE FROM gym_articles WHERE article_id = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                articleDeleteCover($existing['cover_image']);
                header('Location: articles.php?message=deleted');
                exit();
            } else {
                $newStatus = $action === 'publish' ? 'published' : 'draft';
                $now = date('Y-m-d H:i:s');
                $stmt = $conn->prepare(
                    "UPDATE gym_articles
                     SET status = ?,
                         published_at = CASE WHEN ? = 'published'
                           THEN COALESCE(published_at, ?) ELSE NULL END
                     WHERE article_id = ?"
                );
                $stmt->bind_param('sssi', $newStatus, $newStatus, $now, $id);
                $stmt->execute();
                $stmt->close();
                header('Location: articles.php?message=' . $action);
                exit();
            }
        } catch (mysqli_sql_exception $ex) {
            $error = 'Unable to update articles. Import database/install_fresh.sql first.';
        }
    }
}

$filter = $_GET['status'] ?? 'all';
if (!is_string($filter) || !in_array($filter, ['all', 'draft', 'published'], true)) $filter = 'all';
$articles = [];
$counts = ['draft' => 0, 'published' => 0];
try {
    $result = $conn->query('SELECT status, COUNT(*) AS total FROM gym_articles GROUP BY status');
    foreach ($result->fetch_all(MYSQLI_ASSOC) as $record) {
        $counts[$record['status']] = (int) $record['total'];
    }
    if ($filter === 'all') {
        $stmt = $conn->prepare(
            'SELECT article_id, article_type, title, summary, status, published_at, created_at, updated_at
             FROM gym_articles ORDER BY updated_at DESC, article_id DESC LIMIT 150'
        );
    } else {
        $stmt = $conn->prepare(
            'SELECT article_id, article_type, title, summary, status, published_at, created_at, updated_at
             FROM gym_articles WHERE status = ? ORDER BY updated_at DESC, article_id DESC LIMIT 150'
        );
        $stmt->bind_param('s', $filter);
    }
    $stmt->execute();
    $articles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Could not load articles. Import database/install_fresh.sql first.';
}
$messages = [
    'created' => 'Article created successfully.',
    'updated' => 'Article updated successfully.',
    'published' => 'Article published. It is now visible on the public site.',
    'unpublish' => 'Article unpublished. It is now hidden from the public site.',
    'deleted' => 'Article deleted successfully.',
];
$messageCode = $_GET['message'] ?? '';
$message = is_string($messageCode) ? ($messages[$messageCode] ?? '') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Articles | AF Gym</title>
    <link rel="stylesheet" href="../style.css?v=step22_ui_1">
    <script src="../assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar">
    <a href="../index.php" class="logo">AF<span>GYM</span></a>
    
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation">
        <a href="dashboard.php">Dashboard</a>
        <a href="articles.php" aria-current="page">Manage Articles</a>
        <a href="../articles.php">Public Articles</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="gym-content-page">
    <div class="gym-content-heading">
        <p class="subtitle">ADMIN CONTENT STUDIO</p>
        <h1>Articles &amp; Fitness Stories</h1>
        <p>Create articles and inspiring stories, save drafts, and control what is visible to members.</p>
    </div>
    <?php if ($message): ?><div class="admin-success-message" role="status"><?php echo articleEscape($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error-message" role="alert"><?php echo articleEscape($error); ?></div><?php endif; ?>
    <div class="gym-content-toolbar">
        <div class="gym-content-stats">
            <span><strong><?php echo $counts['published']; ?></strong> Published</span>
            <span><strong><?php echo $counts['draft']; ?></strong> Drafts</span>
        </div>
        <a href="article_form.php" class="gym-content-button">+ Create Article / Story</a>
    </div>
    <div class="gym-content-tabs" aria-label="Article status filter">
        <a href="articles.php" class="<?php echo $filter === 'all' ? 'is-active' : ''; ?>">All</a>
        <a href="articles.php?status=published" class="<?php echo $filter === 'published' ? 'is-active' : ''; ?>">Published</a>
        <a href="articles.php?status=draft" class="<?php echo $filter === 'draft' ? 'is-active' : ''; ?>">Drafts</a>
    </div>
    <?php if (!$articles): ?>
        <div class="gym-content-empty">
            <h2>No articles found</h2>
            <p>Start with a fitness tip, training guide, or member story (with the member's permission).</p>
            <a href="article_form.php" class="gym-content-button">Create First Article</a>
        </div>
    <?php else: ?>
        <div class="gym-admin-articles">
            <?php foreach ($articles as $article): ?>
                <?php $id = (int) $article['article_id']; ?>
                <article class="gym-admin-article-row">
                    <div class="gym-admin-article-copy">
                        <div class="gym-content-labels">
                            <span class="gym-type-pill"><?php echo articleEscape(articleTypeLabel($article['article_type'])); ?></span>
                            <span class="gym-status-pill <?php echo $article['status'] === 'published' ? 'gym-status-live' : 'gym-status-draft'; ?>">
                                <?php echo $article['status'] === 'published' ? 'Published' : 'Draft'; ?>
                            </span>
                        </div>
                        <h2><?php echo articleEscape($article['title']); ?></h2>
                        <p><?php echo articleEscape($article['summary']); ?></p>
                        <small>Updated <?php echo articleEscape(articleDate((string) $article['updated_at'])); ?> · Article #<?php echo $id; ?></small>
                    </div>
                    <div class="gym-admin-article-actions">
                        <a href="article_form.php?id=<?php echo $id; ?>" class="gym-content-outline">Edit</a>
                        <?php if ($article['status'] === 'published'): ?>
                            <a href="../article.php?id=<?php echo $id; ?>" class="gym-content-outline" target="_blank" rel="noopener">View</a>
                        <?php endif; ?>
                        <form method="POST" action="articles.php<?php echo $filter !== 'all' ? '?status=' . articleEscape($filter) : ''; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo articleEscape(articleCsrfToken()); ?>">
                            <input type="hidden" name="article_id" value="<?php echo $id; ?>">
                            <input type="hidden" name="action" value="<?php echo $article['status'] === 'published' ? 'unpublish' : 'publish'; ?>">
                            <button class="gym-content-outline" type="submit">
                                <?php echo $article['status'] === 'published' ? 'Unpublish' : 'Publish'; ?>
                            </button>
                        </form>
                        <form method="POST" action="articles.php" onsubmit="return confirm('Permanently delete this article and its image?');">
                            <input type="hidden" name="csrf_token" value="<?php echo articleEscape(articleCsrfToken()); ?>">
                            <input type="hidden" name="article_id" value="<?php echo $id; ?>">
                            <input type="hidden" name="action" value="delete">
                            <button class="gym-content-danger" type="submit">Delete</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
