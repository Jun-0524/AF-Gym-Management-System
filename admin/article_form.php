<?php
require_once '../auth.php';
requireRole('admin');
require_once '../article_helpers.php';
$conn->query("SET time_zone = '+08:00'");
articleCsrfToken();

$id = null;
if (isset($_GET['id'])) {
    $id = articlePositiveId($_GET['id']);
    if ($id === null) {
        http_response_code(400);
        exit('Invalid article ID.');
    }
}
$editing = $id !== null;
$article = [
    'article_type' => 'article', 'title' => '', 'summary' => '',
    'body' => '', 'status' => 'draft', 'cover_image' => null,
    'published_at' => null
];
$error = '';
if ($editing) {
    try {
        $stmt = $conn->prepare('SELECT article_type, title, summary, body, status, cover_image, published_at FROM gym_articles WHERE article_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$existing) {
            http_response_code(404);
            exit('Article not found.');
        }
        $article = $existing;
    } catch (mysqli_sql_exception $ex) {
        $error = 'Unable to load the article. Import Step 17 SQL first.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    articleVerifyCsrf();
    $article['article_type'] = articleTextInput('article_type');
    $article['title'] = articleTextInput('title');
    $article['summary'] = articleTextInput('summary');
    $article['body'] = articleTextInput('body');
    $article['status'] = articleTextInput('status');
    $removeImage = ($_POST['remove_image'] ?? '') === '1';

    if (!in_array($article['article_type'], ['article', 'story'], true)) {
        $error = 'Choose a valid content type.';
    } elseif (articleLength($article['title']) < 5 || articleLength($article['title']) > 160) {
        $error = 'Title must contain 5 to 160 characters.';
    } elseif (articleLength($article['summary']) < 10 || articleLength($article['summary']) > 320) {
        $error = 'Summary must contain 10 to 320 characters.';
    } elseif (articleLength($article['body']) < 30 || articleLength($article['body']) > 20000) {
        $error = 'Article content must contain 30 to 20,000 characters.';
    } elseif (!in_array($article['status'], ['draft', 'published'], true)) {
        $error = 'Choose Draft or Published.';
    } else {
        $newImage = null;
        try {
            $newImage = articleHandleCoverUpload($_FILES['cover_image'] ?? null);
            $oldImage = $article['cover_image'];
            $cover = $newImage ?? ($removeImage ? null : $oldImage);
            $publishTime = $article['status'] === 'published'
                ? ($article['published_at'] ?: date('Y-m-d H:i:s')) : null;
            $type = $article['article_type'];
            $title = $article['title'];
            $summary = $article['summary'];
            $body = $article['body'];
            $status = $article['status'];

            if ($editing) {
                $stmt = $conn->prepare(
                    'UPDATE gym_articles SET article_type = ?, title = ?, summary = ?, body = ?, cover_image = ?,
                     status = ?, published_at = ? WHERE article_id = ?'
                );
                $stmt->bind_param('sssssssi', $type, $title, $summary, $body, $cover, $status, $publishTime, $id);
            } else {
                $authorId = (int) $_SESSION['user_id'];
                $stmt = $conn->prepare(
                    'INSERT INTO gym_articles (author_id, article_type, title, summary, body, cover_image, status, published_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('isssssss', $authorId, $type, $title, $summary, $body, $cover, $status, $publishTime);
            }
            $stmt->execute();
            $stmt->close();
            // Remove the replaced image only after the database write succeeds.
            if ($editing && $oldImage !== $cover) articleDeleteCover($oldImage);
            header('Location: articles.php?message=' . ($editing ? 'updated' : 'created'));
            exit();
        } catch (RuntimeException $ex) {
            if ($newImage) articleDeleteCover($newImage);
            $error = $ex->getMessage();
        } catch (mysqli_sql_exception $ex) {
            if ($newImage) articleDeleteCover($newImage);
            $error = 'Unable to save article. Import Step 17 SQL first or check database availability.';
        }
    }
}
$coverPath = articleCoverPath($article['cover_image']);
$missingCover = !empty($article['cover_image']) && $coverPath === null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $editing ? 'Edit' : 'Create'; ?> Article | AF Gym</title>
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
        <a href="articles.php">Manage Articles</a>
        <a href="support_messages.php">Support Messages</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main class="gym-content-page gym-content-editor-page">
    <div class="gym-content-heading">
        <p class="subtitle">ADMIN CONTENT STUDIO</p>
        <h1><?php echo $editing ? 'Edit Article / Story' : 'Create Article / Story'; ?></h1>
        <p>Write useful fitness content and choose when members can see it. Stories must have the member's permission.</p>
    </div>
    <?php if ($error): ?><div class="error-message" role="alert"><?php echo articleEscape($error); ?></div><?php endif; ?>
    <?php if ($missingCover): ?><div class="gym-image-warning" role="status">The original cover photo is missing from uploads/articles. Upload a replacement to restore it, or keep the automatic placeholder.</div><?php endif; ?>
    <form method="POST" action="article_form.php<?php echo $editing ? '?id=' . (int) $id : ''; ?>" enctype="multipart/form-data" class="gym-content-editor">
        <input type="hidden" name="csrf_token" value="<?php echo articleEscape(articleCsrfToken()); ?>">
        <div class="gym-content-form-row">
            <div class="gym-content-field">
                <label for="article-type">Content Type</label>
                <select id="article-type" name="article_type" required>
                    <option value="article" <?php echo $article['article_type'] === 'article' ? 'selected' : ''; ?>>Fitness Article</option>
                    <option value="story" <?php echo $article['article_type'] === 'story' ? 'selected' : ''; ?>>Fitness Story</option>
                </select>
            </div>
            <div class="gym-content-field">
                <label for="article-status">Visibility</label>
                <select id="article-status" name="status" required>
                    <option value="draft" <?php echo $article['status'] === 'draft' ? 'selected' : ''; ?>>Draft — Admin only</option>
                    <option value="published" <?php echo $article['status'] === 'published' ? 'selected' : ''; ?>>Published — Public</option>
                </select>
            </div>
        </div>
        <div class="gym-content-field">
            <label for="article-title">Title</label>
            <input id="article-title" name="title" maxlength="160" minlength="5" value="<?php echo articleEscape($article['title']); ?>" placeholder="e.g. Five beginner-friendly gym habits" required>
        </div>
        <div class="gym-content-field">
            <label for="article-summary">Short Summary</label>
            <textarea id="article-summary" name="summary" maxlength="320" minlength="10" rows="3" required placeholder="A short introduction shown on article cards."><?php echo articleEscape($article['summary']); ?></textarea>
        </div>
        <div class="gym-content-field">
            <label for="article-body">Content (plain text)</label>
            <textarea id="article-body" name="body" maxlength="20000" minlength="30" rows="14" required placeholder="Write paragraphs here. Line breaks are preserved when reading the article."><?php echo articleEscape($article['body']); ?></textarea>
            <small>Plain text only. HTML entered here is shown as text for safety.</small>
        </div>
        <div class="gym-content-field">
            <label for="article-cover">Cover Image (optional)</label>
            <?php if ($coverPath): ?>
                <img class="gym-editor-preview" src="../<?php echo articleEscape($coverPath); ?>" alt="Current cover image">
                <label class="gym-editor-check"><input type="checkbox" name="remove_image" value="1"> Remove existing image</label>
            <?php endif; ?>
            <input id="article-cover" name="cover_image" type="file" accept="image/jpeg,image/png,image/webp">
            <small>JPG, PNG or WebP; maximum 2 MB. Uploading a new image replaces the current one.</small>
        </div>
        <div class="gym-editor-actions">
            <button class="gym-content-button" type="submit"><?php echo $editing ? 'Save Changes' : 'Create Content'; ?></button>
            <a href="articles.php" class="gym-content-outline">Cancel</a>
        </div>
    </form>
</main>
</body>
</html>
