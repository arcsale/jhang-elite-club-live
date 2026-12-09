<?php
/**
 * Jhang Elite Club — Admin: vendors.php
 *
 * Vendor list with search / category / active filters, active
 * toggle, featured flag, sort-order moves and hard delete
 * (vendors have no dependent rows).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/mailer.php';

require_admin();

$admin = current_admin();
$pdo   = db();

$categories = vendor_categories();

$flash      = $_SESSION['flash'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_error']);

// --- POST actions ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';
    $vid    = (int) ($_POST['vendor_id'] ?? 0);

    try {
        if ($action === 'toggle_active' && $vid > 0) {
            $stmt = $pdo->prepare('SELECT id, name, email, discount_text, discount_percent, is_active FROM vendors WHERE id = ?');
            $stmt->execute([$vid]);
            $vendor = $stmt->fetch();

            if ($vendor === false) {
                throw new Exception('Vendor not found.');
            }

            $wasActive = !empty($vendor['is_active']);
            $stmt = $pdo->prepare('UPDATE vendors SET is_active = 1 - is_active WHERE id = ?');
            $stmt->execute([$vid]);
            log_activity((int) $admin['id'], 'vendor.toggled', 'vendor', $vid);
            $flashMsg = 'Vendor status updated.';

            // Greeting email when a vendor is activated (only when an
            // email is on file; no email means no send and no error).
            if (!$wasActive && trim((string) ($vendor['email'] ?? '')) !== '') {
                $discount = $vendor['discount_text'] !== '' && $vendor['discount_text'] !== null
                    ? (string) $vendor['discount_text']
                    : ($vendor['discount_percent'] !== null ? (int) $vendor['discount_percent'] . '% OFF' : 'Member discount');

                try {
                    $sent = send_vendor_greeting_email(trim((string) $vendor['email']), (string) $vendor['name'], $discount);

                    if ($sent['ok']) {
                        log_activity((int) $admin['id'], 'vendor.greeting_email_sent', 'vendor', $vid, ['email' => trim((string) $vendor['email'])]);
                        $flashMsg .= ' A welcome email was sent to the vendor.';
                    } else {
                        log_activity((int) $admin['id'], 'vendor.greeting_email_failed', 'vendor', $vid, ['email' => trim((string) $vendor['email']), 'error' => $sent['error']]);
                        $flashMsg .= ' The welcome email could not be sent.';
                    }
                } catch (Throwable $e) {
                    error_log('JEC vendor greeting email failed for vendor ' . $vid . ': ' . $e->getMessage());
                    log_activity((int) $admin['id'], 'vendor.greeting_email_failed', 'vendor', $vid, ['email' => trim((string) $vendor['email']), 'error' => $e->getMessage()]);
                    $flashMsg .= ' The welcome email could not be sent.';
                }
            }

            $_SESSION['flash'] = $flashMsg;
        } elseif ($action === 'toggle_featured' && $vid > 0) {
            $stmt = $pdo->prepare('UPDATE vendors SET is_featured = 1 - is_featured WHERE id = ?');
            $stmt->execute([$vid]);
            log_activity((int) $admin['id'], 'vendor.featured_toggled', 'vendor', $vid);
            $_SESSION['flash'] = 'Featured flag updated.';
        } elseif ($action === 'delete' && $vid > 0) {
            $stmt = $pdo->prepare('DELETE FROM vendors WHERE id = ?');
            $stmt->execute([$vid]);
            log_activity((int) $admin['id'], 'vendor.deleted', 'vendor', $vid);
            $_SESSION['flash'] = 'Vendor deleted.';
        } elseif (($action === 'move_up' || $action === 'move_down') && $vid > 0) {
            $stmt = $pdo->prepare('SELECT id, sort_order FROM vendors WHERE id = ?');
            $stmt->execute([$vid]);
            $current = $stmt->fetch();

            if ($current !== false) {
                $op    = $action === 'move_up' ? '<' : '>';
                $order = $action === 'move_up' ? 'DESC' : 'ASC';
                $stmt  = $pdo->prepare(
                    "SELECT id, sort_order FROM vendors WHERE sort_order $op ? ORDER BY sort_order $order LIMIT 1"
                );
                $stmt->execute([(int) $current['sort_order']]);
                $neighbour = $stmt->fetch();

                if ($neighbour !== false) {
                    $pdo->beginTransaction();
                    $u = $pdo->prepare('UPDATE vendors SET sort_order = ? WHERE id = ?');
                    $u->execute([(int) $neighbour['sort_order'], (int) $current['id']]);
                    $u->execute([(int) $current['sort_order'], (int) $neighbour['id']]);
                    $pdo->commit();
                    log_activity((int) $admin['id'], 'vendor.reordered', 'vendor', $vid);
                    $_SESSION['flash'] = 'Vendor order updated.';
                }
            }
        } elseif ($action === 'set_order' && $vid > 0) {
            $order = (int) ($_POST['sort_order'] ?? 0);
            $stmt  = $pdo->prepare('UPDATE vendors SET sort_order = ? WHERE id = ?');
            $stmt->execute([$order, $vid]);
            log_activity((int) $admin['id'], 'vendor.reordered', 'vendor', $vid, ['sort_order' => $order]);
            $_SESSION['flash'] = 'Sort order updated.';
        } else {
            throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $_SESSION['flash_error'] = $e->getMessage();
    }

    redirect('/admin/vendors.php');
}

// --- Filters -----------------------------------------------------------------
$search   = trim($_GET['search'] ?? '');
$category = $_GET['category'] ?? '';
$active   = $_GET['active'] ?? '';

if (!in_array($category, $categories, true)) {
    $category = '';
}

if (!in_array($active, ['1', '0'], true)) {
    $active = '';
}

$where  = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[]  = '(name LIKE ? OR city LIKE ? OR phone LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($category !== '') {
    $where[]  = 'category = ?';
    $params[] = $category;
}

if ($active !== '') {
    $where[]  = 'is_active = ?';
    $params[] = (int) $active;
}

$stmt = $pdo->prepare(
    'SELECT * FROM vendors WHERE ' . implode(' AND ', $where) . ' ORDER BY sort_order ASC, name ASC'
);
$stmt->execute($params);
$vendors = $stmt->fetchAll();

$page_title = 'Vendors';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($flash !== ''): ?><div class="alert alert-success" role="alert"><?= e($flash) ?></div><?php endif; ?>
<?php if ($flashError !== ''): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>

<div class="mb-3 d-flex flex-wrap gap-2">
    <a href="/admin/vendor_edit.php" class="btn btn-gold">Add Vendor</a>
    <a href="/admin/vendor_requests.php" class="btn btn-navy">Vendor Requests</a>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="/admin/vendors.php" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label">Search</label>
                <input type="search" class="form-control" id="search" name="search" placeholder="Name, city or phone" value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <label for="category" class="form-label">Category</label>
                <select class="form-select" id="category" name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= e($c) ?>"<?= $category === $c ? ' selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="active" class="form-label">Status</label>
                <select class="form-select" id="active" name="active">
                    <option value="">All</option>
                    <option value="1"<?= $active === '1' ? ' selected' : '' ?>>Active</option>
                    <option value="0"<?= $active === '0' ? ' selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-navy">Filter</button>
                <a href="/admin/vendors.php" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>
</div>

<p class="text-muted"><?= e(count($vendors)) ?> vendor(s).</p>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr><th>Logo</th><th>Name</th><th>Category</th><th>Discount</th><th>Phone</th><th>Order</th><th>Featured</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if ($vendors === []): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No vendors found.</td></tr>
                <?php else: ?>
                    <?php foreach ($vendors as $v): ?>
                        <tr>
                            <td>
                                <?php if (!empty($v['logo_path'])): ?>
                                    <img src="/<?= e($v['logo_path']) ?>" alt="Logo of <?= e($v['name']) ?>" width="48" height="48" style="object-fit: cover; border-radius: 4px;">
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($v['name']) ?><br><small class="text-muted"><?= e($v['city'] ?? '') ?></small></td>
                            <td><?= e($v['category']) ?></td>
                            <td><?= e($v['discount_text'] ?? '—') ?><?= $v['discount_percent'] !== null ? ' (' . (int) $v['discount_percent'] . '%)' : '' ?></td>
                            <td><?= e($v['phone'] ?? '—') ?></td>
                            <td>
                                <form method="post" action="/admin/vendors.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="set_order">
                                    <input type="hidden" name="vendor_id" value="<?= (int) $v['id'] ?>">
                                    <input type="number" name="sort_order" value="<?= (int) $v['sort_order'] ?>" class="form-control form-control-sm d-inline-block" style="width: 64px;" onchange="this.form.submit()">
                                </form>
                                <form method="post" action="/admin/vendors.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="move_up">
                                    <input type="hidden" name="vendor_id" value="<?= (int) $v['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Move up">&uarr;</button>
                                </form>
                                <form method="post" action="/admin/vendors.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="move_down">
                                    <input type="hidden" name="vendor_id" value="<?= (int) $v['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Move down">&darr;</button>
                                </form>
                            </td>
                            <td>
                                <form method="post" action="/admin/vendors.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_featured">
                                    <input type="hidden" name="vendor_id" value="<?= (int) $v['id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $v['is_featured'] ? 'btn-gold' : 'btn-outline-secondary' ?>"><?= $v['is_featured'] ? 'Featured' : 'Not featured' ?></button>
                                </form>
                            </td>
                            <td>
                                <form method="post" action="/admin/vendors.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="vendor_id" value="<?= (int) $v['id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $v['is_active'] ? 'btn-success' : 'btn-outline-secondary' ?>"><?= $v['is_active'] ? 'Active' : 'Inactive' ?></button>
                                </form>
                            </td>
                            <td class="text-nowrap">
                                <a href="/admin/vendor_edit.php?id=<?= (int) $v['id'] ?>" class="btn btn-sm btn-navy">Edit</a>
                                <form method="post" action="/admin/vendors.php" class="d-inline"
                                      onsubmit="return confirm('Delete this vendor permanently?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="vendor_id" value="<?= (int) $v['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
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
