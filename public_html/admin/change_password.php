<?php
/**
 * Jhang Elite Club — Admin: change_password.php
 *
 * Forced password change (first login) and voluntary change.
 * Requires a logged-in admin; verifies the current password,
 * enforces a minimum length of 8 characters and clears the
 * must_change_password flag on success.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$admin  = current_admin();
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([(int) $admin['id']]);
    $row = $stmt->fetch();

    if ($row === false || !password_verify($current, $row['password_hash'])) {
        $errors[] = 'Your current password is incorrect.';
    }

    if (strlen($new) < 8) {
        $errors[] = 'The new password must be at least 8 characters long.';
    }

    if ($new !== $confirm) {
        $errors[] = 'The new password and its confirmation do not match.';
    }

    if ($new !== '' && $row !== false && password_verify($new, $row['password_hash'])) {
        $errors[] = 'The new password must be different from the current password.';
    }

    if ($errors === []) {
        $stmt = db()->prepare(
            'UPDATE admins SET password_hash = ?, must_change_password = 0 WHERE id = ?'
        );
        $stmt->execute([password_hash($new, PASSWORD_DEFAULT), (int) $admin['id']]);
        log_activity((int) $admin['id'], 'admin.password_changed', 'admin', (int) $admin['id']);
        $success = 'Your password has been changed.';
    }
}

$page_title = 'Change Password';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($success !== ''): ?>
    <div class="alert alert-success" role="alert">
        <?= e($success) ?> <a href="/admin/dashboard.php" class="alert-link">Go to the Dashboard</a>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if (!empty($admin['must_change_password'])): ?>
    <div class="alert alert-warning" role="alert">
        Please change your temporary password before continuing.
    </div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 560px;">
    <div class="card-body p-4">
        <form method="post" action="/admin/change_password.php" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="current_password" class="form-label">Current Password</label>
                <input type="password" class="form-control" id="current_password" name="current_password"
                       required autocomplete="current-password" autofocus>
            </div>
            <div class="mb-3">
                <label for="new_password" class="form-label">New Password</label>
                <input type="password" class="form-control" id="new_password" name="new_password"
                       required minlength="8" autocomplete="new-password">
                <div class="form-text">At least 8 characters.</div>
            </div>
            <div class="mb-3">
                <label for="confirm_password" class="form-label">Confirm New Password</label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                       required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-gold">Change Password</button>
            <a href="/admin/dashboard.php" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
