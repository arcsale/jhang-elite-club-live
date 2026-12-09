<?php
/**
 * Jhang Elite Club — Admin: bulk print membership cards.
 *
 * Two steps:
 *   1. Selection form (GET): searchable checkbox list of approved
 *      members, with "select all" and filters for display status
 *      (Active / Inactive / Suspended) and plan.
 *   2. Print view (POST -> redirect -> ?view=1): A4 sheets, 10 cards
 *      per sheet (2 columns x 5 rows) with crop marks. Fronts go on
 *      one page and the mirrored backs on the next page, so duplex
 *      printing lines up (each back row is reversed left-to-right).
 *
 * The card faces use the shared markup in admin/_card_partial.php,
 * the same as admin/print_card.php. Print counters are updated once
 * when the print view is rendered, and the selection is stored in
 * the session for one render only, so a refresh cannot double-count.
 * One activity log entry records the whole batch.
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

/** Cards per A4 sheet: 2 columns x 5 rows. */
define('JEC_BULK_CARDS_PER_SHEET', 10);

/**
 * Fetch approved, non-deleted members matching the list filters.
 *
 * @param string $search  Name / membership ID / mobile substring.
 * @param string $plan    'three', 'six', 'yearly' or '' for all.
 * @return array
 */
function bulk_list_members(string $search, string $plan): array
{
    $sql    = "SELECT * FROM members WHERE status = 'approved' AND deleted_at IS NULL";
    $params = [];

    if ($search !== '') {
        $sql     .= ' AND (full_name LIKE ? OR membership_id LIKE ? OR mobile LIKE ?)';
        $like     = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if (in_array($plan, ['three', 'six', 'yearly'], true)) {
        $sql     .= ' AND plan = ?';
        $params[] = $plan;
    }

    $sql .= ' ORDER BY membership_id ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

// -----------------------------------------------------------------
// Step 2a: POST selection -> validate, stash in session, redirect.
// -----------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'print_selected') {
    csrf_check();

    $rawIds = $_POST['member_ids'] ?? [];
    $ids    = [];

    if (is_array($rawIds)) {
        foreach ($rawIds as $raw) {
            $id = (int) $raw;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
    }

    $ids = array_values(array_unique($ids));

    if ($ids === []) {
        $_SESSION['bulk_print_error'] = 'Please select at least one member to print.';
        redirect('/admin/print_bulk.php');
    }

    $_SESSION['bulk_print_ids'] = $ids;
    redirect('/admin/print_bulk.php?view=1');
}

// -----------------------------------------------------------------
// Step 2a2: direct link support (?ids=12 or ?ids=12,34), e.g. the
// "Bulk Print (this member)" link from member_view.php. Validated
// the same way as the POST selection, then handed to the print view.
// -----------------------------------------------------------------
if (isset($_GET['ids']) && $_GET['ids'] !== '') {
    $ids = [];
    foreach (explode(',', (string) $_GET['ids']) as $raw) {
        $id = (int) trim($raw);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    $ids = array_values(array_unique($ids));
    if ($ids !== []) {
        $_SESSION['bulk_print_ids'] = $ids;
        redirect('/admin/print_bulk.php?view=1');
    }
}

// -----------------------------------------------------------------
// Step 2b: print view (?view=1). Renders once, updates counters,
// logs one batch entry, then clears the session selection.
// -----------------------------------------------------------------
if (isset($_GET['view']) && $_GET['view'] === '1') {
    $ids = $_SESSION['bulk_print_ids'] ?? [];
    unset($_SESSION['bulk_print_ids']);

    $members = [];

    if (is_array($ids) && $ids !== []) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt         = db()->prepare(
            "SELECT * FROM members
             WHERE id IN ($placeholders) AND status = 'approved' AND deleted_at IS NULL
             ORDER BY membership_id ASC"
        );
        $stmt->execute($ids);
        $members = $stmt->fetchAll();
    }

    if ($members === []) {
        $page_title = 'Bulk Print Cards';
        require __DIR__ . '/../../includes/admin_header.php';
        echo '<div class="alert alert-warning">No members selected for printing.</div>';
        echo '<a href="/admin/print_bulk.php" class="btn btn-navy">Back to Selection</a>';
        require __DIR__ . '/../../includes/admin_footer.php';
        exit;
    }

    // Stamp every printed card once, then log a single batch entry.
    $memberIds = array_map(static fn ($m) => (int) $m['id'], $members);
    $placeholders = implode(',', array_fill(0, count($memberIds), '?'));
    $stmt = db()->prepare(
        "UPDATE members
         SET card_printed_at = NOW(), card_print_count = card_print_count + 1
         WHERE id IN ($placeholders)"
    );
    $stmt->execute($memberIds);

    $admin = current_admin();
    log_activity(
        $admin !== null ? (int) $admin['id'] : null,
        'card.printed_bulk',
        'member',
        null,
        [
            'count'          => count($members),
            'membership_ids' => array_map(static fn ($m) => $m['membership_id'], $members),
            'mode'           => 'bulk',
        ]
    );

    // Group into sheets of 10. Backs are mirrored per row: within each
    // 2-card row the two cards swap sides, so duplex flip lines up.
    $sheets = array_chunk($members, JEC_BULK_CARDS_PER_SHEET);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Bulk Print Cards — <?= count($members) ?> cards | Admin | Jhang Elite Club</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
        <link rel="stylesheet" href="/assets/css/style.css">
        <?php card_print_styles(); ?>
        <style>
            .bulk-toolbar { max-width: 900px; margin: 0 auto; padding: 1.5rem 1rem; }
            .bulk-sheet {
                display: grid;
                grid-template-columns: 85.6mm 85.6mm;
                grid-template-rows: repeat(5, 54mm);
                gap: 5mm 6mm;
                justify-content: center;
                align-content: start;
                padding: 10mm 0;
            }
            .bulk-cell { position: relative; }
            /* Crop marks: dashed cut line + corner ticks. */
            .bulk-cell::before {
                content: '';
                position: absolute;
                inset: -2.5mm;
                border: 0.3mm dashed #999999;
                pointer-events: none;
            }
            .bulk-cell::after {
                content: '';
                position: absolute;
                inset: -2.5mm;
                background:
                    linear-gradient(#333, #333) left top / 4mm 0.3mm,
                    linear-gradient(#333, #333) left top / 0.3mm 4mm,
                    linear-gradient(#333, #333) right top / 4mm 0.3mm,
                    linear-gradient(#333, #333) right top / 0.3mm 4mm,
                    linear-gradient(#333, #333) left bottom / 4mm 0.3mm,
                    linear-gradient(#333, #333) left bottom / 0.3mm 4mm,
                    linear-gradient(#333, #333) right bottom / 4mm 0.3mm,
                    linear-gradient(#333, #333) right bottom / 0.3mm 4mm;
                background-repeat: no-repeat;
                pointer-events: none;
            }
            @media print {
                body { background: #fff; }
                .no-print { display: none !important; }
                @page { size: A4; margin: 10mm; }
                html, body { margin: 0; padding: 0; }
                .bulk-sheet { page-break-after: always; padding: 0; }
                .bulk-sheet:last-child { page-break-after: auto; }
                .bulk-sheet .card-cr80 { box-shadow: none; border-radius: 0; }
            }
        </style>
    </head>
    <body>
    <div class="bulk-toolbar no-print">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h1 class="admin-page-title mb-0">Bulk Print — <?= count($members) ?> card(s)</h1>
            <a href="/admin/print_bulk.php" class="btn btn-outline-secondary">&larr; Back to Selection</a>
        </div>
        <div class="alert alert-info" role="alert">
            <?= count($members) ?> card(s) on <?= count($sheets) ?> sheet(s) of 10.
            Print counters have been updated for every member in this batch.
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-gold" onclick="window.print();">Download as PDF / Print</button>
        </div>
        <p class="text-muted small mt-2 mb-0">
            To save as PDF, use the print dialog and choose "Save as PDF".
            Fronts print on one page and the mirrored backs on the next, so
            duplex (double-sided) printing lines the backs up with the fronts.
        </p>
    </div>

    <?php foreach ($sheets as $sheet): ?>
        <?php
        // Back page: reverse each 2-card row so duplex flip aligns.
        $backs = [];
        for ($i = 0; $i < count($sheet); $i += 2) {
            $pair = array_slice($sheet, $i, 2);
            $backs = array_merge($backs, array_reverse($pair));
        }
        ?>
        <div class="bulk-sheet">
            <?php foreach ($sheet as $m): ?>
                <div class="bulk-cell"><?php render_card_front($m); ?></div>
            <?php endforeach; ?>
        </div>
        <div class="bulk-sheet">
            <?php foreach ($backs as $m): ?>
                <div class="bulk-cell"><?php render_card_back($m); ?></div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    </body>
    </html>
    <?php
    exit;
}

// -----------------------------------------------------------------
// Step 1: selection form.
// -----------------------------------------------------------------
$search       = trim((string) ($_GET['q'] ?? ''));
$planFilter   = $_GET['plan'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$listError    = $_SESSION['bulk_print_error'] ?? '';
unset($_SESSION['bulk_print_error']);

$members = bulk_list_members($search, $planFilter);

// Display-status filter is computed in PHP (member_status() needs
// paid_until + grace period, which SQL cannot express simply).
if (in_array($statusFilter, ['Active', 'Inactive', 'Suspended'], true)) {
    $members = array_values(array_filter(
        $members,
        static fn ($m) => member_status($m) === $statusFilter
    ));
}

$page_title = 'Bulk Print Cards';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($listError !== ''): ?>
    <div class="alert alert-warning" role="alert"><?= e($listError) ?></div>
<?php endif; ?>

<p class="text-muted">
    Select the approved members to print. Cards print 10 per A4 sheet
    (2 columns &times; 5 rows), fronts on one page and mirrored backs on the
    next, ready for duplex printing.
</p>

<form method="get" action="/admin/print_bulk.php" class="row g-2 mb-3 no-print">
    <div class="col-md-5">
        <input type="search" class="form-control" name="q" placeholder="Search name, membership ID or mobile"
               value="<?= e($search) ?>">
    </div>
    <div class="col-md-3">
        <select class="form-select" name="status">
            <option value="">All statuses</option>
            <?php foreach (['Active', 'Inactive', 'Suspended'] as $s): ?>
                <option value="<?= e($s) ?>"<?= $statusFilter === $s ? ' selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2">
        <select class="form-select" name="plan">
            <option value="">All plans</option>
            <option value="three"<?= $planFilter === 'three' ? ' selected' : '' ?>>3 Months</option>
            <option value="six"<?= $planFilter === 'six' ? ' selected' : '' ?>>6 Months</option>
            <option value="yearly"<?= $planFilter === 'yearly' ? ' selected' : '' ?>>Yearly</option>
        </select>
    </div>
    <div class="col-md-2">
        <button type="submit" class="btn btn-navy w-100">Filter</button>
    </div>
</form>

<?php if ($members === []): ?>
    <div class="alert alert-info">No approved members match the current filters.</div>
<?php else: ?>
    <form method="post" action="/admin/print_bulk.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="print_selected">

        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
            <label class="form-check-label">
                <input type="checkbox" class="form-check-input" id="selectAll">
                Select all (<?= count($members) ?>)
            </label>
            <span class="text-muted small"><span id="selectedCount">0</span> selected</span>
            <button type="submit" class="btn btn-gold ms-auto">Print Selected Cards</button>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">Select</span></th>
                        <th scope="col">Membership ID</th>
                        <th scope="col">Name</th>
                        <th scope="col">Plan</th>
                        <th scope="col">Status</th>
                        <th scope="col">Valid Until</th>
                        <th scope="col">Printed</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $m): ?>
                        <?php $status = member_status($m); ?>
                        <tr>
                            <td>
                                <input type="checkbox" class="form-check-input member-check"
                                       name="member_ids[]" value="<?= (int) $m['id'] ?>">
                            </td>
                            <td><strong><?= e($m['membership_id']) ?></strong></td>
                            <td><?= e($m['full_name']) ?></td>
                            <td><?= e(plan_label((string) $m['plan'])) ?></td>
                            <td><span class="badge bg-<?= $status === 'Active' ? 'success' : ($status === 'Suspended' ? 'danger' : 'secondary') ?>"><?= e($status) ?></span></td>
                            <td><?= e(fmt_date($m['paid_until'])) ?></td>
                            <td><?= (int) $m['card_print_count'] ?> time(s)</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <button type="submit" class="btn btn-gold">Print Selected Cards</button>
        <a href="/admin/print_card.php" class="btn btn-outline-secondary">Print a Single Card</a>
    </form>

    <script>
        (function () {
            var selectAll = document.getElementById('selectAll');
            var boxes = Array.prototype.slice.call(document.querySelectorAll('.member-check'));
            var counter = document.getElementById('selectedCount');

            function updateCount() {
                counter.textContent = boxes.filter(function (b) { return b.checked; }).length;
            }

            selectAll.addEventListener('change', function () {
                boxes.forEach(function (b) { b.checked = selectAll.checked; });
                updateCount();
            });

            boxes.forEach(function (b) { b.addEventListener('change', updateCount); });
            updateCount();
        })();
    </script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
