<?php
/**
 * Jhang Elite Club — Admin: activity_log.php
 *
 * Paginated admin audit trail, filterable by admin and action.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$pdo = db();

$adminFilter  = (int) ($_GET['admin_id'] ?? 0);
$actionFilter = trim($_GET['action'] ?? '');

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$where  = ['1 = 1'];
$params = [];

if ($adminFilter > 0) {
    $where[]  = 'l.admin_id = ?';
    $params[] = $adminFilter;
}

if ($actionFilter !== '') {
    $where[]  = 'l.action = ?';
    $params[] = $actionFilter;
}

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM activity_logs l WHERE ' . implode(' AND ', $where));
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare(
    'SELECT l.*, a.name AS admin_name FROM activity_logs l
     LEFT JOIN admins a ON a.id = l.admin_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY l.created_at DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$adminList = $pdo->query('SELECT id, name FROM admins ORDER BY name ASC')->fetchAll();
$actions   = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);

function page_url(int $pageNo, int $adminId, string $action): string
{
    return '/admin/activity_log.php?page=' . $pageNo
        . '&admin_id=' . $adminId . '&action=' . urlencode($action);
}

$page_title = 'Activity Log';
require __DIR__ . '/../../includes/admin_header.php';
?>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="/admin/activity_log.php" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="admin_id" class="form-label">Admin</label>
                <select class="form-select" id="admin_id" name="admin_id">
                    <option value="0">All admins</option>
                    <?php foreach ($adminList as $a): ?>
                        <option value="<?= (int) $a['id'] ?>"<?= $adminFilter === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label for="action" class="form-label">Action</label>
                <select class="form-select" id="action" name="action">
                    <option value="">All actions</option>
                    <?php foreach ($actions as $a): ?>
                        <option value="<?= e($a) ?>"<?= $actionFilter === $a ? ' selected' : '' ?>><?= e($a) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-navy">Filter</button>
                <a href="/admin/activity_log.php" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>
</div>

<p class="text-muted"><?= e($total) ?> log entr<?= $total === 1 ? 'y' : 'ies' ?>.</p>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
                <?php if ($logs === []): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No activity matches the current filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $row): ?>
                        <tr>
                            <td><?= e($row['created_at']) ?></td>
                            <td><?= e($row['admin_name'] ?? 'System') ?></td>
                            <td><code><?= e($row['action']) ?></code></td>
                            <td><?= e($row['entity'] ?? '—') ?><?= $row['entity_id'] ? ' #' . (int) $row['entity_id'] : '' ?></td>
                            <td>
                                <?php if (!empty($row['details'])): ?>
                                    <?php $details = json_decode($row['details'], true); ?>
                                    <small><?= e(is_array($details) ? json_encode($details) : $row['details']) ?></small>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <nav aria-label="Activity log pages" class="mt-3">
        <ul class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item<?= $i === $page ? ' active' : '' ?>">
                    <a class="page-link" href="<?= e(page_url($i, $adminFilter, $actionFilter)) ?>"><?= e($i) ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
