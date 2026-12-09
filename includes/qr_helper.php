<?php
/**
 * Jhang Elite Club — QR code + card helpers.
 *
 * Small helpers used by the verification page and the card printing
 * pages. Kept here (rather than in includes/functions.php, which is
 * foundation-owned) so the card phase stays self-contained.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

/**
 * Build the public verification URL for a member.
 *
 * @param array $member Member row (membership_id, verify_token).
 * @return string
 */
function verify_url(array $member): string
{
    return SITE_URL . '/verify.php?id=' . urlencode((string) $member['membership_id'])
        . '&t=' . (string) $member['verify_token'];
}

/**
 * Generate a QR code PNG for $text and return it as a data URI.
 *
 * The PNG is written to a temporary file, read back, base64-encoded
 * and the temp file is deleted, so nothing is left on disk.
 *
 * @param string $text Text (URL) to encode in the QR code.
 * @return string Data URI, e.g. "data:image/png;base64,...".
 */
function qr_data_uri(string $text): string
{
    require_once BASE_PATH . '/vendor/phpqrcode/qrlib.php';

    $tmpFile = tempnam(sys_get_temp_dir(), 'jec_qr_');

    if ($tmpFile === false) {
        throw new RuntimeException('Could not create a temporary file for the QR code.');
    }

    try {
        QRcode::png($text, $tmpFile, QR_ECLEVEL_M, 6, 2);

        $png = file_get_contents($tmpFile);

        if ($png === false || $png === '') {
            throw new RuntimeException('QR code generation produced no output.');
        }

        return 'data:image/png;base64,' . base64_encode($png);
    } finally {
        if (is_file($tmpFile)) {
            unlink($tmpFile);
        }
    }
}

/**
 * Web URL of a member photo, with a safe fallback.
 *
 * photo_path is stored relative to the site root (e.g.
 * "uploads/members/abc.jpg" or "assets/img/member-placeholder.png").
 * A missing file falls back to the placeholder image.
 *
 * @param array $member Member row (photo_path).
 * @return string
 */
function member_photo_url(array $member): string
{
    $placeholder = '/assets/img/member-placeholder.png';
    $path        = trim((string) ($member['photo_path'] ?? ''));

    if ($path === '') {
        return $placeholder;
    }

    // Already an absolute URL or root-relative path.
    if (preg_match('#^(https?://|/)#i', $path) === 1) {
        return $path;
    }

    $fullPath = PUBLIC_PATH . '/' . ltrim($path, '/');

    if (!is_file($fullPath)) {
        return $placeholder;
    }

    return '/' . ltrim($path, '/');
}
