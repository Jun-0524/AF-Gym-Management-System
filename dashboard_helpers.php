<?php
// Step 18: display helpers for the three role dashboards.
// Times are presented as Malaysia Time (MYT / UTC+8).
date_default_timezone_set('Asia/Kuala_Lumpur');

function dashboardEscape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dashboardNow(): DateTimeImmutable {
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
}

function dashboardDate($value, string $format = 'd M Y, h:i A'): string {
    if (!is_string($value) || $value === '') return '—';
    try {
        return (new DateTimeImmutable($value, new DateTimeZone('Asia/Kuala_Lumpur')))->format($format);
    } catch (Exception $ex) {
        return '—';
    }
}

function dashboardMoney($value): string {
    return number_format((float) $value, 2, '.', ',');
}

function dashboardBookingStatusLabel(string $status): string {
    return [
        'pending' => 'Pending Approval',
        'confirmed' => 'Confirmed',
        'declined' => 'Declined',
        'cancelled_member' => 'Cancelled by Member',
        'cancelled_trainer' => 'Cancelled by Trainer',
    ][$status] ?? 'Unknown';
}

function dashboardBookingStatusClass(string $status): string {
    return in_array($status, ['pending', 'confirmed', 'declined', 'cancelled_member', 'cancelled_trainer'], true)
        ? 'afdash-pill--' . $status : 'afdash-pill--neutral';
}

function dashboardPaymentLabel(string $method, string $status): string {
    if ($method === 'vip_free') return $status === 'restored' ? 'VIP free · restored' : 'VIP free';
    if ($method === 'wallet') return $status === 'refunded' ? 'Wallet · refunded' : 'Wallet paid';
    return 'Legacy · unpaid';
}
