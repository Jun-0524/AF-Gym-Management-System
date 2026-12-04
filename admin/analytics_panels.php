<?php
// Included only from an authenticated admin page.
require_once __DIR__ . '/../analytics_helpers.php';
try { $analytics = gymAnalyticsData($conn, $nowSql); }
catch (Throwable $ex) { $analytics = null; error_log('AF Gym analytics error: ' . $ex->getMessage()); }
?>
<section class="af-analytics-section" aria-labelledby="gym-analytics-title">
<div class="afdash-section-header"><h2 id="gym-analytics-title">Gym Analytics</h2><small>Latest 6 months · Malaysia time</small></div>
<?php if ($analytics === null): ?>
<div class="error-message">Analytics cannot be loaded. Check your MySQL connection.</div>
<?php else:
$months = $analytics['months'];
$plans = $analytics['plans'];
$maxBookings = max(1, ...array_column($months, 'bookings'));
$maxPayments = max(1, ...array_column($months, 'payments'));
$maxPlans = max(1, ...array_values($plans));
?>
<div class="af-analytics-grid">
  <section class="af-analytics-card" aria-label="Monthly booking requests">
    <h3>Monthly Bookings</h3><p>Total booking requests by creation month, including later cancellations.</p>
    <div class="af-analytics-bars" role="img" aria-label="Monthly booking counts">
    <?php foreach ($months as $month): ?>
      <div class="af-analytics-bar-group"><strong><?= (int) $month['bookings'] ?></strong><div class="af-analytics-bar-track"><div class="af-analytics-bar" style="height:<?= round(100 * $month['bookings']/$maxBookings,1) ?>%"></div></div><span><?= htmlspecialchars(substr($month['label'],0,3),ENT_QUOTES,'UTF-8') ?></span></div>
    <?php endforeach; ?>
    </div>
  </section>
  <section class="af-analytics-card" aria-label="Membership plan distribution">
    <h3>Active Memberships</h3><p>Number of currently valid memberships by plan.</p>
    <?php foreach ($plans as $name=>$count): ?>
    <div class="af-plan-row"><div><strong><?= htmlspecialchars($name,ENT_QUOTES,'UTF-8') ?></strong><span><?= (int)$count ?> members</span></div><div class="af-plan-track"><div class="af-plan-fill" style="width:<?= round(100*$count/$maxPlans,1) ?>%"></div></div></div>
    <?php endforeach; ?>
  </section>
  <section class="af-analytics-card af-analytics-wide" aria-label="Monthly membership wallet payments">
    <h3>Membership Payments</h3><p>Monthly virtual wallet transactions.</p>
    <div class="af-analytics-bars" role="img" aria-label="Monthly virtual membership payment totals">
    <?php foreach ($months as $month): ?>
      <div class="af-analytics-bar-group"><strong>RM <?= number_format((float)$month['payments'], 0) ?></strong><div class="af-analytics-bar-track"><div class="af-analytics-bar af-analytics-bar-light" style="height:<?= round(100*$month['payments']/$maxPayments,1) ?>%"></div></div><span><?= htmlspecialchars(substr($month['label'],0,3),ENT_QUOTES,'UTF-8') ?></span></div>
    <?php endforeach; ?>
    </div>
  </section>
</div>
<?php endif; ?>
</section>
