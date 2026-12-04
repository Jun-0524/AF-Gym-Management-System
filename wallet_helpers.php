<?php
// Step 14: Demo wallet helpers. Membership payments use wallet credits, not real money.
date_default_timezone_set('Asia/Kuala_Lumpur');

function walletEscape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function walletCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function walletCheckCsrf(): void {
    $posted = $_POST['csrf_token'] ?? null;
    if (!is_string($posted) || !hash_equals(walletCsrfToken(), $posted)) {
        http_response_code(403);
        exit('Invalid request. Please refresh the page.');
    }
}

// Returns integer cents, never floating point, so decimal amounts are exact.
// Allowed: RM 10.00 to RM 1000.00, with max two decimal digits.
function walletTopupCents($value): ?int {
    if (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]{0,3})(?:\.[0-9]{1,2})?$/D', $value)) {
        return null;
    }
    [$ringgit, $sen] = array_pad(explode('.', $value, 2), 2, '');
    $cents = ((int) $ringgit * 100) + (int) str_pad($sen, 2, '0');
    return $cents >= 1000 && $cents <= 100000 ? $cents : null;
}

function walletDecimal(int $cents): string {
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function walletAmount($amount): string {
    return number_format((float) $amount, 2, '.', ',');
}

function walletDate(string $value): string {
    return (new DateTimeImmutable($value, new DateTimeZone('Asia/Kuala_Lumpur')))->format('d M Y, h:i A');
}

// Historical descriptions can contain the former UI label. Keep DB history unchanged.
function walletDisplayDescription($description): string {
    return str_ireplace('demo', 'virtual', (string) $description);
}

function walletTypeLabel(string $type): string {
    return [
        'top_up' => 'Top Up Wallet',
        'membership_payment' => 'Membership Payment',
        'booking_payment' => 'Trainer Booking Payment',
        'refund' => 'Refund',
    ][$type] ?? 'Transaction';
}

// Parse MySQL DECIMAL amounts to integer cents without floating-point rounding.
// Supports a non-negative value stored in DECIMAL(12,2).
function walletStoredCents($value): ?int {
    if (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
        return null;
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
}
