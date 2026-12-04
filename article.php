<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/article_helpers.php';
$conn->query("SET time_zone = '+08:00'");
$id = articlePositiveId($_GET['id'] ?? null);
if ($id === null) {
    http_response_code(404);
    exit('Article not found.');
}
try {
    $stmt = $conn->prepare(
        "SELECT article_id, article_type, title, summary, body, cover_image, published_at
         FROM gym_articles WHERE article_id = ? AND status = 'published' LIMIT 1"
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $article = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    http_response_code(503);
    exit('Articles are not available yet. Please ask Admin to install Step 17 SQL.');
}
if (!$article) {
    http_response_code(404);
    exit('Article not found or not published.');
}
$cover = articleCoverPath($article['cover_image']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo articleEscape($article['title']); ?> | AF Gym</title>
    <link rel="stylesheet" href="style.css?v=step22_ui_1">
    <script src="assets/ui.js?v=step19_ui_1" defer></script>
</head>
<body>
<header class="navbar">
    <a href="index.php" class="logo">AF<span>GYM</span></a>
    
    <button class="af-nav-toggle" type="button" aria-expanded="false" aria-controls="af-primary-nav" aria-label="Open navigation menu">
        <span class="af-nav-toggle-bars" aria-hidden="true"></span>
        <span class="af-nav-toggle-text">Menu</span>
    </button>
    <nav id="af-primary-nav" aria-label="Primary navigation">
        <a href="index.php">Home</a>
        <a href="articles.php">Articles</a>
        <a href="login.php">Login / Dashboard</a>
    </nav>
</header>
<main class="gym-content-page gym-article-reader">
    <a href="articles.php" class="gym-reader-back">← All Articles &amp; Stories</a>
    <div class="gym-article-reader-header">
        <span class="gym-type-pill"><?php echo articleEscape(articleTypeLabel($article['article_type'])); ?></span>
        <h1><?php echo articleEscape($article['title']); ?></h1>
        <p class="gym-reader-summary"><?php echo articleEscape($article['summary']); ?></p>
        <time>Published <?php echo articleEscape(articleDate($article['published_at'])); ?></time>
    </div>
    <img class="gym-reader-cover" src="<?php echo articleEscape($cover ?? 'assets/article-placeholder.svg'); ?>" onerror="this.onerror=null;this.src='assets/article-placeholder.svg'" alt="<?php echo articleEscape($article['title']); ?> cover">
    <article class="gym-reader-body"><?php echo articleEscape($article['body']); ?></article>
    <div class="gym-reader-end"><a href="articles.php" class="gym-content-button">Browse More Articles</a></div>
</main>
<footer><h3>AF GYM</h3><p>Build Your Stronger Self.</p><p>&copy; <?php echo date('Y'); ?> AF Gym.</p></footer>
</body>
</html>
