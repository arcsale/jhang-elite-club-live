<?php
/**
 * Jhang Elite Club — Admin: members.php
 *
 * Searchable, filterable member list with pagination and CSV export.
 * The display status comes from member_status(); the status filter
 * maps to the stored status plus paid_until logic, applied in PHP
 * because Active/Inactive depend on the grace period.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$pdo = db();

$search = trim($_GET['search'] ?? '');
$filter = strtolower(trim($_GET['filter'] ?? ''));
$allowedFilters = ['active', 'inactive', 'pending', 'suspended', 'rejected'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = '';
}

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

// --- Base query: search + a coarse DB-level status hint --------------------
$where  = ['deleted_at IS NULL'];
$params = [];

if ($search !== '') {
    $where[]  = '(full_name LIKE ? OR mobile LIKE ? OR membership_id LIKE ? OR cnic_last4 LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($filter === 'pending') {
    $where[] = "status = 'pending'";
} elseif ($filter === 'rejected') {
    $where[] = "status = 'rejected'";
} elseif ($filter === 'suspended') {
    $where[] = "status = 'approved' AND is_suspended = 1";
} elseif ($filter === 'active' || $filter === 'inactive') {
    $where[] = "status = 'approved' AND is_suspended = 0";
}

$sql = 'SELECT * FROM members WHERE ' . implode(' AND ', $where) . ' ORDER BY full_name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// --- Fine status filter in PHP (grace period aware) -------------------------
if ($filter === 'active' || $filter === 'inactive') {
    $want = $filter === 'active' ? 'Active' : 'Inactive';
    $rows = array_values(array_filter($rows, static fn ($r) => member_status($r) === $want));
}

$total      = count($rows);
$totalPages = max(1, (int) ceil($total / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$members = array_slice($rows, ($page - 1) * $perPage, $perPage);

// --- CSV export (same filters, all rows) ------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'members-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Membership ID', 'Name', 'Guardian', 'Mobile', 'CNIC Last 4', 'DOB', 'Gender', 'Email', 'Address', 'Plan', 'Status', 'Joined', 'Paid Until']);

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['membership_id'] ?? '',
            $r['full_name'],
            $r['guardian_name'] ?? '',
            $r['mobile'],
            $r['cnic_last4'],
            $r['dob'],
            $r['gender'] ?? '',
            $r['email'] ?? '',
            $r['address'] ?? '',
            plan_label($r['plan']),
            member_status($r),
            $r['joined_at'] ?? '',
            $r['paid_until'] ?? '',
        ]);
    }

    fclose($out);
    exit;
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'Active'    => 'badge-active',
        'Pending'   => 'badge-pending',
        'Suspended' => 'badge-suspended',
        default     => 'badge-inactive',
    };
}

function page_url(int $pageNo, string $search, string $filter): string
{
    return '/admin/members.php?page=' . $pageNo
        . '&search=' . urlencode($search)
        . '&filter=' . urlencode($filter);
}

$page_title = 'Members';
require __DIR__ . '/../../includes/admin_header.php';
?>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="/admin/members.php" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="search" class="form-label">Search</label>
                <input type="search" class="form-control" id="search" name="search" placeholder="Name, mobile, membership ID or CNIC last 4"
                       value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <label for="filter" class="form-label">Status</label>
                <select class="form-select" id="filter" name="filter">
                    <option value="">All statuses</option>
                    <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'pending' => 'Pending', 'suspended' => 'Suspended', 'rejected' => 'Rejected'] as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $filter === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-navy">Search</button>
                <a href="/admin/members.php" class="btn btn-outline-secondary">Clear</a>
                <a href="/admin/members.php?<?= e(http_build_query(['search' => $search, 'filter' => $filter, 'export' => 'csv'])) ?>" class="btn btn-gold">Export CSV</a>
            </div>
        </form>
    </div>
</div>

<p class="text-muted"><?= e($total) ?> member(s) found.</p>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>Photo</th><th>Name</th><th>Membership ID</th><th>Mobile</th>
                    <th>Plan</th><th>Paid Until</th><th>Status</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($members === []): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No members match the current search.</td></tr>
                <?php else: ?>
                    <?php foreach ($members as $m): ?>
                        <?php $status = member_status($m); ?>
                        <tr>
                            <td>
                                <img src="/<?= e($m['photo_path']) ?>" alt="Photo of <?= e($m['full_name']) ?>"
                                     width="40" height="53" style="object-fit: cover; border-radius: 4px;"
                                     onerror="this.src='/assets/img/member-placeholder.png'">
                            </td>
                            <td><?= e($m['full_name']) ?></td>
                            <td><?= e($m['membership_id'] ?? '—') ?></td>
                            <td><?= e($m['mobile']) ?></td>
                            <td><?= e(plan_label($m['plan'])) ?></td>
                            <td><?= e(fmt_date($m['paid_until'])) ?></td>
                            <td><span class="badge <?= e(status_badge_class($status)) ?>"><?= e($status) ?></span></td>
                            <td>
                                <a href="/admin/member_view.php?id=<?= (int) $m['id'] ?>" class="btn btn-sm btn-gold">View</a>
                                <a href="/admin/collect_payment.php?member_id=<?= (int) $m['id'] ?>" class="btn btn-sm btn-navy">Collect</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <nav aria-label="Member pages" class="mt-3">
        <ul class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item<?= $i === $page ? ' active' : '' ?>">
                    <a class="page-link" href="<?= e(page_url($i, $search, $filter)) ?>"><?= e($i) ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
