<?php
/**
 * AF Gym shared request/session security (Step 20).
 * Keep the cookie path at / to preserve existing local XAMPP sessions.
 */
function gymSecurityHeaders(): void {
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // Account pages contain sensitive booking/wallet information.
    header('Cache-Control: no-store, private');
}

function gymStartSession(): void {
    gymSecurityHeaders();
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (!headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

function gymEndSession(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) gymStartSession();
    $_SESSION = [];
    if (ini_get('session.use_cookies') && !headers_sent()) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

function gymCsrfToken(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) gymStartSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function gymCsrfValid($token): bool {
    return is_string($token) && hash_equals(gymCsrfToken(), $token);
}

function gymPostString(string $key): ?string {
    $value = $_POST[$key] ?? null;
    return is_string($value) ? $value : null;
}

/** Basic *session-scoped* throttling; production deployments also need server-level rate limits. */
function gymLoginLimited(): bool {
    return (int) ($_SESSION['gym_login_blocked_until'] ?? 0) > time();
}
function gymLoginFailed(): void {
    $now = time();
    $started = (int) ($_SESSION['gym_login_started_at'] ?? 0);
    if (!$started || $now - $started > 900) {
        $_SESSION['gym_login_started_at'] = $now;
        $_SESSION['gym_login_attempts'] = 0;
    }
    $_SESSION['gym_login_attempts'] = (int) ($_SESSION['gym_login_attempts'] ?? 0) + 1;
    if ($_SESSION['gym_login_attempts'] >= 6) {
        $_SESSION['gym_login_blocked_until'] = $now + 300;
    }
}
