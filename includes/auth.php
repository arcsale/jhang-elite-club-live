<?php
/**
 * Jhang Elite Club — Admin authentication.
 *
 * Sessions are started by includes/config.php. Login is locked out
 * after 5 failed attempts in 15 minutes for the same username/IP.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

/** Maximum failed attempts before lockout. */
define('ADMIN_MAX_LOGIN_ATTEMPTS', 5);

/** Lockout window in minutes. */
define('ADMIN_LOCKOUT_MINUTES', 15);

/**
 * Return the currently logged-in admin, or null.
 *
 * @return array|null
 */
function current_admin(): ?array
{
    if (empty($_SESSION['admin_id'])) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT id, name, username, email, role, is_active, must_change_password
         FROM admins WHERE id = ? AND is_active = 1'
    );
    $stmt->execute([(int) $_SESSION['admin_id']]);
    $admin = $stmt->fetch();

    return $admin ?: null;
}

/**
 * Check whether the logged-in admin is a super admin.
 *
 * @return bool
 */
function is_super_admin(): bool
{
    $admin = current_admin();

    return $admin !== null && $admin['role'] === 'super_admin';
}

/**
 * Attempt an admin login.
 *
 * On success: regenerates the session id, updates last_login and
 * returns the admin row. On failure (including lockout): records
 * the attempt and returns false.
 *
 * @param string $username Username.
 * @param string $password Plain-text password.
 * @return array|false Admin row on success, false on failure.
 */
function admin_login(string $username, string $password)
{
    $pdo = db();
    $ip  = $_SERVER['REMOTE_ADDR'] ?? null;

    // Lockout: 5 failed attempts in the last 15 minutes (same user + IP).
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE username = ? AND ip <=> ?
           AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)"
    );
    $stmt->execute([$username, $ip]);

    if ((int) $stmt->fetchColumn() >= ADMIN_MAX_LOGIN_ATTEMPTS) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT * FROM admins WHERE username = ? AND is_active = 1'
    );
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if ($admin === false || !password_verify($password, $admin['password_hash'])) {
        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (username, ip) VALUES (?, ?)'
        );
        $stmt->execute([$username, $ip]);

        return false;
    }

    session_regenerate_id(true);
    $_SESSION['admin_id']       = (int) $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_role']     = $admin['role'];

    $stmt = $pdo->prepare('UPDATE admins SET last_login = NOW() WHERE id = ?');
    $stmt->execute([(int) $admin['id']]);

    unset($admin['password_hash']);

    return $admin;
}

/**
 * Log the current admin out and destroy the session.
 *
 * @return void
 */
function admin_logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Require a logged-in admin; otherwise redirect to the login page.
 *
 * @return void
 */
function require_admin(): void
{
    if (current_admin() === null) {
        redirect('/admin/login.php');
    }
}

/**
 * Require a logged-in super admin; otherwise redirect.
 * Non-admins go to login; staff admins go to the dashboard.
 *
 * @return void
 */
function require_super_admin(): void
{
    $admin = current_admin();

    if ($admin === null) {
        redirect('/admin/login.php');
    }

    if ($admin['role'] !== 'super_admin') {
        redirect('/admin/dashboard.php');
    }
}
