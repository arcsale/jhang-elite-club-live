<?php
/**
 * Jhang Elite Club — Admin: payments.php
 *
 * Payment list with filters by method, date range and a search
 * over member name, membership ID and receipt number.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$pdo = db();

$search   = trim($_GET['search'] ?? '');
$method   = $_GET['method'] ?? '';
$fromDate = trim($_GET['from'] ?? '');
$toDate   = trim($_GET['to'] ?? '');
$methods  = ['Cash', 'JazzCash', 'Easypaisa', 'Bank Transfer'];

if (!in_array($method, $methods, true)) {
    $method = '';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = '';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = '';
}

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$where  = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[]  = '(m.full_name LIKE ? OR m.membership_id LIKE ? OR p.receipt_no LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($method !== '') {
    $where[]  = 'p.method = ?';
    $params[] = $method;
}

if ($fromDate !== '') {
    $where[]  = 'DATE(p.created_at) >= ?';
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $where[]  = 'DATE(p.created_at) <= ?';
    $params[] = $toDate;
}

$countStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM payments p LEFT JOIN members m ON m.id = p.member_id WHERE ' . implode(' AND ', $where)
);
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare(
    'SELECT p.*, m.full_name, m.membership_id, a.name AS collected_by_name
     FROM payments p
     LEFT JOIN members m ON m.id = p.member_id
     LEFT JOIN admins a ON a.id = p.collected_by
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY p.created_at DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$totalStmt = $pdo->prepare(
    'SELECT COALESCE(SUM(amount), 0) FROM payments p LEFT JOIN members m ON m.id = p.member_id WHERE ' . implode(' AND ', $where)
);
$totalStmt->execute($params);
$filteredTotal = (float) $totalStmt->fetchColumn();

function page_url(int $pageNo, array $q): string
{
    $q['page'] = $pageNo;

    return '/admin/payments.php?' . http_build_query($q);
}

$query = ['search' => $search, 'method' => $method, 'from' => $fromDate, 'to' => $toDate];

$page_title = 'Payments';
require __DIR__ . '/../../includes/admin_header.php';
?>

<div class="mb-3 d-flex flex-wrap gap-2">
    <a href="/admin/collect_payment.php" class="btn btn-gold">Collect Payment</a>
    <a href="/admin/reports.php?report=monthly" class="btn btn-navy">Monthly Collection Report</a>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="/admin/payments.php" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label">Search</label>
                <input type="search" class="form-control" id="search" name="search" placeholder="Member name, membership ID or receipt no." value="<?= e($search) ?>">
            </div>
            <div class="col-md-2">
                <label for="method" class="form-label">Method</label>
                <select class="form-select" id="method" name="method">
                    <option value="">All methods</option>
                    <?php foreach ($methods as $m): ?>
                        <option value="<?= e($m) ?>"<?= $method === $m ? ' selected' : '' ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="from" class="form-label">From</label>
                <input type="date" class="form-control" id="from" name="from" value="<?= e($fromDate) ?>">
            </div>
            <div class="col-md-2">
                <label for="to" class="form-label">To</label>
                <input type="date" class="form-control" id="to" name="to" value="<?= e($toDate) ?>">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-navy">Filter</button>
                <a href="/admin/payments.php" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>
</div>

<p class="text-muted"><?= e($total) ?> payment(s) — total <?= e(money($filteredTotal)) ?> for the current filter.</p>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr><th>Receipt</th><th>Member</th><th>Plan</th><th>Months</th><th>Amount</th><th>Physical Card</th><th>Method</th><th>Reference</th><th>Collected By</th><th>Date</th><th></th></tr>
            </thead>
            <tbody>
                <?php if ($payments === []): ?>
                    <tr><td colspan="11" class="text-center text-muted py-4">No payments match the current filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><?= e($p['receipt_no']) ?></td>
                            <td><?= e($p['full_name'] ?? '—') ?><br><small class="text-muted"><?= e($p['membership_id'] ?? '') ?></small></td>
                            <td><?= e(plan_label($p['plan'])) ?></td>
                            <td><?= e($p['months']) ?></td>
                            <td><?= e(money($p['amount'])) ?></td>
                            <td><?php if (!empty($p['physical_card'])): ?><span class="badge bg-warning text-dark">Yes — <?= e(money(physical_card_fee())) ?></span><?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
                            <td><?= e($p['method']) ?></td>
                            <td><?= e($p['reference_no'] ?? '—') ?></td>
                            <td><?= e($p['collected_by_name'] ?? '—') ?></td>
                            <td><?= e(fmt_date($p['created_at'])) ?></td>
                            <td><a href="/admin/receipt.php?id=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-primary">Receipt</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <nav aria-label="Payment pages" class="mt-3">
        <ul class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item<?= $i === $page ? ' active' : '' ?>">
                    <a class="page-link" href="<?= e(page_url($i, $query)) ?>"><?= e($i) ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
