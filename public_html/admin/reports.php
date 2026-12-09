<?php
/**
 * Jhang Elite Club — Admin: reports.php
 *
 * Four reports:
 *  (a) Monthly collection — date range, grouped by payment method
 *      and by collecting admin, with totals and CSV export.
 *  (b) Defaulters — members whose paid_until has passed, amount due
 *      from their plan fee, with a WhatsApp reminder button.
 *  (c) New members per month — last 12 months.
 *  (d) Verification activity — card scans per day, last 30 days.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$pdo = db();

$report = $_GET['report'] ?? 'monthly';

if (!in_array($report, ['monthly', 'defaulters', 'new', 'verification'], true)) {
    $report = 'monthly';
}

/** Build a wa.me link for a Pakistani mobile number. */
function wa_link(string $mobile, string $message): string
{
    $digits = preg_replace('/\D+/', '', $mobile);

    if (str_starts_with($digits, '0')) {
        $digits = '92' . substr($digits, 1);
    }

    return 'https://wa.me/' . $digits . '?text=' . urlencode($message);
}

function csv_headers(string $filename): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
}

// --- (a) Monthly collection --------------------------------------------------
$fromDate = trim($_GET['from'] ?? date('Y-m-01'));
$toDate   = trim($_GET['to'] ?? date('Y-m-t'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = date('Y-m-01');
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = date('Y-m-t');
}

$monthlyRows   = [];
$byMethod      = [];
$byAdmin       = [];
$monthlyTotal  = 0.0;
$monthlyCount  = 0;

if ($report === 'monthly') {
    $stmt = $pdo->prepare(
        'SELECT p.*, m.full_name, m.membership_id, a.name AS collected_by_name
         FROM payments p
         LEFT JOIN members m ON m.id = p.member_id
         LEFT JOIN admins a ON a.id = p.collected_by
         WHERE DATE(p.created_at) BETWEEN ? AND ?
         ORDER BY p.created_at DESC'
    );
    $stmt->execute([$fromDate, $toDate]);
    $monthlyRows = $stmt->fetchAll();

    foreach ($monthlyRows as $row) {
        $monthlyTotal += (float) $row['amount'];
        $monthlyCount++;
        $byMethod[$row['method']] = ($byMethod[$row['method']] ?? 0) + (float) $row['amount'];
        $byAdmin[$row['collected_by_name'] ?? 'Unknown'] = ($byAdmin[$row['collected_by_name'] ?? 'Unknown'] ?? 0) + (float) $row['amount'];
    }

    if (($_GET['export'] ?? '') === 'csv') {
        csv_headers('monthly-collection-' . $fromDate . '-to-' . $toDate . '.csv');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Receipt', 'Date', 'Member', 'Membership ID', 'Plan', 'Months', 'Amount', 'Method', 'Reference', 'Collected By']);

        foreach ($monthlyRows as $row) {
            fputcsv($out, [
                $row['receipt_no'],
                $row['created_at'],
                $row['full_name'] ?? '',
                $row['membership_id'] ?? '',
                plan_label($row['plan']),
                $row['months'],
                $row['amount'],
                $row['method'],
                $row['reference_no'] ?? '',
                $row['collected_by_name'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }
}

// --- (b) Defaulters ------------------------------------------------------------
$defaulters = [];

if ($report === 'defaulters') {
    $stmt = $pdo->prepare(
        "SELECT id, full_name, membership_id, mobile, plan, paid_until FROM members
         WHERE deleted_at IS NULL AND status = 'approved' AND is_suspended = 0
           AND paid_until IS NOT NULL AND paid_until < ?
         ORDER BY paid_until ASC"
    );
    $stmt->execute([today()]);
    $defaulters = $stmt->fetchAll();

    if (($_GET['export'] ?? '') === 'csv') {
        csv_headers('defaulters-' . date('Y-m-d') . '.csv');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Membership ID', 'Name', 'Mobile', 'Plan', 'Paid Until', 'Amount Due']);

        foreach ($defaulters as $row) {
            fputcsv($out, [
                $row['membership_id'] ?? '',
                $row['full_name'],
                $row['mobile'],
                plan_label($row['plan']),
                $row['paid_until'],
                plan_price($row['plan']),
            ]);
        }

        fclose($out);
        exit;
    }
}

// --- (c) New members per month -------------------------------------------------
$newByMonth = [];

if ($report === 'new') {
    $stmt = $pdo->query(
        "SELECT DATE_FORMAT(joined_at, '%Y-%m') AS ym, DATE_FORMAT(joined_at, '%b %Y') AS label,
                COUNT(*) AS c FROM members
         WHERE deleted_at IS NULL AND joined_at IS NOT NULL
           AND joined_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
         GROUP BY ym ORDER BY ym DESC"
    );
    $newByMonth = $stmt->fetchAll();

    if (($_GET['export'] ?? '') === 'csv') {
        csv_headers('new-members-12-months.csv');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Month', 'New Members']);

        foreach ($newByMonth as $row) {
            fputcsv($out, [$row['label'], $row['c']]);
        }

        fclose($out);
        exit;
    }
}

// --- (d) Verification activity ---------------------------------------------------
$verifications = [];

if ($report === 'verification') {
    $stmt = $pdo->query(
        "SELECT DATE(scanned_at) AS day, COUNT(*) AS scans,
                COUNT(DISTINCT member_id) AS members_scanned
         FROM verification_logs
         WHERE scanned_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
         GROUP BY day ORDER BY day DESC"
    );
    $verifications = $stmt->fetchAll();

    if (($_GET['export'] ?? '') === 'csv') {
        csv_headers('verification-activity-30-days.csv');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Date', 'Scans', 'Members Scanned']);

        foreach ($verifications as $row) {
            fputcsv($out, [$row['day'], $row['scans'], $row['members_scanned']]);
        }

        fclose($out);
        exit;
    }
}

$tabs = [
    'monthly'      => 'Monthly Collection',
    'defaulters'   => 'Defaulters',
    'new'          => 'New Members',
    'verification' => 'Verification Activity',
];

$page_title = 'Reports';
require __DIR__ . '/../../includes/admin_header.php';
?>

<div class="mb-3 d-flex flex-wrap gap-2">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="/admin/reports.php?report=<?= e($key) ?>" class="btn btn-sm <?= $report === $key ? 'btn-navy' : 'btn-outline-secondary' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($report === 'monthly'): ?>
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="get" action="/admin/reports.php" class="row g-2 align-items-end">
                <input type="hidden" name="report" value="monthly">
                <div class="col-md-3">
                    <label for="from" class="form-label">From</label>
                    <input type="date" class="form-control" id="from" name="from" value="<?= e($fromDate) ?>">
                </div>
                <div class="col-md-3">
                    <label for="to" class="form-label">To</label>
                    <input type="date" class="form-control" id="to" name="to" value="<?= e($toDate) ?>">
                </div>
                <div class="col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-navy">Run Report</button>
                    <a href="/admin/reports.php?report=monthly&from=<?= e($fromDate) ?>&to=<?= e($toDate) ?>&export=csv" class="btn btn-gold">Export CSV</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="stat-card"><div class="stat-number"><?= e($monthlyCount) ?></div><div class="stat-label">Payments</div></div></div>
        <div class="col-md-4"><div class="stat-card"><div class="stat-number"><?= e(money($monthlyTotal)) ?></div><div class="stat-label">Total Collected</div></div></div>
        <div class="col-md-4"><div class="stat-card"><div class="stat-number"><?= e(fmt_date($fromDate)) ?> – <?= e(fmt_date($toDate)) ?></div><div class="stat-label">Period</div></div></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="card shadow-sm"><div class="card-header bg-white"><h2 class="h6 mb-0">By Payment Method</h2></div>
                <div class="card-body">
                    <?php if ($byMethod === []): ?><p class="text-muted mb-0">No payments in this period.</p>
                    <?php else: ?><dl class="row mb-0"><?php foreach ($byMethod as $m => $t): ?>
                        <dt class="col-6"><?= e($m) ?></dt><dd class="col-6"><?= e(money($t)) ?></dd>
                    <?php endforeach; ?></dl><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm"><div class="card-header bg-white"><h2 class="h6 mb-0">By Collecting Admin</h2></div>
                <div class="card-body">
                    <?php if ($byAdmin === []): ?><p class="text-muted mb-0">No payments in this period.</p>
                    <?php else: ?><dl class="row mb-0"><?php foreach ($byAdmin as $a => $t): ?>
                        <dt class="col-6"><?= e($a) ?></dt><dd class="col-6"><?= e(money($t)) ?></dd>
                    <?php endforeach; ?></dl><?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead><tr><th>Receipt</th><th>Date</th><th>Member</th><th>Plan</th><th>Amount</th><th>Method</th><th>Collected By</th><th></th></tr></thead>
                <tbody>
                    <?php if ($monthlyRows === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No payments in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($monthlyRows as $row): ?>
                            <tr>
                                <td><?= e($row['receipt_no']) ?></td>
                                <td><?= e(fmt_date($row['created_at'])) ?></td>
                                <td><?= e($row['full_name'] ?? '—') ?><br><small class="text-muted"><?= e($row['membership_id'] ?? '') ?></small></td>
                                <td><?= e(plan_label($row['plan'])) ?> (<?= e($row['months']) ?> mo)</td>
                                <td><?= e(money($row['amount'])) ?></td>
                                <td><?= e($row['method']) ?></td>
                                <td><?= e($row['collected_by_name'] ?? '—') ?></td>
                                <td><a href="/admin/receipt.php?id=<?= (int) $row['id'] ?>" class="btn btn-sm btn-outline-primary">Receipt</a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($report === 'defaulters'): ?>
    <div class="mb-3">
        <a href="/admin/reports.php?report=defaulters&export=csv" class="btn btn-gold">Export CSV</a>
    </div>
    <p class="text-muted"><?= e(count($defaulters)) ?> member(s) with paid_until before today (<?= e(fmt_date(today())) ?>). Amount due is the fee for their current plan.</p>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead><tr><th>Name</th><th>Membership ID</th><th>Mobile</th><th>Plan</th><th>Paid Until</th><th>Amount Due</th><th></th></tr></thead>
                <tbody>
                    <?php if ($defaulters === []): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No defaulters — every approved member is paid up.</td></tr>
                    <?php else: ?>
                        <?php foreach ($defaulters as $row): ?>
                            <tr>
                                <td><?= e($row['full_name']) ?></td>
                                <td><?= e($row['membership_id'] ?? '—') ?></td>
                                <td><?= e($row['mobile']) ?></td>
                                <td><?= e(plan_label($row['plan'])) ?></td>
                                <td><?= e(fmt_date($row['paid_until'])) ?></td>
                                <td><?= e(money(plan_price($row['plan']))) ?></td>
                                <td class="text-nowrap">
                                    <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
                                       href="<?= e(wa_link($row['mobile'], 'Assalam-o-Alaikum ' . $row['full_name'] . ', your Jhang Elite Club membership (' . ($row['membership_id'] ?? '') . ') expired on ' . fmt_date($row['paid_until']) . '. Please renew (' . money(plan_price($row['plan'])) . ' for the ' . plan_label($row['plan']) . ' plan) to keep enjoying member discounts. Thank you.')) ?>">WhatsApp Reminder</a>
                                    <a href="/admin/collect_payment.php?member_id=<?= (int) $row['id'] ?>" class="btn btn-sm btn-gold">Collect</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($report === 'new'): ?>
    <div class="mb-3">
        <a href="/admin/reports.php?report=new&export=csv" class="btn btn-gold">Export CSV</a>
    </div>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Month</th><th>New Members</th></tr></thead>
                <tbody>
                    <?php if ($newByMonth === []): ?>
                        <tr><td colspan="2" class="text-center text-muted py-4">No new members in the last 12 months.</td></tr>
                    <?php else: ?>
                        <?php foreach ($newByMonth as $row): ?>
                            <tr><td><?= e($row['label']) ?></td><td><?= e($row['c']) ?></td></tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($report === 'verification'): ?>
    <div class="mb-3">
        <a href="/admin/reports.php?report=verification&export=csv" class="btn btn-gold">Export CSV</a>
    </div>
    <p class="text-muted">Card verification scans per day for the last 30 days.</p>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Date</th><th>Scans</th><th>Members Scanned</th></tr></thead>
                <tbody>
                    <?php if ($verifications === []): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">No verification scans in the last 30 days.</td></tr>
                    <?php else: ?>
                        <?php foreach ($verifications as $row): ?>
                            <tr><td><?= e(fmt_date($row['day'])) ?></td><td><?= e($row['scans']) ?></td><td><?= e($row['members_scanned']) ?></td></tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
