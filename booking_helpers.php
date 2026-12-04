<?php
// Shared helpers for Step 11: Member Booking System.
// All displayed session dates/times are in Malaysia Time (MYT, UTC+08:00).
date_default_timezone_set('Asia/Kuala_Lumpur');

function bookingEscape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function bookingNow(): DateTimeImmutable {
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
}

function bookingCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function bookingValidateCsrf(): void {
    $provided = $_POST['csrf_token'] ?? null;
    if (!is_string($provided) || !hash_equals(bookingCsrfToken(), $provided)) {
        http_response_code(403);
        exit('Invalid request. Refresh the page and try again.');
    }
}

function bookingPositiveId($value): ?int {
    $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $result === false || $result === null ? null : (int) $result;
}

function bookingStatusLabel(string $status): string {
    $labels = [
        'pending' => 'Pending Approval',
        'confirmed' => 'Confirmed',
        'declined' => 'Declined by Trainer',
        'cancelled_member' => 'Cancelled by Member',
        'cancelled_trainer' => 'Cancelled by Trainer',
    ];
    return $labels[$status] ?? 'Unknown';
}

function bookingStatusClass(string $status): string {
    return in_array($status, ['pending', 'confirmed', 'declined', 'cancelled_member', 'cancelled_trainer'], true)
        ? 'booking-status-' . $status : 'booking-status-other';
}


/** Is this newly-published slot still in its exclusive VIP early-access window? */
function bookingVipEarlyAccessActive(array $slot, string $nowSql): bool {
    $release = $slot['priority_release_at'] ?? null;
    return is_string($release) && $release !== '' && $release > $nowSql;
}

/** Priority is tied to the membership cycle covering the full session. */
function bookingMembershipHasPriority(?array $membership): bool {
    return $membership !== null && (int) ($membership['priority_booking'] ?? 0) === 1;
}
