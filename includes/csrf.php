<?php
/**
 * Jhang Elite Club — CSRF protection.
 *
 * One token per session, validated with hash_equals on POST.
 */

declare(strict_types=1);

/**
 * Return the session CSRF token, creating it if needed.
 *
 * @return string
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Return the hidden form field carrying the CSRF token.
 *
 * @return string
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Validate the submitted CSRF token.
 * Dies with a 403 page when the token is missing or invalid.
 *
 * @return void
 */
function csrf_check(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    $expected  = $_SESSION['csrf_token'] ?? '';

    if ($expected === '' || !hash_equals($expected, (string) $submitted)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<title>403 — Forbidden</title></head><body>'
            . '<h1>403 — Forbidden</h1>'
            . '<p>Security check failed. Please go back and try again.</p>'
            . '</body></html>';
        exit;
    }
}
