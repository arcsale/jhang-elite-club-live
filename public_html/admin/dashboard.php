<?php
/**
 * Jhang Elite Club — Admin dashboard.
 *
 * Overview cards, a 12-month collections chart, birthdays,
 * pending applications and the latest activity.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$admin = current_admin();
$pdo   = db();
$today = today();

/** Build a wa.me link for a Pakistani mobile number. */
function wa_link(string $mobile, string $message): string
{
    $digits = preg_replace('/\D+/', '', $mobile);

    if (str_starts_with($digits, '0')) {
        $digits = '92' . substr($digits, 1);
    }

    return 'https://wa.me/' . $digits . '?text=' . urlencode($message);
}

/** Status badge class used by the dashboard tables. */
function status_badge_class(string $status): string
{
    return match ($status) {
        'Active'    => 'badge-active',
        'Pending'   => 'badge-pending',
        'Suspended' => 'badge-suspended',
        default     => 'badge-inactive',
    };
}

// --- Counts ---------------------------------------------------------------
$totalMembers = (int) $pdo->query(
    "SELECT COUNT(*) FROM members WHERE deleted_at IS NULL"
)->fetchColumn();

$pendingCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM members WHERE deleted_at IS NULL AND status = 'pending'"
)->fetchColumn();

$approved = $pdo->query(
    "SELECT status, is_suspended, paid_until FROM members
     WHERE deleted_at IS NULL AND status = 'approved'"
)->fetchAll();

$activeCount   = 0;
$inactiveCount = 0;

foreach ($approved as $row) {
    if (member_status($row) === 'Active') {
        $activeCount++;
    } else {
        $inactiveCount++;
    }
}

$suspendedCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM members
     WHERE deleted_at IS NULL AND status = 'approved' AND is_suspended = 1"
)->fetchColumn();

// --- This month's collection ----------------------------------------------
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount), 0) FROM payments
     WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01 00:00:00')"
);
$stmt->execute();
$monthCollection = (float) $stmt->fetchColumn();

// --- Dues expiring in the next 7 days --------------------------------------
$stmt = $pdo->prepare(
    "SELECT id, full_name, membership_id, mobile, paid_until FROM members
     WHERE deleted_at IS NULL AND status = 'approved' AND is_suspended = 0
       AND paid_until BETWEEN ? AND DATE_ADD(?, INTERVAL 7 DAY)
     ORDER BY paid_until ASC"
);
$stmt->execute([$today, $today]);
$expiring = $stmt->fetchAll();

// --- Collections chart: last 12 months -------------------------------------
$chartLabels = [];
$chartData   = [];
$cursor      = new DateTimeImmutable('first day of this month -11 months');

for ($i = 0; $i < 12; $i++) {
    $key           = $cursor->format('Y-m');
    $chartLabels[] = $cursor->format('M Y');
    $chartData[$key] = 0;
    $cursor        = $cursor->modify('+1 month');
}

$stmt = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, SUM(amount) AS total
     FROM payments
     WHERE created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), '%Y-%m-01 00:00:00')
     GROUP BY ym ORDER BY ym"
);

foreach ($stmt->fetchAll() as $row) {
    if (isset($chartData[$row['ym']])) {
        $chartData[$row['ym']] = (float) $row['total'];
    }
}

$chartValues = array_values($chartData);

// --- Birthdays -------------------------------------------------------------
$stmt = $pdo->prepare(
    "SELECT id, full_name, membership_id, mobile, dob FROM members
     WHERE deleted_at IS NULL AND status = 'approved'
       AND MONTH(dob) = MONTH(?) AND DAY(dob) = DAY(?)"
);
$stmt->execute([$today, $today]);
$birthdaysToday = $stmt->fetchAll();

// Birthdays in the next 7 days (excluding today): computed in PHP so the
// list works across a year boundary.
$allDob = $pdo->query(
    "SELECT id, full_name, membership_id, mobile, dob FROM members
     WHERE deleted_at IS NULL AND status = 'approved' AND dob IS NOT NULL"
)->fetchAll();

$birthdaysWeek = [];
$base          = new DateTimeImmutable($today);

foreach ($allDob as $row) {
    $dob = DateTimeImmutable::createFromFormat('Y-m-d', $row['dob']);

    if ($dob === false) {
        continue;
    }

    $next = $dob->setDate((int) $base->format('Y'), (int) $dob->format('m'), (int) $dob->format('d'));

    if ($next < $base) {
        $next = $next->modify('+1 year');
    }

    $diff = (int) $base->diff($next)->days;

    if ($diff >= 1 && $diff <= 7) {
        $row['birthday_date'] = $next->format('Y-m-d');
        $birthdaysWeek[]      = $row;
    }
}

usort($birthdaysWeek, static fn ($a, $b) => strcmp($a['birthday_date'], $b['birthday_date']));

// --- Recent activity + pending applications ---------------------------------
$activity = $pdo->query(
    "SELECT l.*, a.name AS admin_name FROM activity_logs l
     LEFT JOIN admins a ON a.id = l.admin_id
     ORDER BY l.created_at DESC LIMIT 10"
)->fetchAll();

$pending = $pdo->query(
    "SELECT id, full_name, membership_id, mobile, plan, created_at FROM members
     WHERE deleted_at IS NULL AND status = 'pending'
     ORDER BY created_at ASC LIMIT 10"
)->fetchAll();

$page_title = 'Dashboard';
require __DIR__ . '/../../includes/admin_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-4 col-xl-2">
        <div class="stat-card"><div class="stat-number"><?= e($totalMembers) ?></div><div class="stat-label">Total Members</div></div>
    </div>
    <div class="col-6 col-lg-4 col-xl-2">
        <div class="stat-card"><div class="stat-number"><?= e($activeCount) ?></div><div class="stat-label">Active Members</div></div>
    </div>
    <div class="col-6 col-lg-4 col-xl-2">
        <div class="stat-card"><div class="stat-number"><?= e($inactiveCount) ?></div><div class="stat-label">Inactive / Expired</div></div>
    </div>
    <div class="col-6 col-lg-4 col-xl-2">
        <div class="stat-card"><div class="stat-number"><?= e($pendingCount) ?></div><div class="stat-label">Pending Applications</div></div>
    </div>
    <div class="col-6 col-lg-4 col-xl-2">
        <div class="stat-card"><div class="stat-number"><?= e(money($monthCollection)) ?></div><div class="stat-label">Collected This Month</div></div>
    </div>
    <div class="col-6 col-lg-4 col-xl-2">
        <div class="stat-card"><div class="stat-number"><?= e(count($expiring)) ?></div><div class="stat-label">Dues Expiring in 7 Days</div></div>
    </div>
</div>

<?php if ($suspendedCount > 0): ?>
    <div class="alert alert-warning" role="alert">
        <?= e($suspendedCount) ?> member(s) currently suspended.
        <a href="/admin/members.php?filter=suspended" class="alert-link">View suspended members</a>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white"><h2 class="h5 mb-0">Monthly Collections — Last 12 Months</h2></div>
            <div class="card-body"><canvas id="collectionsChart" height="220"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white"><h2 class="h5 mb-0">Birthdays</h2></div>
            <div class="card-body">
                <h3 class="h6">Today</h3>
                <?php if ($birthdaysToday === []): ?>
                    <p class="text-muted">No birthdays today.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush mb-3">
                        <?php foreach ($birthdaysToday as $m): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span><?= e($m['full_name']) ?> <small class="text-muted">(<?= e($m['membership_id'] ?? '—') ?>)</small></span>
                                <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
                                   href="<?= e(wa_link($m['mobile'], 'Happy Birthday ' . $m['full_name'] . '! Wishing you health and happiness from Jhang Elite Club.')) ?>">WhatsApp</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <h3 class="h6">This Week</h3>
                <?php if ($birthdaysWeek === []): ?>
                    <p class="text-muted mb-0">No birthdays in the next 7 days.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($birthdaysWeek as $m): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span><?= e($m['full_name']) ?> <small class="text-muted"><?= e(fmt_date($m['birthday_date'])) ?></small></span>
                                <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
                                   href="<?= e(wa_link($m['mobile'], 'Happy Birthday ' . $m['full_name'] . '! Wishing you health and happiness from Jhang Elite Club.')) ?>">WhatsApp</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0">Pending Applications</h2>
                <a href="/admin/members.php?filter=pending" class="btn btn-sm btn-navy">View All</a>
            </div>
            <div class="card-body">
                <?php if ($pending === []): ?>
                    <p class="text-muted mb-0">No pending applications.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Name</th><th>Plan</th><th>Applied</th><th></th></tr></thead>
                            <tbody>
                                <?php foreach ($pending as $m): ?>
                                    <tr>
                                        <td><?= e($m['full_name']) ?><br><small class="text-muted"><?= e($m['mobile']) ?></small></td>
                                        <td><?= e(plan_label($m['plan'])) ?></td>
                                        <td><?= e(fmt_date($m['created_at'])) ?></td>
                                        <td><a href="/admin/member_view.php?id=<?= (int) $m['id'] ?>" class="btn btn-sm btn-gold">Review</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0">Dues Expiring in 7 Days</h2>
                <a href="/admin/reports.php?report=defaulters" class="btn btn-sm btn-navy">Defaulters</a>
            </div>
            <div class="card-body">
                <?php if ($expiring === []): ?>
                    <p class="text-muted mb-0">No memberships expiring in the next 7 days.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Name</th><th>ID</th><th>Paid Until</th><th></th></tr></thead>
                            <tbody>
                                <?php foreach ($expiring as $m): ?>
                                    <tr>
                                        <td><?= e($m['full_name']) ?></td>
                                        <td><?= e($m['membership_id'] ?? '—') ?></td>
                                        <td><?= e(fmt_date($m['paid_until'])) ?></td>
                                        <td><a href="/admin/collect_payment.php?member_id=<?= (int) $m['id'] ?>" class="btn btn-sm btn-gold">Collect</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0">Recent Activity</h2>
        <a href="/admin/activity_log.php" class="btn btn-sm btn-navy">Full Log</a>
    </div>
    <div class="card-body">
        <?php if ($activity === []): ?>
            <p class="text-muted mb-0">No activity recorded yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Entity</th></tr></thead>
                    <tbody>
                        <?php foreach ($activity as $row): ?>
                            <tr>
                                <td><?= e($row['created_at']) ?></td>
                                <td><?= e($row['admin_name'] ?? 'System') ?></td>
                                <td><?= e($row['action']) ?></td>
                                <td><?= e($row['entity'] ?? '—') ?><?= $row['entity_id'] ? ' #' . (int) $row['entity_id'] : '' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    var ctx = document.getElementById('collectionsChart');
    if (!ctx || typeof Chart === 'undefined') { return; }
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Collections (Rs.)',
                data: <?= json_encode($chartValues) ?>,
                backgroundColor: '#C9A227',
                borderColor: '#0B1F3A',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return 'Rs. ' + v.toLocaleString(); } } } }
        }
    });
})();
</script>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
