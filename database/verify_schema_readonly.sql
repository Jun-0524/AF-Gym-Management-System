-- AF Gym FINAL | Read-only structure verification in phpMyAdmin.
-- Select af_gymmanagement_v2_db before running. Does not change data.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'users', 'trainer_profiles', 'trainer_availability', 'trainer_bookings',
    'membership_plans', 'member_memberships', 'member_wallets',
    'wallet_transactions', 'gym_articles', 'user_notifications'
  )
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
AND (
    (TABLE_NAME = 'users' AND COLUMN_NAME IN ('role', 'admin_level', 'status'))
 OR (TABLE_NAME = 'trainer_bookings' AND COLUMN_NAME IN
     ('priority_booking', 'payment_method', 'payment_status', 'vip_membership_id'))
 OR (TABLE_NAME = 'trainer_availability' AND COLUMN_NAME = 'priority_release_at')
 OR (TABLE_NAME = 'member_memberships' AND COLUMN_NAME IN
     ('free_sessions_total', 'free_sessions_used', 'wallet_transaction_id'))
)
ORDER BY TABLE_NAME, COLUMN_NAME;

-- Verify 7 intended test accounts (without exposing password hashes).
SELECT `user_id`, `full_name`, `email`, `role`, `admin_level`, `status`
FROM `users`
ORDER BY `user_id` ASC;

-- Verify each trainer has a starter profile.
SELECT u.email, p.specialization, p.session_price
FROM `users` u
LEFT JOIN `trainer_profiles` p ON p.trainer_id = u.user_id
WHERE u.role = 'trainer' ORDER BY u.user_id;
