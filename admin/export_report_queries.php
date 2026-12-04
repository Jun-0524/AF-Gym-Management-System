<?php
/** Named, read-only export queries based on database/install_fresh.sql. */
function gymReportDefinitions(): array
{
    return [
        'members' => [
            'name' => 'Member Records',
            'note' => 'All member accounts; no passwords or password hashes. Wallet amounts are virtual credits.',
            'columns' => [
                ['key'=>'member_id','label'=>'Member ID','type'=>'int','width'=>12],
                ['key'=>'full_name','label'=>'Full Name','width'=>25],
                ['key'=>'email','label'=>'Email','width'=>32],
                ['key'=>'phone','label'=>'Phone','width'=>18],
                ['key'=>'status','label'=>'Account Status','width'=>18],
                ['key'=>'created_at','label'=>'Registered (MYT)','width'=>23],
                ['key'=>'wallet_balance','label'=>'Wallet Balance (RM)','type'=>'money','width'=>24],
            ],
            'sql' => "SELECT u.user_id AS member_id, u.full_name, u.email, u.phone, u.status,
                             u.created_at, COALESCE(w.balance, 0.00) AS wallet_balance
                      FROM users u LEFT JOIN member_wallets w ON w.member_id = u.user_id
                      WHERE u.role = 'member' ORDER BY u.user_id",
        ],
        'trainers' => [
            'name' => 'Trainer Records',
            'note' => 'Trainer accounts and professional profiles; no passwords, secrets, or profile photographs.',
            'columns' => [
                ['key'=>'trainer_id','label'=>'Trainer ID','type'=>'int','width'=>12],
                ['key'=>'full_name','label'=>'Full Name','width'=>25],
                ['key'=>'email','label'=>'Email','width'=>32],
                ['key'=>'phone','label'=>'Phone','width'=>18],
                ['key'=>'status','label'=>'Account Status','width'=>18],
                ['key'=>'specialization','label'=>'Specialization','width'=>31],
                ['key'=>'experience_years','label'=>'Experience (Years)','type'=>'int','width'=>21],
                ['key'=>'certifications','label'=>'Certifications','width'=>37],
                ['key'=>'session_price','label'=>'Session Price (RM)','type'=>'money','width'=>23],
            ],
            'sql' => "SELECT u.user_id AS trainer_id, u.full_name, u.email, u.phone, u.status,
                             tp.specialization, tp.experience_years, tp.certifications, tp.session_price
                      FROM users u LEFT JOIN trainer_profiles tp ON tp.trainer_id = u.user_id
                      WHERE u.role = 'trainer' ORDER BY u.user_id",
        ],
        'memberships' => [
            'name' => 'Membership Records',
            'note' => 'All membership cycles, including scheduled, replaced and expired. Prices reflect the purchase-time snapshot.',
            'columns' => [
                ['key'=>'membership_id','label'=>'Membership ID','type'=>'int','width'=>17],
                ['key'=>'member_name','label'=>'Member','width'=>25],
                ['key'=>'member_email','label'=>'Email','width'=>31],
                ['key'=>'plan_name','label'=>'Plan','width'=>16],
                ['key'=>'start_at','label'=>'Start (MYT)','width'=>22],
                ['key'=>'end_at','label'=>'Expiry (MYT)','width'=>22],
                ['key'=>'period_state','label'=>'Period State','width'=>17],
                ['key'=>'list_price_snapshot','label'=>'Price Paid (RM)','type'=>'money','width'=>20],
                ['key'=>'source','label'=>'Activation Method','width'=>22],
                ['key'=>'free_sessions_total','label'=>'VIP Free Total','type'=>'int','width'=>18],
                ['key'=>'free_sessions_used','label'=>'VIP Free Used','type'=>'int','width'=>17],
            ],
            'sql' => "SELECT m.membership_id, u.full_name AS member_name, u.email AS member_email,
                             p.name AS plan_name, m.start_at, m.end_at,
                             CASE WHEN m.status = 'replaced' THEN 'Replaced'
                                  WHEN m.start_at > NOW() THEN 'Scheduled'
                                  WHEN m.end_at <= NOW() THEN 'Expired'
                                  ELSE 'Active' END AS period_state,
                             m.list_price_snapshot, m.source, m.free_sessions_total, m.free_sessions_used
                      FROM member_memberships m
                      JOIN users u ON u.user_id = m.member_id
                      JOIN membership_plans p ON p.plan_id = m.plan_id
                      ORDER BY m.membership_id DESC",
        ],
        'bookings' => [
            'name' => 'Booking Records',
            'note' => 'All booking statuses and payment information; refunded sessions remain visible in history.',
            'columns' => [
                ['key'=>'booking_id','label'=>'Booking ID','type'=>'int','width'=>15],
                ['key'=>'member_name','label'=>'Member','width'=>25],
                ['key'=>'trainer_name','label'=>'Trainer','width'=>25],
                ['key'=>'start_time','label'=>'Start (MYT)','width'=>22],
                ['key'=>'end_time','label'=>'End (MYT)','width'=>22],
                ['key'=>'status','label'=>'Booking Status','width'=>22],
                ['key'=>'session_price','label'=>'Listed Price (RM)','type'=>'money','width'=>21],
                ['key'=>'payment_method','label'=>'Payment Method','width'=>21],
                ['key'=>'payment_status','label'=>'Payment Status','width'=>20],
                ['key'=>'amount_paid','label'=>'Amount Paid (RM)','type'=>'money','width'=>21],
                ['key'=>'priority_booking','label'=>'VIP Priority','type'=>'int','width'=>16],
                ['key'=>'created_at','label'=>'Created (MYT)','width'=>22],
            ],
            'sql' => "SELECT b.booking_id, u.full_name AS member_name, t.full_name AS trainer_name,
                             b.start_time, b.end_time, b.status, b.session_price, b.payment_method,
                             b.payment_status, b.amount_paid, b.priority_booking, b.created_at
                      FROM trainer_bookings b
                      JOIN users u ON u.user_id = b.member_id
                      JOIN users t ON t.user_id = b.trainer_id
                      ORDER BY b.booking_id DESC",
        ],
        'transactions' => [
            'name' => 'Wallet Transactions',
            'note' => 'Virtual-credit transactions only. These amounts are not payments through a real banking gateway.',
            'columns' => [
                ['key'=>'transaction_id','label'=>'Transaction ID','type'=>'int','width'=>19],
                ['key'=>'member_name','label'=>'Member','width'=>25],
                ['key'=>'member_email','label'=>'Email','width'=>31],
                ['key'=>'transaction_type','label'=>'Transaction Type','width'=>24],
                ['key'=>'amount','label'=>'Amount (RM)','type'=>'money','width'=>19],
                ['key'=>'balance_after','label'=>'Balance After (RM)','type'=>'money','width'=>22],
                ['key'=>'description','label'=>'Description','width'=>40],
                ['key'=>'created_at','label'=>'Date (MYT)','width'=>23],
            ],
            'sql' => "SELECT x.transaction_id, u.full_name AS member_name, u.email AS member_email,
                             x.transaction_type, x.amount, x.balance_after, x.description, x.created_at
                      FROM wallet_transactions x
                      JOIN member_wallets w ON w.wallet_id = x.wallet_id
                      JOIN users u ON u.user_id = w.member_id
                      ORDER BY x.transaction_id DESC",
        ],
        'analytics' => [
            'name' => 'Analytics Report',
            'note' => 'Latest 6 months: all booking requests including cancellations and virtual membership payments. Current active plan counts.',
            'columns' => [
                ['key'=>'month','label'=>'Month','width'=>18],
                ['key'=>'bookings','label'=>'Booking Requests','type'=>'int','width'=>23],
                ['key'=>'payments','label'=>'Membership Payments (RM)','type'=>'money','width'=>32],
                ['key'=>'plan','label'=>'Active Plan','width'=>20],
                ['key'=>'active_members','label'=>'Active Members','type'=>'int','width'=>22],
            ],
            'sql' => null,
        ],
    ];
}

/** Stream rows instead of loading all member/booking records into PHP memory. */
function gymReportSqlRows(mysqli $conn, string $sql): Generator
{
    $result = $conn->query($sql, MYSQLI_USE_RESULT);
    try {
        while ($row = $result->fetch_assoc()) {
            yield $row;
        }
    } finally {
        $result->free();
    }
}

function gymReportAnalyticsRows(mysqli $conn): array
{
    require_once __DIR__ . '/../analytics_helpers.php';
    $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d H:i:s');
    $analytics = gymAnalyticsData($conn, $now);
    $plans = array_keys($analytics['plans']);
    $rows = [];
    foreach ($analytics['months'] as $i => $month) {
        $plan = $plans[$i] ?? '';
        $rows[] = [
            'month' => $month['label'],
            'bookings' => $month['bookings'],
            'payments' => $month['payments'],
            'plan' => $plan,
            'active_members' => ($plan !== '') ? $analytics['plans'][$plan] : null,
        ];
    }
    return $rows;
}
