<?php
// Shared helpers for Step 12 — Membership Management.
// All membership dates are MYT DATETIME values, not UTC timestamps.
// Step 14: new membership actions debit the wallet atomically; legacy Step 12 rows remain.
date_default_timezone_set('Asia/Kuala_Lumpur');

function membershipEscape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function membershipNow(): DateTimeImmutable {
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
}
function membershipCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function membershipValidateCsrf(): void {
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || !hash_equals(membershipCsrfToken(), $token)) {
        http_response_code(403);
        exit('Invalid request. Please refresh the page.');
    }
}
function membershipStatus(array $membership, DateTimeImmutable $now): string {
    if ($membership['status'] === 'replaced') {
        return 'Replaced';
    }
    $nowSql = $now->format('Y-m-d H:i:s');
    if ($membership['start_at'] > $nowSql) {
        return 'Scheduled';
    }
    if ($membership['end_at'] <= $nowSql) {
        return 'Expired';
    }
    return 'Active';
}
function membershipDate(string $value): string {
    return (new DateTimeImmutable($value, new DateTimeZone('Asia/Kuala_Lumpur')))->format('d M Y, H:i');
}

// Single-use key: a successful membership request cannot charge twice on refresh/retry.
function membershipPaymentKey(): string {
    if (empty($_SESSION['membership_payment_key'])) {
        $_SESSION['membership_payment_key'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['membership_payment_key'];
}
