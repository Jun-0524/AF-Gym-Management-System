<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/article_helpers.php';
$conn->query("SET time_zone = '+08:00'");
$filter = $_GET['type'] ?? 'all';
if (!is_string($filter) || !in_array($filter, ['all', 'article', 'story'], true)) $filter = 'all';
$searchRaw = $_GET['q'] ?? '';
$search = is_string($searchRaw) ? trim($searchRaw) : '';
if (articleLength($search) > 80) $search = function_exists('mb_substr') ? mb_substr($search, 0, 80, 'UTF-8') : substr($search, 0, 80);
$articles = [];
$error = '';
try {
    $sql = 'SELECT article_id, article_type, title, summary, cover_image, published_at
            FROM gym_articles WHERE status = \'published\'';
    if ($filter !== 'all') $sql .= ' AND article_type = ?';
    if ($search !== '') $sql .= ' AND (title LIKE ? OR summary LIKE ?)';
    $sql .= ' ORDER BY published_at DESC, article_id DESC LIMIT 120';
    $stmt = $conn->prepare($sql);
    $pattern = '%' . $search . '%';
    if ($filter !== 'all' && $search !== '') $stmt->bind_param('sss', $filter, $pattern, $pattern);
    elseif ($filter !== 'all') $stmt->bind_param('s', $filter);
    elseif ($search !== '') $stmt->bind_param('ss', $pattern, $pattern);
    $stmt->execute();
    $articles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    $error = 'Articles are not available yet. Please ask Admin to install the Step 17 database update.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Articles &amp; Fitness Stories | AF Gym</title>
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
        <a href="articles.php" aria-current="page">Articles</a>
        <a href="login.php">Login / Dashboard</a>
    </nav>
</header>
<main class="gym-content-page">
    <div class="gym-content-heading">
        <p class="subtitle">LEARN • TRAIN • GROW</p>
        <h1>Articles &amp; Fitness Stories</h1>
        <p>Fitness guides, useful tips and community stories from AF Gym.</p>
    </div>
    <?php if ($error): ?><div class="error-message" role="alert"><?php echo articleEscape($error); ?></div><?php endif; ?>
    <div class="gym-content-tabs" aria-label="Content type filter">
        <a href="articles.php" class="<?php echo $filter === 'all' ? 'is-active' : ''; ?>">All Content</a>
        <a href="articles.php?type=article" class="<?php echo $filter === 'article' ? 'is-active' : ''; ?>">Fitness Articles</a>
        <a href="articles.php?type=story" class="<?php echo $filter === 'story' ? 'is-active' : ''; ?>">Fitness Stories</a>
    </div>
    <form class="gym-article-search" method="GET" action="articles.php">
        <?php if ($filter !== 'all'): ?><input type="hidden" name="type" value="<?php echo articleEscape($filter); ?>"><?php endif; ?>
        <label for="search-articles">Search articles</label>
        <div>
            <input id="search-articles" name="q" type="search" maxlength="80" placeholder="Search fitness tips or stories" value="<?php echo articleEscape($search); ?>">
            <button class="gym-content-button" type="submit">Search</button>
            <?php if ($search !== ''): ?><a class="gym-content-outline" href="articles.php<?php echo $filter !== 'all' ? '?type=' . articleEscape($filter) : ''; ?>">Clear</a><?php endif; ?>
        </div>
    </form>
    <?php if (!$articles): ?>
        <div class="gym-content-empty">
            <h2>No published content found</h2>
            <p>Try another category or check back after Admin publishes new articles.</p>
            <a class="gym-content-outline" href="articles.php">See All Articles</a>
        </div>
    <?php else: ?>
        <div class="gym-article-grid">
            <?php foreach ($articles as $article): ?>
                <?php $cover = articleCoverPath($article['cover_image']); ?>
                <article class="gym-article-card">
                    <a href="article.php?id=<?php echo (int) $article['article_id']; ?>" class="gym-article-cover-link" aria-label="Read <?php echo articleEscape($article['title']); ?>">
                        <img src="<?php echo articleEscape($cover ?? 'assets/article-placeholder.svg'); ?>" onerror="this.onerror=null;this.src='assets/article-placeholder.svg'" alt="<?php echo articleEscape($article['title']); ?> cover" loading="lazy">
                    </a>
                    <div class="gym-article-card-body">
                        <span class="gym-type-pill"><?php echo articleEscape(articleTypeLabel($article['article_type'])); ?></span>
                        <h2><a href="article.php?id=<?php echo (int) $article['article_id']; ?>"><?php echo articleEscape($article['title']); ?></a></h2>
                        <p><?php echo articleEscape($article['summary']); ?></p>
                        <div class="gym-article-card-footer">
                            <time><?php echo articleEscape(articleDate($article['published_at'])); ?></time>
                            <a href="article.php?id=<?php echo (int) $article['article_id']; ?>">Read More →</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<footer><h3>AF GYM</h3><p>Build Your Stronger Self.</p><p>&copy; <?php echo date('Y'); ?> AF Gym.</p></footer>
</body>
</html>
