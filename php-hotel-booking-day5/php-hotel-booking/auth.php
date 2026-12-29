<?php
/**
 * Grandview House — Session Authentication & CSRF Helpers
 * Include this file at the top of every protected page (after db.php).
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Returns true if an admin user is currently signed in.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['admin_id']) && (int) $_SESSION['admin_id'] > 0;
}

/**
 * Returns the currently signed-in admin summary array (or null).
 */
function current_admin(): ?array
{
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id'       => (int) $_SESSION['admin_id'],
        'username' => (string) ($_SESSION['admin_username'] ?? ''),
        'name'     => (string) ($_SESSION['admin_name'] ?? 'Admin'),
        'role'     => (string) ($_SESSION['admin_role'] ?? ''),
    ];
}

/**
 * Generate or return the per-session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify a submitted CSRF token using constant-time comparison.
 */
function verify_csrf_token(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

/**
 * Allow only safe relative local redirects (prevents open redirects).
 */
function safe_redirect_target(string $target, string $default = 'index.php'): string
{
    $target = trim($target);
    if ($target === '') {
        return $default;
    }
    // Reject absolute URLs, protocol-relative URLs, backslashes, or control chars
    if (
        str_contains($target, '://') ||
        str_starts_with($target, '//') ||
        str_contains($target, '\\') ||
        preg_match('/[\r\n]/', $target)
    ) {
        return $default;
    }
    $pathOnly = strtok($target, '?');
    if ($pathOnly === false || !preg_match('/^[a-zA-Z0-9_-]+\.php$/', ltrim($pathOnly, '/'))) {
        return $default;
    }
    return ltrim($target, '/');
}

/**
 * Protect any page that requires an authenticated admin session.
 * AJAX requests (?ajax=1) receive a 401 JSON response; normal requests redirect to login.php.
 */
function require_login(): void
{
    if (is_logged_in()) {
        return;
    }

    if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
        http_response_code(401);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'error'    => 'Please sign in to continue.',
            'redirect' => 'login.php',
        ]);
        exit;
    }

    $currentScript = basename((string) ($_SERVER['PHP_SELF'] ?? 'index.php'));
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $next = $query !== '' ? ($currentScript . '?' . $query) : $currentScript;
    $safeNext = safe_redirect_target($next, 'index.php');

    header('Location: login.php?next=' . urlencode($safeNext));
    exit;
}

/**
 * Renders the signed-in admin badge and CSRF-protected POST logout form for the topbar.
 */
function render_user_nav(): string
{
    $admin = current_admin();
    if (!$admin) {
        return '<a href="login.php" class="btn btn-primary btn-sm">Sign in</a>';
    }
    $name = htmlspecialchars($admin['name'], ENT_QUOTES, 'UTF-8');
    $token = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
    return '<div class="user-nav">'
         . '<span class="user-name" title="Signed in admin">' . $name . '</span>'
         . '<form method="POST" action="logout.php" style="margin:0;">'
         . '<input type="hidden" name="csrf_token" value="' . $token . '" />'
         . '<button type="submit" class="btn btn-secondary btn-sm">Logout</button>'
         . '</form>'
         . '</div>';
}

/**
 * Check whether the admins table has the username and password_hash columns.
 */
function admins_auth_columns_exist(mysqli $conn): bool
{
    $res = $conn->query(
        "SELECT COUNT(*) AS cnt
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'admins'
           AND COLUMN_NAME IN ('username', 'password_hash')"
    );
    $row = $res->fetch_assoc();
    return (int) ($row['cnt'] ?? 0) === 2;
}

/**
 * Check whether at least one admin already has a password hash configured.
 */
function has_configured_admin(mysqli $conn): bool
{
    if (!admins_auth_columns_exist($conn)) {
        return false;
    }
    $res = $conn->query(
        "SELECT COUNT(*) AS cnt
         FROM admins
         WHERE username IS NOT NULL AND username <> ''
           AND password_hash IS NOT NULL AND password_hash <> ''"
    );
    $row = $res->fetch_assoc();
    return (int) ($row['cnt'] ?? 0) > 0;
}
