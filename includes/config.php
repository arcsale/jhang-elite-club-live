<?php
/**
 * Jhang Elite Club — Site configuration.
 *
 * EDIT the database credentials below after importing install.sql.
 * Nothing in this file may output anything before the opening tag.
 */

declare(strict_types=1);

// -----------------------------------------------------------------
// Errors — never show PHP errors to visitors; log them instead, so
// no member data ever leaks through an error message on screen.
// -----------------------------------------------------------------
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// -----------------------------------------------------------------
// Database — environment first (Railway / production), constants
// as fallback (cPanel shared hosting).
//
// Railway MySQL provides MYSQLHOST, MYSQLPORT, MYSQLDATABASE,
// MYSQLUSER and MYSQLPASSWORD. DATABASE_URL (mysql://user:pass@
// host:port/db) is also honoured and wins when set. When no
// environment is present the values below are used; fill them in
// after creating the database in cPanel > MySQL Databases.
// -----------------------------------------------------------------
$dbHost = 'localhost';
$dbPort = 3306;
$dbName = 'jhangeliteclub';
$dbUser = '';
$dbPass = '';

$dbUrl = getenv('DATABASE_URL');

if ($dbUrl !== false && $dbUrl !== '') {
    $parts = parse_url($dbUrl);

    if (is_array($parts)) {
        $dbHost = $parts['host'] ?? $dbHost;
        $dbPort = isset($parts['port']) ? (int) $parts['port'] : $dbPort;
        $dbName = isset($parts['path']) ? ltrim($parts['path'], '/') : $dbName;
        $dbUser = $parts['user'] ?? $dbUser;
        $dbPass = $parts['pass'] ?? $dbPass;
    }
} else {
    $env = static function (string $name, $fallback) {
        $v = getenv($name);

        return ($v === false || $v === '') ? $fallback : $v;
    };

    $dbHost = (string) $env('MYSQLHOST', $dbHost);
    $dbPort = (int) $env('MYSQLPORT', $dbPort);
    $dbName = (string) $env('MYSQLDATABASE', $dbName);
    $dbUser = (string) $env('MYSQLUSER', $dbUser);
    $dbPass = (string) $env('MYSQLPASSWORD', $dbPass);
}

define('DB_HOST', $dbHost);
define('DB_PORT', $dbPort);
define('DB_NAME', $dbName);
define('DB_USER', $dbUser);
define('DB_PASS', $dbPass);

// -----------------------------------------------------------------
// Site
// -----------------------------------------------------------------
$siteUrl = getenv('SITE_URL');

if (($siteUrl === false || $siteUrl === '') && getenv('RAILWAY_PUBLIC_DOMAIN') !== false && getenv('RAILWAY_PUBLIC_DOMAIN') !== '') {
    $siteUrl = 'https://' . getenv('RAILWAY_PUBLIC_DOMAIN');
}

if ($siteUrl === false || $siteUrl === '') {
    $siteUrl = 'https://jhangeliteclub.com';
}

define('SITE_URL', rtrim((string) $siteUrl, '/'));
define('TIMEZONE', 'Asia/Karachi');

date_default_timezone_set(TIMEZONE);

// Absolute filesystem path to the repo root (private files live
// here: includes/, vendor/, install.sql). This root is OUTSIDE the
// web root on shared hosting, so the browser can never reach it.
define('BASE_PATH', __DIR__ . '/..');

// Absolute filesystem path to the web root (public_html). Only
// files under this folder are served to visitors.
define('PUBLIC_PATH', BASE_PATH . '/public_html');

// Uploads live under the web root so they are web-reachable by
// relative path (e.g. uploads/members/abc123.jpg).
define('UPLOAD_DIR', PUBLIC_PATH . '/uploads');
define('UPLOAD_URL', '/uploads');

// -----------------------------------------------------------------
// Sessions — HttpOnly always; Secure only when served over HTTPS;
// SameSite=Lax so top-level navigation keeps the session.
// -----------------------------------------------------------------
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => '',
    'secure'   => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
