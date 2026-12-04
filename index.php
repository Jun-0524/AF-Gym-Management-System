<?php
$websiteName = "AF Gym";
require_once __DIR__ . "/article_helpers.php";
// Display the live plan prices configured by Admin after Step 12 is installed.
// Before Step 12 SQL is imported, show the original plan cards as fallback.
$homePlans = [
    ['code'=>'basic', 'name'=>'Basic', 'price'=>'80.00', 'duration_days'=>30,
     'description'=>'Gym access, standard equipment and flexible training hours.'],
    ['code'=>'premium', 'name'=>'Premium', 'price'=>'150.00', 'duration_days'=>30,
     'description'=>'Full gym access, group fitness classes and trainer consultation.'],
    ['code'=>'vip', 'name'=>'VIP', 'price'=>'250.00', 'duration_days'=>30,
     'description'=>'Full gym access, priority booking and two complimentary personal training sessions per membership cycle (to be integrated with bookings).'],
];
try {
    require_once __DIR__ . '/db.php';
    $result = $conn->query("SELECT code, name, price, duration_days, description FROM membership_plans WHERE is_active = 1 ORDER BY FIELD(code, 'basic', 'premium', 'vip'), plan_id");
    $homePlans = $result->fetch_all(MYSQLI_ASSOC);
} catch (mysqli_sql_exception $ex) {
    // Keep the public homepage accessible during the SQL import step.
}
// Latest published content: never display drafts on the public homepage.
$latestArticles = [];
try {
    $latestResult = $conn->query(
        "SELECT article_id, article_type, title, summary, cover_image, published_at
         FROM gym_articles WHERE status = 'published'
         ORDER BY published_at DESC, article_id DESC LIMIT 3"
    );
    $latestArticles = $latestResult->fetch_all(MYSQLI_ASSOC);
} catch (mysqli_sql_exception $ex) {
    // Keep the homepage available before the Step 17 SQL migration is installed.
}
function homeEscape($text): string {
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title><?php echo $websiteName; ?> | Home</title>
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
        <a href="#home">Home</a>
        <a href="#membership">Membership</a>
        <a href="#trainers">Trainers</a>
        <a href="articles.php">Articles</a>
        <a href="login.php" class="login-btn">Login</a>
    </nav>
</header>

<section class="hero" id="home">
    <div class="hero-content">
        <p class="subtitle">WELCOME TO AF GYM</p>
        <h1>BUILD YOUR<br><span>STRONGER SELF</span></h1>
        <p>
            Start your fitness journey with professional
            trainers, flexible memberships and easy
            online booking.
        </p>

        <div class="hero-buttons">
            <a href="#membership" class="btn-primary">
                Explore Membership
            </a>
            <a href="#trainers" class="btn-outline">
                Meet Our Trainers
            </a>
        </div>
    </div>
</section>

<section class="section" id="membership">
    <div class="section-heading">
        <p class="subtitle">OUR PLANS</p>
        <h2>Membership Plans</h2>
        <p>Choose the 30-day gym membership that suits your goals.</p>
    </div>
    <div class="card-container">
        <?php foreach ($homePlans as $homePlan): ?>
            <div class="card<?php echo $homePlan['code'] === 'premium' ? ' featured' : ''; ?>">
                <?php if ($homePlan['code'] === 'premium'): ?>
                    <div class="popular">MOST POPULAR</div>
                <?php endif; ?>
                <h3><?php echo homeEscape($homePlan['name']); ?></h3>
                <p class="price">RM <?php echo homeEscape(number_format((float) $homePlan['price'], 2)); ?> <span>/ <?php echo (int) $homePlan['duration_days']; ?> days</span></p>
                <p><?php echo homeEscape($homePlan['description']); ?></p>
                <a href="register.php" class="btn-primary">Get Started</a>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="section dark-section" id="trainers">
    <div class="section-heading">
        <p class="subtitle">PROFESSIONAL COACHING</p>
        <h2>Meet Our Trainers</h2>
        <p>Find the right trainer for your fitness goals.</p>
    </div>

    <div class="card-container">
        <div class="card trainer-card">
            <div class="trainer-avatar">A</div>
            <h3>Alex Tan</h3>
            <p>Strength & Conditioning</p>
            <p>5 Years Experience</p>
            <a href="register.php" class="btn-primary">
                Book Trainer
            </a>
        </div>

        <div class="card trainer-card">
            <div class="trainer-avatar">S</div>
            <h3>Sarah Lee</h3>
            <p>Fitness & Mobility</p>
            <p>4 Years Experience</p>
            <a href="register.php" class="btn-primary">
                Book Trainer
            </a>
        </div>

        <div class="card trainer-card">
            <div class="trainer-avatar">D</div>
            <h3>Daniel Wong</h3>
            <p>Personal Training</p>
            <p>6 Years Experience</p>
            <a href="register.php" class="btn-primary">
                Book Trainer
            </a>
        </div>
    </div>
</section>

<section class="section gym-home-articles" id="articles">
    <div class="section-heading">
        <p class="subtitle">AF GYM JOURNAL</p>
        <h2>Articles &amp; Fitness Stories</h2>
        <p>Discover training tips and real community stories.</p>
    </div>

    <?php if (!$latestArticles): ?>
        <div class="gym-home-empty">
            <h3>Stories are coming soon</h3>
            <p>Our team is preparing articles and fitness inspiration for you.</p>
            <a href="articles.php" class="gym-content-button">Explore Articles</a>
        </div>
    <?php else: ?>
        <div class="gym-article-grid gym-home-article-grid">
            <?php foreach ($latestArticles as $article): ?>
                <?php $cover = articleCoverPath($article['cover_image']); ?>
                <article class="gym-article-card">
                    <a href="article.php?id=<?php echo (int) $article['article_id']; ?>" class="gym-article-cover-link">
                        <img src="<?php echo homeEscape($cover ?? 'assets/article-placeholder.svg'); ?>" onerror="this.onerror=null;this.src='assets/article-placeholder.svg'" alt="<?php echo homeEscape($article['title']); ?> cover" loading="lazy">
                    </a>
                    <div class="gym-article-card-body">
                        <span class="gym-type-pill"><?php echo homeEscape(articleTypeLabel($article['article_type'])); ?></span>
                        <h3><a href="article.php?id=<?php echo (int) $article['article_id']; ?>"><?php echo homeEscape($article['title']); ?></a></h3>
                        <p><?php echo homeEscape($article['summary']); ?></p>
                        <div class="gym-article-card-footer">
                            <span><?php echo homeEscape(articleDate($article['published_at'])); ?></span>
                            <a href="article.php?id=<?php echo (int) $article['article_id']; ?>">Read More →</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="gym-home-all-link"><a href="articles.php" class="gym-content-button">Browse All Articles</a></div>
    <?php endif; ?>
</section>

<footer>
    <h3>AF GYM</h3>
    <p>Build Your Stronger Self.</p>
    <p>&copy; <?php echo date("Y"); ?> AF Gym.</p>
</footer>

</body>
</html>

