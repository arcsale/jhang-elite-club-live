<?php
/**
 * Jhang Elite Club — Admin: vendor_requests.php
 *
 * Businesses asking to join the club. Review each request, mark
 * it reviewed / approved / rejected. Approving links to the vendor
 * form with the request data prefilled; creating the vendor from
 * there marks the request approved automatically.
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

$statuses = ['new', 'reviewed', 'approved', 'rejected'];
$status   = $_GET['status'] ?? '';

if (!in_array($status, $statuses, true)) {
    $status = '';
}

$flash      = $_SESSION['flash'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';
    $rid    = (int) ($_POST['request_id'] ?? 0);
    $newStatus = $_POST['new_status'] ?? '';

    if ($rid > 0 && in_array($newStatus, ['reviewed', 'approved', 'rejected'], true)) {
        $upd = $pdo->prepare('UPDATE vendor_requests SET status = ? WHERE id = ?');
        $upd->execute([$newStatus, $rid]);
        log_activity((int) $admin['id'], 'vendor_request.' . $newStatus, 'vendor_request', $rid);
        $_SESSION['flash'] = 'Request marked as ' . $newStatus . '.';
    } else {
        $_SESSION['flash_error'] = 'Invalid request or status.';
    }

    redirect('/admin/vendor_requests.php' . ($status !== '' ? '?status=' . urlencode($status) : ''));
}

$where  = [];
$params = [];

if ($status !== '') {
    $where[]  = 'status = ?';
    $params[] = $status;
}

$sql = 'SELECT * FROM vendor_requests';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Counts per status for the filter tabs.
$counts = [];
foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM vendor_requests GROUP BY status')->fetchAll() as $row) {
    $counts[$row['status']] = (int) $row['c'];
}

$viewId  = (int) ($_GET['id'] ?? 0);
$viewReq = null;

if ($viewId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM vendor_requests WHERE id = ?');
    $stmt->execute([$viewId]);
    $viewReq = $stmt->fetch() ?: null;
}

$page_title = 'Vendor Requests';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($flash !== ''): ?><div class="alert alert-success" role="alert"><?= e($flash) ?></div><?php endif; ?>
<?php if ($flashError !== ''): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>

<div class="mb-3 d-flex flex-wrap gap-2">
    <a href="/admin/vendor_requests.php" class="btn btn-sm <?= $status === '' ? 'btn-navy' : 'btn-outline-secondary' ?>">All (<?= e(array_sum($counts)) ?>)</a>
    <?php foreach ($statuses as $s): ?>
        <a href="/admin/vendor_requests.php?status=<?= e($s) ?>" class="btn btn-sm <?= $status === $s ? 'btn-navy' : 'btn-outline-secondary' ?>">
            <?= e(ucfirst($s)) ?> (<?= e($counts[$s] ?? 0) ?>)
        </a>
    <?php endforeach; ?>
</div>

<?php if ($viewReq !== null): ?>
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Request Details — <?= e($viewReq['business_name']) ?></h2></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Business</dt><dd class="col-sm-9"><?= e($viewReq['business_name']) ?></dd>
                <dt class="col-sm-3">Contact person</dt><dd class="col-sm-9"><?= e($viewReq['contact_person'] ?? '—') ?></dd>
                <dt class="col-sm-3">Phone</dt><dd class="col-sm-9"><?= e($viewReq['phone'] ?? '—') ?></dd>
                <dt class="col-sm-3">Category</dt><dd class="col-sm-9"><?= e($viewReq['category'] ?? '—') ?></dd>
                <dt class="col-sm-3">Status</dt><dd class="col-sm-9"><?= e(ucfirst($viewReq['status'])) ?></dd>
                <dt class="col-sm-3">Received</dt><dd class="col-sm-9"><?= e($viewReq['created_at']) ?></dd>
                <dt class="col-sm-3">Message</dt><dd class="col-sm-9"><?= e($viewReq['message'] ?? '—') ?></dd>
            </dl>
            <div class="mt-3 d-flex flex-wrap gap-2">
                <a href="/admin/vendor_edit.php?request_id=<?= (int) $viewReq['id'] ?>" class="btn btn-gold">Create Vendor From This Request</a>
                <a href="/admin/vendor_requests.php" class="btn btn-outline-secondary">Close Details</a>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead><tr><th>Business</th><th>Contact</th><th>Category</th><th>Status</th><th>Received</th><th>Actions</th></tr></thead>
            <tbody>
                <?php if ($requests === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No vendor requests found.</td></tr>
                <?php else: ?>
                    <?php foreach ($requests as $r): ?>
                        <tr>
                            <td><?= e($r['business_name']) ?></td>
                            <td><?= e($r['contact_person'] ?? '—') ?><br><small class="text-muted"><?= e($r['phone'] ?? '') ?></small></td>
                            <td><?= e($r['category'] ?? '—') ?></td>
                            <td><span class="badge <?= $r['status'] === 'new' ? 'badge-pending' : ($r['status'] === 'approved' ? 'badge-active' : ($r['status'] === 'rejected' ? 'badge-suspended' : 'badge-inactive')) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                            <td><?= e(fmt_date($r['created_at'])) ?></td>
                            <td class="text-nowrap">
                                <a href="/admin/vendor_requests.php?id=<?= (int) $r['id'] ?><?= $status !== '' ? '&status=' . e($status) : '' ?>" class="btn btn-sm btn-navy">View</a>
                                <a href="/admin/vendor_edit.php?request_id=<?= (int) $r['id'] ?>" class="btn btn-sm btn-gold">Create Vendor</a>
                                <form method="post" action="/admin/vendor_requests.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="new_status" value="reviewed">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Reviewed</button>
                                </form>
                                <form method="post" action="/admin/vendor_requests.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="new_status" value="rejected">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
