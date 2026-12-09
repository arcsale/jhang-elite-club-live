<?php
/**
 * Jhang Elite Club — Shared helper functions.
 *
 * Every function in this file is part of the foundation contract:
 * later phases call them by these exact names. Do not rename them.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Vendor categories, in display order. Used by the public vendor
 * filter, the partner enquiry form and the admin vendor form, so
 * the lists can never drift apart.
 *
 * @return string[]
 */
function vendor_categories(): array
{
    return [
        'Restaurant', 'Gym', 'Clinic', 'Pharmacy', 'Clothing', 'Salon',
        'Hotel', 'Doctors', 'Sports', 'Legal', 'Kids', 'Events & Functions',
        'Other',
    ];
}

/**
 * Payment methods configured in Admin Settings, stored as JSON in
 * the "payment_methods" setting. Each method is an array with
 * keys: name (e.g. JazzCash), title (account title), number
 * (account number). Returns an empty array when none are set.
 *
 * @return array<int, array{name: string, title: string, number: string}>
 */
function payment_methods_list(): array
{
    $raw = settings_get('payment_methods', '');

    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);

    if (!is_array($decoded)) {
        return [];
    }

    $methods = [];

    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }

        $name   = trim((string) ($row['name'] ?? ''));
        $number = trim((string) ($row['number'] ?? ''));

        if ($name === '' || $number === '') {
            continue;
        }

        $methods[] = [
            'name'   => $name,
            'title'  => trim((string) ($row['title'] ?? '')),
            'number' => $number,
        ];
    }

    return $methods;
}

/**
 * First letter of a vendor name, for the letter-on-navy card
 * fallback shown when a vendor has no banner image.
 *
 * @param string $name Vendor name.
 * @return string
 */
function vendor_initial(string $name): string
{
    $letter = mb_substr(trim($name), 0, 1);

    return $letter !== '' ? mb_strtoupper($letter) : 'J';
}

/**
 * Escape a value for safe HTML output.
 *
 * @param mixed $s Value to escape.
 * @return string
 */
function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect to a URL and stop execution.
 *
 * @param string $url Absolute path or full URL.
 * @return void
 */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/**
 * Read a setting from the settings table.
 *
 * @param string $key Setting key.
 * @param mixed  $default Value returned when the key does not exist.
 * @return mixed
 */
function settings_get(string $key, $default = null)
{
    static $cache = [];

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $stmt = db()->prepare('SELECT value FROM settings WHERE `key` = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();

    $value = $row ? $row['value'] : $default;
    $cache[$key] = $value;

    return $value;
}

/**
 * Write a setting to the settings table.
 *
 * @param string $key Setting key.
 * @param mixed  $value Value to store.
 * @return void
 */
function settings_set(string $key, $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (`key`, value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value)'
    );
    $stmt->execute([$key, (string) $value]);
}

/**
 * Today's date (Asia/Karachi) in Y-m-d format.
 *
 * @return string
 */
function today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(TIMEZONE)))->format('Y-m-d');
}

/**
 * Format a date as d-M-Y (e.g. 02-Dec-2026), or an em dash if empty.
 *
 * @param string|null $d Date string.
 * @return string
 */
function fmt_date($d): string
{
    if (empty($d)) {
        return '—';
    }

    $ts = strtotime((string) $d);

    return $ts === false ? '—' : date('d-M-Y', $ts);
}

/**
 * Format an amount as "Rs. 1,000".
 *
 * @param float|int|string $amount Amount.
 * @return string
 */
function money($amount): string
{
    return 'Rs. ' . number_format((float) $amount, 0);
}

/**
 * Fee for a plan, read from settings (never hard-coded).
 *
 * Plans: 'three' = 3 months, 'six' = 6 months, 'yearly' = 12 months.
 * Settings keys: fee_3months, fee_6months, fee_12months.
 *
 * @param string $plan 'three', 'six' or 'yearly'.
 * @return int
 */
function plan_price(string $plan): int
{
    return (int) settings_get(match ($plan) {
        'six'    => 'fee_6months',
        'yearly' => 'fee_12months',
        default  => 'fee_3months',
    }, 0);
}

/**
 * Number of months a plan covers.
 *
 * @param string $plan 'three', 'six' or 'yearly'.
 * @return int
 */
function plan_months(string $plan): int
{
    return match ($plan) {
        'six'    => 6,
        'yearly' => 12,
        default  => 3,
    };
}

/**
 * Human label for a plan.
 *
 * @param string $plan 'three', 'six' or 'yearly'.
 * @return string
 */
function plan_label(string $plan): string
{
    return match ($plan) {
        'six'    => '6 Months',
        'yearly' => 'Yearly',
        default  => '3 Months',
    };
}

/**
 * Saving on a plan, COMPUTED from the stored fees.
 *
 * The 3-month fee is the base: a 6-month plan is compared with two
 * 3-month plans (base Rs. 2,000), a yearly plan with four (Rs. 4,000).
 * The 3-month plan itself saves nothing.
 *
 * save    = base - plan fee
 * percent = round(100 * (1 - plan fee / base))
 *
 * @param string $plan 'three', 'six' or 'yearly'.
 * @return array{save: int, percent: int}
 */
function plan_saving(string $plan = 'yearly'): array
{
    $baseFee = (int) settings_get('fee_3months', 0);
    $months  = plan_months($plan);
    $base    = $baseFee * (int) ($months / 3);
    $price   = plan_price($plan);

    if ($base <= 0 || $price >= $base) {
        return ['save' => 0, 'percent' => 0];
    }

    return [
        'save'    => $base - $price,
        'percent' => (int) round(100 * (1 - $price / $base)),
    ];
}

/**
 * One-time fee for a physically printed card, delivered to the
 * member (+Rs. 500, set in Settings). 0 when the member only wants
 * the digital card.
 *
 * @return int
 */
function physical_card_fee(): int
{
    return (int) settings_get('physical_card_fee', 500);
}

/**
 * Total a member pays: plan fee, plus the physical-card fee when
 * they asked for a printed card to be delivered.
 *
 * @param string $plan 'three', 'six' or 'yearly'.
 * @param bool   $physicalCard True when a printed card is wanted.
 * @return int
 */
function plan_total(string $plan, bool $physicalCard): int
{
    return plan_price($plan) + ($physicalCard ? physical_card_fee() : 0);
}

/**
 * Display status of a member, computed from the record.
 *
 * - Suspended : status is approved but the card is suspended.
 * - Pending   : not yet approved by an admin.
 * - Active    : approved and paid_until is today or in the future,
 *               or inside the grace period after paid_until.
 * - Inactive  : approved but paid_until is past the grace period,
 *               or the application was rejected.
 *
 * @param array $member Member row (status, is_suspended, paid_until).
 * @return string 'Pending' | 'Active' | 'Inactive' | 'Suspended'
 */
function member_status(array $member): string
{
    if (!empty($member['is_suspended'])) {
        return 'Suspended';
    }

    if (($member['status'] ?? '') === 'pending') {
        return 'Pending';
    }

    if (($member['status'] ?? '') !== 'approved') {
        return 'Inactive';
    }

    $paidUntil = $member['paid_until'] ?? null;

    if (empty($paidUntil)) {
        return 'Inactive';
    }

    $now  = new DateTimeImmutable(today());
    $paid = new DateTimeImmutable($paidUntil);

    if ($paid >= $now) {
        return 'Active';
    }

    $graceDays = (int) settings_get('grace_period_days', 7);
    $graceEnd  = $paid->modify('+' . $graceDays . ' days');

    return $graceEnd >= $now ? 'Active' : 'Inactive';
}

/**
 * Mask a CNIC last-4 as "**** **** **** 1234".
 *
 * @param string $last4 Last four digits of the CNIC.
 * @return string
 */
function mask_cnic(string $last4): string
{
    return '**** **** **** ' . substr($last4, -4);
}

/**
 * Generate a 32-character hex verification token.
 *
 * @return string
 */
function generate_verify_token(): string
{
    return bin2hex(random_bytes(16));
}

/**
 * Issue the next membership ID (JEC-0001, 4-digit zero-padded).
 *
 * MUST be called inside an already-started transaction. The counter
 * row is locked with SELECT ... FOR UPDATE so two approvals can
 * never receive the same number, and numbers are never reused.
 *
 * @param PDO $pdo Active connection with a transaction open.
 * @return string e.g. "JEC-0001"
 */
function issue_membership_id(PDO $pdo): string
{
    $stmt = $pdo->prepare("SELECT value FROM counters WHERE name = 'membership_seq' FOR UPDATE");
    $stmt->execute();
    $row = $stmt->fetch();
    $seq = ($row ? (int) $row['value'] : 0) + 1;

    $stmt = $pdo->prepare(
        "INSERT INTO counters (name, value) VALUES ('membership_seq', ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value)"
    );
    $stmt->execute([$seq]);

    return sprintf('JEC-%04d', $seq);
}

/**
 * Issue the next receipt number (RCPT-2026-00001).
 *
 * The counter resets every calendar year: the counter name is
 * "receipt_seq_YYYY". Call inside a transaction when the receipt
 * must be issued atomically with the payment row.
 *
 * @param PDO $pdo Active connection.
 * @return string e.g. "RCPT-2026-00001"
 */
function next_receipt_no(PDO $pdo): string
{
    $year = date('Y');
    $name = 'receipt_seq_' . $year;

    $stmt = $pdo->prepare('SELECT value FROM counters WHERE name = ? FOR UPDATE');
    $stmt->execute([$name]);
    $row = $stmt->fetch();
    $seq = ($row ? (int) $row['value'] : 0) + 1;

    $stmt = $pdo->prepare(
        'INSERT INTO counters (name, value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value)'
    );
    $stmt->execute([$name, $seq]);

    return 'RCPT-' . $year . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
}

/**
 * Record an admin action in the activity log.
 *
 * @param int|null $admin_id Admin performing the action (null = system).
 * @param string   $action   Short action name, e.g. "member.approved".
 * @param string|null $entity Entity type, e.g. "member".
 * @param int|null $entity_id Entity id.
 * @param mixed    $details  Extra detail, stored as JSON.
 * @return void
 */
function log_activity($admin_id, string $action, $entity = null, $entity_id = null, $details = null): void
{
    $stmt = db()->prepare(
        'INSERT INTO activity_logs (admin_id, action, entity, entity_id, details)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $admin_id,
        $action,
        $entity,
        $entity_id,
        $details === null ? null : json_encode($details),
    ]);
}

/**
 * Record a membership verification lookup.
 *
 * @param int|null $member_id Member that was looked up (null = not found).
 * @return void
 */
function log_verification($member_id): void
{
    $stmt = db()->prepare(
        'INSERT INTO verification_logs (member_id, ip, user_agent) VALUES (?, ?, ?)'
    );
    $stmt->execute([
        $member_id,
        $_SERVER['REMOTE_ADDR'] ?? null,
        isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
    ]);
}

/**
 * Load an uploaded image through GD, after verifying its real MIME type.
 *
 * @param array $file $_FILES entry.
 * @return array{image: GdImage, mime: string, width: int, height: int}
 * @throws Exception When the file is not a valid jpg/png/webp image.
 */
function upload_image_load(array $file): array
{
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new Exception('No file was uploaded.');
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File upload failed (error code ' . $file['error'] . ').');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    if (!isset($allowed[$mime])) {
        throw new Exception('Only JPG, PNG and WebP images are allowed.');
    }

    $image = imagecreatefromstring(file_get_contents($file['tmp_name']));

    if ($image === false) {
        throw new Exception('The uploaded file is not a valid image.');
    }

    return [
        'image'  => $image,
        'mime'   => $mime,
        'width'  => imagesx($image),
        'height' => imagesy($image),
    ];
}

/**
 * Save a GD image as a JPEG (re-encoding strips all metadata).
 *
 * @param GdImage $image Image resource.
 * @param string  $dir   Destination directory (absolute path).
 * @param string  $urlPrefix Relative URL prefix, e.g. "uploads/members".
 * @return string Relative path of the saved file.
 */
function upload_image_save($image, string $dir, string $urlPrefix): string
{
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new Exception('Could not create upload directory.');
    }

    $filename = bin2hex(random_bytes(16)) . '.jpg';
    $path     = rtrim($dir, '/') . '/' . $filename;

    // Flatten any transparency onto white before saving as JPEG.
    $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
    $white = imagecolorallocate($flat, 255, 255, 255);
    imagefill($flat, 0, 0, $white);
    imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
    imagejpeg($flat, $path, 88);
    imagedestroy($flat);

    return rtrim($urlPrefix, '/') . '/' . $filename;
}

/**
 * Upload a member photo: validates the real MIME type (jpg/png/webp),
 * re-encodes with GD to strip metadata, center-crops to 3:4 and
 * resizes to 600x800.
 *
 * @param array  $file  $_FILES entry.
 * @param string $dir   Destination directory (absolute path).
 * @param int    $max_w Target width (default 600).
 * @param int    $max_h Target height (default 800).
 * @return string Relative path of the saved file.
 * @throws Exception On any validation or processing failure.
 */
function upload_image(array $file, string $dir, int $max_w = 600, int $max_h = 800): string
{
    $loaded = upload_image_load($file);
    $src    = $loaded['image'];
    $sw     = $loaded['width'];
    $sh     = $loaded['height'];

    // Center-crop to 3:4 (target aspect = max_w / max_h).
    $targetRatio = $max_w / $max_h;
    $srcRatio    = $sw / $sh;

    if ($srcRatio > $targetRatio) {
        // Too wide: crop the sides.
        $cropW = (int) round($sh * $targetRatio);
        $cropH = $sh;
        $srcX  = (int) round(($sw - $cropW) / 2);
        $srcY  = 0;
    } else {
        // Too tall: crop top and bottom.
        $cropW = $sw;
        $cropH = (int) round($sw / $targetRatio);
        $srcX  = 0;
        $srcY  = (int) round(($sh - $cropH) / 2);
    }

    $dst = imagecreatetruecolor($max_w, $max_h);
    imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $max_w, $max_h, $cropW, $cropH);
    imagedestroy($src);

    $urlPrefix = str_replace(PUBLIC_PATH . '/', '', $dir);

    try {
        return upload_image_save($dst, $dir, $urlPrefix);
    } finally {
        imagedestroy($dst);
    }
}

/**
 * Upload a payment screenshot: validates the real MIME type
 * (jpg/png/webp, max 2 MB), re-encodes with GD to strip metadata,
 * keeps the original aspect ratio and scales down to a maximum
 * width of 1200px.
 *
 * @param array  $file $_FILES entry.
 * @param string $dir  Destination directory (absolute path).
 * @return string Relative path of the saved file.
 * @throws Exception On any validation or processing failure.
 */
function upload_screenshot(array $file, string $dir): string
{
    if (isset($file['size']) && $file['size'] > 2 * 1024 * 1024) {
        throw new Exception('Payment screenshot must be 2 MB or smaller.');
    }

    $loaded = upload_image_load($file);
    $src    = $loaded['image'];
    $sw     = $loaded['width'];
    $sh     = $loaded['height'];

    if ($sw > 1200) {
        $dst = imagecreatetruecolor(1200, (int) round($sh * 1200 / $sw));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, 1200, imagesy($dst), $sw, $sh);
        imagedestroy($src);
        $src = $dst;
    }

    $urlPrefix = str_replace(PUBLIC_PATH . '/', '', $dir);

    try {
        return upload_image_save($src, $dir, $urlPrefix);
    } finally {
        imagedestroy($src);
    }
}
