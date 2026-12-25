<?php
/**
 * Grandview House — MySQL Connection (mysqli)
 * Default XAMPP credentials: host=localhost, user=root, password=""
 */

declare(strict_types=1);

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'hotel_booking';
$db_port = 3307;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die(
        '<div style="font-family:system-ui,sans-serif;max-width:600px;margin:60px auto;padding:24px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:8px;">'
        . '<h2 style="margin:0 0 8px;">Database not ready yet</h2>'
        . '<p style="margin:0 0 14px;">Click the button below to automatically create the <code>hotel_booking</code> database, all 4 tables, and dummy data (make sure MySQL is started in XAMPP).</p>'
        . '<a href="setup.php?auto=1" style="display:inline-block;padding:10px 16px;background:#1b4d45;color:#fff;text-decoration:none;border-radius:8px;font-weight:500;font-size:14px;margin-bottom:14px;">Create database automatically</a>'
        . '<p style="margin:0;font-size:12.5px;color:#7f1d1d;">Details: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
        . '</div>'
    );
}

/**
 * Safely escape output for HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency in USD.
 */
function money(float $amount): string
{
    return '$' . number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
}

/**
 * Generate a readable booking code like GVH-4821-XK.
 */
function generate_booking_code(): string
{
    $num = random_int(1100, 9999);
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $suffix = $chars[random_int(0, strlen($chars) - 1)] . $chars[random_int(0, strlen($chars) - 1)];
    return "GVH-{$num}-{$suffix}";
}
