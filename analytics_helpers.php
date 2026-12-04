<?php
/** Dashboard reports query the real AF Gym database; amounts are virtual wallet credits. */
function gymAnalyticsData(mysqli $conn, string $nowLocal): array {
    $periodStart = (new DateTimeImmutable('first day of this month 00:00:00', new DateTimeZone('Asia/Kuala_Lumpur')))->modify('-5 months');
    $since = $periodStart->format('Y-m-d H:i:s');
    $months = [];
    for ($i = 0; $i < 6; $i++) {
        $date = $periodStart->modify('+' . $i . ' months');
        $months[$date->format('Y-m')] = ['label' => $date->format('M Y'), 'bookings' => 0, 'payments' => 0.0];
    }
    $stmt = $conn->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month_key, COUNT(*) AS total FROM trainer_bookings WHERE created_at >= ? GROUP BY DATE_FORMAT(created_at, '%Y-%m')");
    $stmt->bind_param('s', $since);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (isset($months[$row['month_key']])) $months[$row['month_key']]['bookings'] = (int) $row['total'];
    }
    $stmt->close();
    $stmt = $conn->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month_key, COALESCE(SUM(amount),0) AS total FROM wallet_transactions WHERE transaction_type = 'membership_payment' AND created_at >= ? GROUP BY DATE_FORMAT(created_at, '%Y-%m')");
    $stmt->bind_param('s', $since);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (isset($months[$row['month_key']])) $months[$row['month_key']]['payments'] = round((float)$row['total'], 2);
    }
    $stmt->close();
    $stmt = $conn->prepare("SELECT p.name, COUNT(*) AS total
      FROM member_memberships m JOIN membership_plans p ON p.plan_id = m.plan_id
      JOIN users u ON u.user_id = m.member_id
      WHERE m.status = 'valid' AND m.start_at <= ? AND m.end_at > ? AND u.status = 'active' AND u.role = 'member'
      GROUP BY p.plan_id, p.name ORDER BY p.plan_id");
    $stmt->bind_param('ss', $nowLocal, $nowLocal);
    $stmt->execute();
    $plans = ['Basic'=>0, 'Premium'=>0, 'VIP'=>0];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $plans[$row['name']] = (int)$row['total'];
    $stmt->close();
    return ['months' => array_values($months), 'plans' => $plans];
}
