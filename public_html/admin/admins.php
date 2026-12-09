<?php
/**
 * Jhang Elite Club — Admin: admins.php (Super Admin only)
 *
 * List admin accounts, create new admins, activate / deactivate
 * accounts and reset passwords (temporary password, forced change
 * on next login). The last super admin can never be deactivated,
 * and an admin cannot deactivate their own account.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_super_admin();

$admin = current_admin();
$pdo   = db();

$flash      = $_SESSION['flash'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_error']);

$errors = [];
$values = ['name' => '', 'username' => '', 'email' => '', 'role' => 'staff'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';
    $aid    = (int) ($_POST['admin_id'] ?? 0);

    try {
        if ($action === 'create') {
            $values = [
                'name'     => trim($_POST['name'] ?? ''),
                'username' => trim($_POST['username'] ?? ''),
                'email'    => trim($_POST['email'] ?? ''),
                'role'     => $_POST['role'] ?? 'staff',
            ];
            $password = $_POST['password'] ?? '';

            if ($values['name'] === '') {
                $errors[] = 'Name is required.';
            }

            if (!preg_match('/^[A-Za-z0-9_]{3,50}$/', $values['username'])) {
                $errors[] = 'Username must be 3–50 characters: letters, numbers and underscores only.';
            }

            if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            }

            if (!in_array($values['role'], ['super_admin', 'staff'], true)) {
                $errors[] = 'Please choose a valid role.';
            }

            if (strlen($password) < 8) {
                $errors[] = 'The password must be at least 8 characters long.';
            }

            if ($errors === []) {
                $check = $pdo->prepare('SELECT id FROM admins WHERE username = ? OR email = ?');
                $check->execute([$values['username'], $values['email']]);

                if ($check->fetch() !== false) {
                    $errors[] = 'That username or email is already in use.';
                }
            }

            if ($errors === []) {
                $ins = $pdo->prepare(
                    'INSERT INTO admins (name, username, email, password_hash, role, is_active, must_change_password)
                     VALUES (?, ?, ?, ?, ?, 1, 1)'
                );
                $ins->execute([
                    $values['name'],
                    $values['username'],
                    $values['email'],
                    password_hash($password, PASSWORD_DEFAULT),
                    $values['role'],
                ]);
                $newId = (int) $pdo->lastInsertId();
                log_activity((int) $admin['id'], 'admin.created', 'admin', $newId, ['username' => $values['username']]);
                $_SESSION['flash'] = 'Admin account created for ' . $values['username'] . '. They must change the password on first login.';
                redirect('/admin/admins.php');
            }
        } elseif ($action === 'toggle_active' && $aid > 0) {
            if ($aid === (int) $admin['id']) {
                throw new Exception('You cannot deactivate your own account.');
            }

            $stmt = $pdo->prepare('SELECT role, is_active FROM admins WHERE id = ?');
            $stmt->execute([$aid]);
            $target = $stmt->fetch();

            if ($target === false) {
                throw new Exception('Admin not found.');
            }

            if ($target['role'] === 'super_admin' && (int) $target['is_active'] === 1) {
                $count = (int) $pdo->query(
                    "SELECT COUNT(*) FROM admins WHERE role = 'super_admin' AND is_active = 1"
                )->fetchColumn();

                if ($count <= 1) {
                    throw new Exception('You cannot deactivate the last super admin.');
                }
            }

            $upd = $pdo->prepare('UPDATE admins SET is_active = 1 - is_active WHERE id = ?');
            $upd->execute([$aid]);
            log_activity((int) $admin['id'], 'admin.toggled', 'admin', $aid);
            $_SESSION['flash'] = 'Admin status updated.';
            redirect('/admin/admins.php');
        } elseif ($action === 'reset_password' && $aid > 0) {
            $temp = bin2hex(random_bytes(6)); // 12-character temporary password.
            $upd  = $pdo->prepare(
                'UPDATE admins SET password_hash = ?, must_change_password = 1 WHERE id = ?'
            );
            $upd->execute([password_hash($temp, PASSWORD_DEFAULT), $aid]);
            log_activity((int) $admin['id'], 'admin.password_reset', 'admin', $aid);
            // Shown once, on this page only — share it with the admin securely.
            $_SESSION['flash'] = 'Temporary password for admin #' . $aid . ': ' . $temp
                . ' — they will be forced to change it on next login. Copy it now; it will not be shown again.';
            redirect('/admin/admins.php');
        } else {
            throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        $_SESSION['flash_error'] = $e->getMessage();
        redirect('/admin/admins.php');
    }
}

$admins = $pdo->query(
    'SELECT id, name, username, email, role, is_active, must_change_password, last_login, created_at
     FROM admins ORDER BY created_at ASC'
)->fetchAll();

$page_title = 'Admins';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($flash !== ''): ?><div class="alert alert-success" role="alert"><?= e($flash) ?></div><?php endif; ?>
<?php if ($flashError !== ''): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white"><h2 class="h6 mb-0">Admin Accounts</h2></div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Last Login</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($admins as $a): ?>
                    <tr>
                        <td><?= e($a['name']) ?><?= !empty($a['must_change_password']) ? ' <span class="badge bg-warning text-dark">Must change password</span>' : '' ?></td>
                        <td><?= e($a['username']) ?></td>
                        <td><?= e($a['email']) ?></td>
                        <td><?= e($a['role'] === 'super_admin' ? 'Super Admin' : 'Staff') ?></td>
                        <td><?= $a['is_active'] ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-inactive">Inactive</span>' ?></td>
                        <td><?= e($a['last_login'] ?? 'Never') ?></td>
                        <td class="text-nowrap">
                            <?php if ((int) $a['id'] !== (int) $admin['id']): ?>
                                <form method="post" action="/admin/admins.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $a['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="/admin/admins.php" class="d-inline"
                                  onsubmit="return confirm('Reset this admin password to a new temporary password?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-warning">Reset Password</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card shadow-sm" style="max-width: 640px;">
    <div class="card-header bg-white"><h2 class="h6 mb-0">Create Admin</h2></div>
    <div class="card-body">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="/admin/admins.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="form-label">Name *</label>
                    <input type="text" class="form-control" id="name" name="name" required maxlength="100" value="<?= e($values['name']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="username" class="form-label">Username *</label>
                    <input type="text" class="form-control" id="username" name="username" required maxlength="50" value="<?= e($values['username']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">Email *</label>
                    <input type="email" class="form-control" id="email" name="email" required maxlength="150" value="<?= e($values['email']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="role" class="form-label">Role *</label>
                    <select class="form-select" id="role" name="role">
                        <option value="staff"<?= $values['role'] === 'staff' ? ' selected' : '' ?>>Staff</option>
                        <option value="super_admin"<?= $values['role'] === 'super_admin' ? ' selected' : '' ?>>Super Admin</option>
                    </select>
                </div>
                <div class="col-12">
                    <label for="password" class="form-label">Password *</label>
                    <input type="password" class="form-control" id="password" name="password" required minlength="8" autocomplete="new-password">
                    <div class="form-text">At least 8 characters. The new admin must change it on first login.</div>
                </div>
            </div>
            <button type="submit" class="btn btn-gold mt-3">Create Admin</button>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
