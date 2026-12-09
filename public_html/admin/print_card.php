<?php
/**
 * Jhang Elite Club — Admin: print a single membership card.
 *
 * Prints ONE approved member's card, front and back on separate
 * pages aligned for duplex printing (CR80, 85.6mm x 54mm).
 * The front/back markup lives in admin/_card_partial.php and is
 * shared with the bulk printer so the design cannot drift.
 *
 * "Mark as printed" is a POST (CSRF-protected) that stamps
 * card_printed_at and increments card_print_count, then redirects
 * (PRG) so a refresh cannot double-count. card_version is left
 * untouched: it only changes when the verify token is regenerated
 * (handled in admin/member_view.php).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/qr_helper.php';
require_once __DIR__ . '/_card_partial.php';

require_admin();

$memberId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = db()->prepare(
    'SELECT * FROM members WHERE id = ? AND deleted_at IS NULL LIMIT 1'
);
$stmt->execute([$memberId]);
$member = $stmt->fetch();

if ($member === false) {
    http_response_code(404);
    $page_title = 'Print Membership Card';
    require __DIR__ . '/../../includes/admin_header.php';
    echo '<div class="alert alert-danger">Member not found.</div>';
    echo '<a href="/admin/members.php" class="btn btn-navy">Back to Members</a>';
    require __DIR__ . '/../../includes/admin_footer.php';
    exit;
}

if (($member['status'] ?? '') !== 'approved') {
    $page_title = 'Print Membership Card';
    require __DIR__ . '/../../includes/admin_header.php';
    echo '<div class="alert alert-warning">Only approved members can have a card printed. '
        . 'This member is currently <strong>' . e(member_status($member)) . '</strong>.</div>';
    echo '<a href="/admin/member_view.php?id=' . (int) $member['id'] . '" class="btn btn-navy">Back to Member</a>';
    require __DIR__ . '/../../includes/admin_footer.php';
    exit;
}

// -----------------------------------------------------------------
// Mark as printed (POST, CSRF-protected, PRG to avoid double-count).
// -----------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_printed') {
    csrf_check();

    $stmt = db()->prepare(
        'UPDATE members
         SET card_printed_at = NOW(), card_print_count = card_print_count + 1
         WHERE id = ?'
    );
    $stmt->execute([(int) $member['id']]);

    $admin = current_admin();
    log_activity(
        $admin !== null ? (int) $admin['id'] : null,
        'card.printed',
        'member',
        (int) $member['id'],
        ['membership_id' => $member['membership_id'], 'mode' => 'single']
    );

    redirect('/admin/print_card.php?id=' . (int) $member['id'] . '&printed=1');
}

$justPrinted = isset($_GET['printed']) && $_GET['printed'] === '1';

// Re-read the counters so the screen shows the fresh values.
$stmt = db()->prepare(
    'SELECT card_printed_at, card_print_count FROM members WHERE id = ?'
);
$stmt->execute([(int) $member['id']]);
$printInfo = $stmt->fetch();

$page_title = 'Print Membership Card';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title) ?> — <?= e($member['membership_id']) ?> | Admin | Jhang Elite Club</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="/assets/css/style.css">
    <?php card_print_styles(); ?>
    <style>
        /* Screen preview: cards stacked and centred. */
        .print-preview { display: flex; flex-direction: column; align-items: center; gap: 2rem; padding: 2rem 1rem; }
        .print-preview .card-cr80 { box-shadow: 0 8px 24px rgba(11, 31, 58, .35); }
        .print-label { font-size: .8rem; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: #5b6b7d; text-align: center; margin-bottom: .5rem; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            /* One CR80 card per page, exact size, no margins. */
            @page { size: 85.6mm 54mm; margin: 0; }
            html, body { width: 85.6mm; height: 54mm; margin: 0; padding: 0; }
            .print-preview { display: block; padding: 0; gap: 0; }
            .print-page { width: 85.6mm; height: 54mm; page-break-after: always; overflow: hidden; }
            .print-page:last-child { page-break-after: auto; }
            .print-page .card-cr80 { box-shadow: none; border-radius: 0; }
            .print-label { display: none; }
        }
    </style>
</head>
<body class="admin-body">
<div class="container py-4 no-print">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h1 class="admin-page-title mb-0">Print Membership Card — <?= e($member['membership_id']) ?></h1>
        <a href="/admin/member_view.php?id=<?= (int) $member['id'] ?>" class="btn btn-outline-secondary">&larr; Back to Member</a>
    </div>

    <?php if ($justPrinted): ?>
        <div class="alert alert-success" role="alert">
            Card marked as printed. This card has now been printed
            <strong><?= (int) $printInfo['card_print_count'] ?></strong> time(s).
        </div>
    <?php endif; ?>

    <div class="alert alert-info" role="alert">
        <strong><?= e($member['full_name']) ?></strong> — <?= e($member['membership_id']) ?>
        (<?= e(plan_label((string) $member['plan'])) ?>, <?= e(member_status($member)) ?>)
        <?php if (!empty($printInfo['card_printed_at'])): ?>
            <br>Last printed: <?= e($printInfo['card_printed_at']) ?> &middot;
            Times printed: <?= (int) $printInfo['card_print_count'] ?>
        <?php else: ?>
            <br>This card has not been printed yet.
        <?php endif; ?>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-2">
        <button type="button" class="btn btn-gold" onclick="window.print();">Download as PDF / Print</button>
        <form method="post" action="/admin/print_card.php?id=<?= (int) $member['id'] ?>" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_printed">
            <button type="submit" class="btn btn-navy">Mark as Printed</button>
        </form>
        <a href="/admin/print_bulk.php" class="btn btn-outline-secondary">Bulk Print</a>
    </div>
    <p class="text-muted small mb-0">
        To save as PDF, use the print dialog and choose "Save as PDF".
        Print the front first, then flip the sheet for the back (duplex).
        Click "Mark as Printed" after printing so the print count stays accurate.
    </p>
</div>

<div class="print-preview">
    <div class="print-page">
        <div class="print-label">Front</div>
        <?php render_card_front($member); ?>
    </div>
    <div class="print-page">
        <div class="print-label">Back</div>
        <?php render_card_back($member); ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
