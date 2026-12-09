<?php
/**
 * Jhang Elite Club — Admin: member_edit.php
 *
 * Edit a member's personal details and plan. Membership ID,
 * verify token and paid_until are never edited here — paid_until
 * changes only through payments.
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
$id    = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM members WHERE id = ? AND deleted_at IS NULL');
$stmt->execute([$id]);
$member = $stmt->fetch();

if ($member === false) {
    http_response_code(404);
    $page_title = 'Member Not Found';
    require __DIR__ . '/../../includes/admin_header.php';
    echo '<div class="alert alert-danger">Member not found. <a href="/admin/members.php">Back to members</a></div>';
    require __DIR__ . '/../../includes/admin_footer.php';
    exit;
}

$errors = [];
$values = [
    'full_name'     => $member['full_name'],
    'guardian_name' => $member['guardian_name'] ?? '',
    'mobile'        => $member['mobile'],
    'cnic_last4'    => $member['cnic_last4'],
    'dob'           => $member['dob'],
    'gender'        => $member['gender'] ?? '',
    'email'         => $member['email'] ?? '',
    'address'       => $member['address'] ?? '',
    'plan'          => $member['plan'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $values = [
        'full_name'     => trim($_POST['full_name'] ?? ''),
        'guardian_name' => trim($_POST['guardian_name'] ?? ''),
        'mobile'        => preg_replace('/\D+/', '', $_POST['mobile'] ?? ''),
        'cnic_last4'    => trim($_POST['cnic_last4'] ?? ''),
        'dob'           => trim($_POST['dob'] ?? ''),
        'gender'        => $_POST['gender'] ?? '',
        'email'         => trim($_POST['email'] ?? ''),
        'address'       => trim($_POST['address'] ?? ''),
        'plan'          => $_POST['plan'] ?? 'three',
    ];

    if ($values['full_name'] === '') {
        $errors[] = 'Full name is required.';
    }

    if (!preg_match('/^03\d{9}$/', $values['mobile'])) {
        $errors[] = 'Mobile must be an 11-digit Pakistani number starting with 03.';
    }

    if (!preg_match('/^\d{4}$/', $values['cnic_last4'])) {
        $errors[] = 'CNIC last 4 must be exactly 4 digits.';
    }

    $dobObj = DateTimeImmutable::createFromFormat('Y-m-d', $values['dob']);

    if ($dobObj === false || $dobObj->format('Y-m-d') !== $values['dob'] || $dobObj > new DateTimeImmutable(today())) {
        $errors[] = 'Please enter a valid date of birth in the past.';
    }

    if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (!in_array($values['gender'], ['Male', 'Female', 'Other', ''], true)) {
        $errors[] = 'Please choose a valid gender.';
    }

    if (!in_array($values['plan'], ['three', 'six', 'yearly'], true)) {
        $errors[] = 'Please choose a valid plan.';
    }

    if ($errors === []) {
        // Mobile must stay unique across members (excluding this one).
        $check = $pdo->prepare('SELECT id FROM members WHERE mobile = ? AND id <> ? AND deleted_at IS NULL');
        $check->execute([$values['mobile'], $id]);

        if ($check->fetch() !== false) {
            $errors[] = 'That mobile number already belongs to another member.';
        }
    }

    if ($errors === []) {
        $upd = $pdo->prepare(
            'UPDATE members SET full_name = ?, guardian_name = ?, mobile = ?, cnic_last4 = ?,
             dob = ?, gender = ?, email = ?, address = ?, plan = ? WHERE id = ?'
        );
        $upd->execute([
            $values['full_name'],
            $values['guardian_name'] !== '' ? $values['guardian_name'] : null,
            $values['mobile'],
            $values['cnic_last4'],
            $values['dob'],
            $values['gender'] !== '' ? $values['gender'] : null,
            $values['email'] !== '' ? $values['email'] : null,
            $values['address'] !== '' ? $values['address'] : null,
            $values['plan'],
            $id,
        ]);
        log_activity((int) $admin['id'], 'member.updated', 'member', $id, [
            'full_name' => $values['full_name'],
            'mobile'    => $values['mobile'],
            'plan'      => $values['plan'],
        ]);
        $_SESSION['flash'] = 'Member updated.';
        redirect('/admin/member_view.php?id=' . $id);
    }
}

$page_title = 'Edit Member: ' . $member['full_name'];
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 720px;">
    <div class="card-body p-4">
        <form method="post" action="/admin/member_edit.php?id=<?= (int) $id ?>" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="full_name" class="form-label">Full Name *</label>
                    <input type="text" class="form-control" id="full_name" name="full_name" required maxlength="100" value="<?= e($values['full_name']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="guardian_name" class="form-label">Guardian Name</label>
                    <input type="text" class="form-control" id="guardian_name" name="guardian_name" maxlength="100" value="<?= e($values['guardian_name']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="mobile" class="form-label">Mobile *</label>
                    <input type="tel" class="form-control" id="mobile" name="mobile" required pattern="03[0-9]{9}" value="<?= e($values['mobile']) ?>">
                    <div class="form-text">11 digits, starting with 03.</div>
                </div>
                <div class="col-md-6">
                    <label for="cnic_last4" class="form-label">CNIC Last 4 Digits *</label>
                    <input type="text" class="form-control" id="cnic_last4" name="cnic_last4" required pattern="[0-9]{4}" maxlength="4" value="<?= e($values['cnic_last4']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="dob" class="form-label">Date of Birth *</label>
                    <input type="date" class="form-control" id="dob" name="dob" required value="<?= e($values['dob']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="gender" class="form-label">Gender</label>
                    <select class="form-select" id="gender" name="gender">
                        <option value="">—</option>
                        <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                            <option value="<?= e($g) ?>"<?= $values['gender'] === $g ? ' selected' : '' ?>><?= e($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email" maxlength="150" value="<?= e($values['email']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="plan" class="form-label">Plan</label>
                    <select class="form-select" id="plan" name="plan">
                        <option value="three"<?= $values['plan'] === 'three' ? ' selected' : '' ?>>3 Months — <?= e(money(plan_price('three'))) ?></option>
                        <option value="six"<?= $values['plan'] === 'six' ? ' selected' : '' ?>>6 Months — <?= e(money(plan_price('six'))) ?></option>
                        <option value="yearly"<?= $values['plan'] === 'yearly' ? ' selected' : '' ?>>Yearly — <?= e(money(plan_price('yearly'))) ?></option>
                    </select>
                </div>
                <div class="col-12">
                    <label for="address" class="form-label">Address</label>
                    <textarea class="form-control" id="address" name="address" rows="2" maxlength="255"><?= e($values['address']) ?></textarea>
                </div>
            </div>
            <p class="text-muted small mt-3 mb-0">Membership ID, verification token and paid_until cannot be changed here.</p>
            <div class="mt-3 d-flex gap-2">
                <button type="submit" class="btn btn-gold">Save Changes</button>
                <a href="/admin/member_view.php?id=<?= (int) $id ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
