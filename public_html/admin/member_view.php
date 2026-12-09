<?php
/**
 * Jhang Elite Club — Admin: member_view.php
 *
 * Full member profile: details, payment screenshot, approval /
 * rejection, suspend / reactivate, soft delete, photo replacement,
 * QR token regeneration, payment history, card info and receipt links.
 *
 * Approval is transactional: membership ID is issued, the member is
 * approved, the payment is recorded and paid_until is set in one
 * transaction, so a failure rolls everything back.
 *
 * After a first approval, a welcome email is sent when the member
 * has an email address. Sending happens after the transaction
 * commits and never blocks the approval: a failure is logged and
 * noted on the page, and the approval still stands.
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
$id    = (int) ($_GET['id'] ?? 0);

/**
 * Work out the paid period for a payment of $months months.
 * Extends from the day after the current paid_until when the member
 * is still paid up, otherwise starts today. Returns [from, to].
 */
function jec_period(?string $paidUntil, string $today, int $months): array
{
    if (!empty($paidUntil) && $paidUntil >= $today) {
        $from = (new DateTimeImmutable($paidUntil))->modify('+1 day');
    } else {
        $from = new DateTimeImmutable($today);
    }

    $to = $from->modify('+' . $months . ' months')->modify('-1 day');

    return [$from->format('Y-m-d'), $to->format('Y-m-d')];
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

$flash       = $_SESSION['flash'] ?? '';
$flashError  = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_error']);

$methods = ['Cash', 'JazzCash', 'Easypaisa', 'Bank Transfer'];

// --- POST actions ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';
    $mid    = (int) ($_POST['member_id'] ?? 0);

    if ($mid <= 0) {
        $_SESSION['flash_error'] = 'Invalid member.';
        redirect('/admin/members.php');
    }

    $stmt = $pdo->prepare('SELECT * FROM members WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$mid]);
    $member = $stmt->fetch();

    if ($member === false) {
        $_SESSION['flash_error'] = 'Member not found.';
        redirect('/admin/members.php');
    }

    try {
        if ($action === 'approve_payment' || $action === 'approve_without_payment') {
            $withoutPayment = $action === 'approve_without_payment' && !empty($_POST['approve_without_payment']);
            $method         = $_POST['method'] ?? 'Cash';
            $reference      = trim($_POST['reference_no'] ?? '');

            if (!in_array($method, $methods, true)) {
                $method = 'Cash';
            }

            if ($member['status'] !== 'pending' && $member['status'] !== 'approved') {
                throw new Exception('Only a pending or approved member can be approved.');
            }

            if (!$withoutPayment && $member['payment_status'] === 'approved') {
                throw new Exception('This payment has already been approved.');
            }

            $months = plan_months($member['plan']);
            // First payment includes the physical-card fee when the
            // member asked for a printed card to be delivered.
            $amount = plan_total($member['plan'], !empty($member['physical_card']));
            [$periodFrom, $periodTo] = jec_period(
                $member['status'] === 'approved' ? $member['paid_until'] : null,
                today(),
                $months
            );

            $pdo->beginTransaction();

            // Lock the member row so two approvals cannot race.
            $lock = $pdo->prepare('SELECT * FROM members WHERE id = ? FOR UPDATE');
            $lock->execute([$mid]);
            $locked = $lock->fetch();

            $membershipId = $locked['membership_id'];
            $verifyToken  = $locked['verify_token'];

            if ($locked['status'] === 'pending') {
                if (empty($membershipId)) {
                    $membershipId = issue_membership_id($pdo);
                }

                if (empty($verifyToken)) {
                    $verifyToken = generate_verify_token();
                }
            }

            if (!$withoutPayment) {
                $receiptNo = next_receipt_no($pdo);
                $ins = $pdo->prepare(
                    'INSERT INTO payments (receipt_no, member_id, plan, physical_card, amount, months, period_from, period_to, method, reference_no, collected_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $receiptNo,
                    $mid,
                    $member['plan'],
                    !empty($member['physical_card']) ? 1 : 0,
                    $amount,
                    $months,
                    $periodFrom,
                    $periodTo,
                    $method,
                    $reference !== '' ? $reference : null,
                    (int) $admin['id'],
                ]);
            } else {
                $periodTo = $locked['paid_until'];
            }

            $upd = $pdo->prepare(
                "UPDATE members SET status = 'approved', payment_status = 'approved',
                 membership_id = ?, verify_token = ?, joined_at = COALESCE(joined_at, ?),
                 paid_until = ?, payment_txn_id = COALESCE(payment_txn_id, ?)
                 WHERE id = ?"
            );
            $upd->execute([
                $membershipId,
                $verifyToken,
                today(),
                $periodTo,
                $reference !== '' ? $reference : null,
                $mid,
            ]);

            $pdo->commit();

            log_activity((int) $admin['id'], $withoutPayment ? 'member.approved_without_payment' : 'member.approved', 'member', $mid, [
                'membership_id' => $membershipId,
                'plan'          => $member['plan'],
                'amount'        => $withoutPayment ? null : $amount,
                'paid_until'    => $periodTo,
            ]);

            $flashMessage = $withoutPayment
                ? 'Member approved without payment. Membership ID ' . $membershipId . ' issued; paid_until is still empty.'
                : 'Member approved. Membership ID ' . $membershipId . ' issued and payment recorded.';

            // Welcome email, first approval only. Sending never blocks
            // the approval: a failure is logged and noted, and the
            // approval still stands.
            if ($member['status'] === 'pending' && trim((string) $member['email']) !== '') {
                try {
                    $greeting = send_greeting_email(
                        trim((string) $member['email']),
                        $member['full_name'],
                        $membershipId,
                        $member['plan'],
                        $withoutPayment ? null : $periodTo
                    );

                    if ($greeting['ok']) {
                        log_activity((int) $admin['id'], 'member.greeting_email_sent', 'member', $mid, [
                            'email'         => trim((string) $member['email']),
                            'membership_id' => $membershipId,
                        ]);
                    } else {
                        log_activity((int) $admin['id'], 'member.greeting_email_failed', 'member', $mid, [
                            'email' => trim((string) $member['email']),
                            'error' => $greeting['error'],
                        ]);
                        $flashMessage .= ' The welcome email could not be sent.';
                    }
                } catch (Throwable $e) {
                    error_log('JEC greeting email failed for member ' . $mid . ': ' . $e->getMessage());
                    log_activity((int) $admin['id'], 'member.greeting_email_failed', 'member', $mid, [
                        'email' => trim((string) $member['email']),
                        'error' => $e->getMessage(),
                    ]);
                    $flashMessage .= ' The welcome email could not be sent.';
                }
            }

            $_SESSION['flash'] = $flashMessage;
        } elseif ($action === 'reject_payment') {
            $reason = trim($_POST['reason'] ?? '');

            if ($reason === '') {
                throw new Exception('Please give a reason for the rejection.');
            }

            $upd = $pdo->prepare(
                "UPDATE members SET status = 'rejected', payment_status = 'rejected', payment_notes = ? WHERE id = ?"
            );
            $upd->execute([$reason, $mid]);
            log_activity((int) $admin['id'], 'member.rejected', 'member', $mid, ['reason' => $reason]);
            $_SESSION['flash'] = 'Application rejected.';
        } elseif ($action === 'suspend' || $action === 'reactivate') {
            if ($action === 'suspend') {
                $reason = trim($_POST['reason'] ?? '');

                if ($reason === '') {
                    throw new Exception('Please give a reason for the suspension.');
                }

                $upd = $pdo->prepare('UPDATE members SET is_suspended = 1, suspend_reason = ? WHERE id = ?');
                $upd->execute([$reason, $mid]);
                log_activity((int) $admin['id'], 'member.suspended', 'member', $mid, ['reason' => $reason]);
                $_SESSION['flash'] = 'Member suspended.';
            } else {
                $upd = $pdo->prepare('UPDATE members SET is_suspended = 0, suspend_reason = NULL WHERE id = ?');
                $upd->execute([$mid]);
                log_activity((int) $admin['id'], 'member.reactivated', 'member', $mid);
                $reactivateMsg = 'Member reactivated.';

                // Greeting email on reactivation, same as on approval.
                // No email on file means no send and no error.
                if (trim((string) $member['email']) !== '' && !empty($member['membership_id'])) {
                    try {
                        $greeting = send_greeting_email(
                            trim((string) $member['email']),
                            $member['full_name'],
                            $member['membership_id'],
                            $member['plan'],
                            $member['paid_until']
                        );

                        if ($greeting['ok']) {
                            log_activity((int) $admin['id'], 'member.greeting_email_sent', 'member', $mid, [
                                'email'         => trim((string) $member['email']),
                                'membership_id' => $member['membership_id'],
                            ]);
                            $reactivateMsg .= ' A welcome email was sent to the member.';
                        } else {
                            log_activity((int) $admin['id'], 'member.greeting_email_failed', 'member', $mid, [
                                'email' => trim((string) $member['email']),
                                'error' => $greeting['error'],
                            ]);
                            $reactivateMsg .= ' The welcome email could not be sent.';
                        }
                    } catch (Throwable $e) {
                        error_log('JEC greeting email failed for member ' . $mid . ': ' . $e->getMessage());
                        log_activity((int) $admin['id'], 'member.greeting_email_failed', 'member', $mid, [
                            'email' => trim((string) $member['email']),
                            'error' => $e->getMessage(),
                        ]);
                        $reactivateMsg .= ' The welcome email could not be sent.';
                    }
                }

                $_SESSION['flash'] = $reactivateMsg;
            }
        } elseif ($action === 'delete') {
            $upd = $pdo->prepare('UPDATE members SET deleted_at = NOW() WHERE id = ?');
            $upd->execute([$mid]);
            log_activity((int) $admin['id'], 'member.deleted', 'member', $mid);
            $_SESSION['flash'] = 'Member deleted.';
            redirect('/admin/members.php');
        } elseif ($action === 'replace_photo') {
            if (empty($_FILES['photo']) || $_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE) {
                throw new Exception('Please choose a photo to upload.');
            }

            $path = upload_image($_FILES['photo'], UPLOAD_DIR . '/members');
            $upd  = $pdo->prepare('UPDATE members SET photo_path = ? WHERE id = ?');
            $upd->execute([$path, $mid]);
            log_activity((int) $admin['id'], 'member.photo_replaced', 'member', $mid);
            $_SESSION['flash'] = 'Photo replaced.';
        } elseif ($action === 'regenerate_token') {
            $token = generate_verify_token();
            $upd   = $pdo->prepare('UPDATE members SET verify_token = ? WHERE id = ?');
            $upd->execute([$token, $mid]);
            log_activity((int) $admin['id'], 'member.token_regenerated', 'member', $mid);
            $_SESSION['flash'] = 'Verification token regenerated. Any previously printed card QR code no longer works.';
        } else {
            throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $_SESSION['flash_error'] = $e->getMessage();
    }

    redirect('/admin/member_view.php?id=' . $mid);
}

// --- Load member ---------------------------------------------------------------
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

$status = member_status($member);

$stmt = $pdo->prepare(
    'SELECT p.*, a.name AS collected_by_name FROM payments p
     LEFT JOIN admins a ON a.id = p.collected_by
     WHERE p.member_id = ? ORDER BY p.created_at DESC'
);
$stmt->execute([$id]);
$payments = $stmt->fetchAll();

$page_title = $member['full_name'];
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($flash !== ''): ?><div class="alert alert-success" role="alert"><?= e($flash) ?></div><?php endif; ?>
<?php if ($flashError !== ''): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>

<div class="mb-3 d-flex flex-wrap gap-2">
    <a href="/admin/members.php" class="btn btn-outline-secondary">&larr; Back to Members</a>
    <a href="/admin/member_edit.php?id=<?= (int) $member['id'] ?>" class="btn btn-navy">Edit Member</a>
    <a href="/admin/collect_payment.php?member_id=<?= (int) $member['id'] ?>" class="btn btn-gold">Collect Payment</a>
    <?php if (!empty($member['membership_id'])): ?>
        <a href="/admin/print_card.php?id=<?= (int) $member['id'] ?>" class="btn btn-outline-primary">Print Card</a>
        <a href="/admin/print_bulk.php?ids=<?= (int) $member['id'] ?>" class="btn btn-outline-primary">Bulk Print (this member)</a>
    <?php endif; ?>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card shadow-sm mb-3">
            <div class="card-body text-center">
                <img src="/<?= e($member['photo_path']) ?>" alt="Photo of <?= e($member['full_name']) ?>"
                     class="img-fluid rounded mb-3" style="max-height: 320px; object-fit: cover;"
                     onerror="this.src='/assets/img/member-placeholder.png'">
                <h2 class="h5 mb-1"><?= e($member['full_name']) ?></h2>
                <p class="mb-1"><strong><?= e($member['membership_id'] ?? 'No ID issued yet') ?></strong></p>
                <p><span class="badge <?= e(status_badge_class($status)) ?>"><?= e($status) ?></span>
                   <span class="badge bg-secondary"><?= e(plan_label($member['plan'])) ?></span></p>
                <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>" enctype="multipart/form-data" class="mt-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="replace_photo">
                    <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                    <div class="input-group input-group-sm">
                        <input type="file" class="form-control" name="photo" accept="image/jpeg,image/png,image/webp" required>
                        <button type="submit" class="btn btn-outline-secondary">Replace Photo</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Card Info</h2></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-6">Card version</dt><dd class="col-6"><?= e($member['card_version']) ?></dd>
                    <dt class="col-6">Times printed</dt><dd class="col-6"><?= e($member['card_print_count']) ?></dd>
                    <dt class="col-6">Last printed</dt><dd class="col-6"><?= e($member['card_printed_at'] ?? 'Never') ?></dd>
                    <dt class="col-6">Verify token</dt><dd class="col-6"><code><?= e(substr($member['verify_token'] ?? '', 0, 8)) ?>…</code></dd>
                </dl>
                <?php if (!empty($member['verify_token'])): ?>
                    <p class="small text-muted mt-2 mb-0">Verify link: <?= e(SITE_URL) ?>/verify.php?token=<?= e($member['verify_token']) ?></p>
                <?php endif; ?>
                <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>" class="mt-3"
                      onsubmit="return confirm('Regenerate the QR verification token? Previously printed cards will stop verifying.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="regenerate_token">
                    <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-warning">Regenerate QR Token</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Member Details</h2></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Full name</dt><dd class="col-sm-8"><?= e($member['full_name']) ?></dd>
                    <dt class="col-sm-4">Guardian</dt><dd class="col-sm-8"><?= e($member['guardian_name'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Mobile</dt><dd class="col-sm-8"><?= e($member['mobile']) ?></dd>
                    <dt class="col-sm-4">CNIC</dt><dd class="col-sm-8"><?= e(mask_cnic($member['cnic_last4'])) ?></dd>
                    <dt class="col-sm-4">Date of birth</dt><dd class="col-sm-8"><?= e(fmt_date($member['dob'])) ?></dd>
                    <dt class="col-sm-4">Gender</dt><dd class="col-sm-8"><?= e($member['gender'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Email</dt><dd class="col-sm-8"><?= e($member['email'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Address</dt><dd class="col-sm-8"><?= e($member['address'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Plan</dt><dd class="col-sm-8"><?= e(plan_label($member['plan'])) ?> — <?= e(money(plan_price($member['plan']))) ?><?php if (!empty($member['physical_card'])): ?> + physical printed card <?= e(money(physical_card_fee())) ?> (print &amp; deliver)<?php endif; ?></dd>
                    <dt class="col-sm-4">Joined</dt><dd class="col-sm-8"><?= e(fmt_date($member['joined_at'])) ?></dd>
                    <dt class="col-sm-4">Paid until</dt><dd class="col-sm-8"><?= e(fmt_date($member['paid_until'])) ?></dd>
                    <dt class="col-sm-4">Payment status</dt><dd class="col-sm-8"><?= e(ucfirst($member['payment_status'])) ?></dd>
                    <?php if (!empty($member['suspend_reason'])): ?>
                        <dt class="col-sm-4">Suspend reason</dt><dd class="col-sm-8"><?= e($member['suspend_reason']) ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($member['payment_notes'])): ?>
                        <dt class="col-sm-4">Payment notes</dt><dd class="col-sm-8"><?= e($member['payment_notes']) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-4">Applied on</dt><dd class="col-sm-8"><?= e($member['created_at']) ?></dd>
                </dl>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Payment Proof</h2></div>
            <div class="card-body">
                <p class="mb-1"><strong>Transaction ID:</strong> <?= e($member['payment_txn_id'] ?? '—') ?></p>
                <?php if (!empty($member['payment_screenshot_path'])): ?>
                    <a href="/<?= e($member['payment_screenshot_path']) ?>" target="_blank" rel="noopener">
                        <img src="/<?= e($member['payment_screenshot_path']) ?>" alt="Payment screenshot"
                             class="img-fluid rounded border" style="max-height: 300px;">
                    </a>
                    <p class="mt-2 mb-0"><a href="/<?= e($member['payment_screenshot_path']) ?>" target="_blank" rel="noopener">Open full screenshot</a></p>
                <?php else: ?>
                    <p class="text-muted mb-0">No payment screenshot uploaded.</p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($member['status'] === 'pending' || $member['payment_status'] === 'pending'): ?>
            <div class="card shadow-sm mb-3 border-warning">
                <div class="card-header bg-white"><h2 class="h6 mb-0">Approve / Reject Application</h2></div>
                <div class="card-body">
                    <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>" class="row g-2 align-items-end mb-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="approve_payment">
                        <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                        <div class="col-md-4">
                            <label for="method" class="form-label">Payment Method</label>
                            <select class="form-select" id="method" name="method">
                                <?php foreach ($methods as $m): ?>
                                    <option value="<?= e($m) ?>"><?= e($m) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="reference_no" class="form-label">Reference No.</label>
                            <input type="text" class="form-control" id="reference_no" name="reference_no"
                                   value="<?= e($member['payment_txn_id'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <p class="mb-1"><strong>Amount:</strong> <?= e(money(plan_total($member['plan'], !empty($member['physical_card'])))) ?>
                            (<?= e(plan_label($member['plan'])) ?>, <?= e(plan_months($member['plan'])) ?> month(s)<?php if (!empty($member['physical_card'])): ?>, includes physical printed card <?= e(money(physical_card_fee())) ?><?php endif; ?>)</p>
                            <button type="submit" class="btn btn-gold">Approve Payment &amp; Member</button>
                        </div>
                    </form>
                    <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>" class="mb-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="approve_without_payment">
                        <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="approve_without_payment" name="approve_without_payment" value="1">
                            <label class="form-check-label" for="approve_without_payment">Approve without payment (paid_until stays empty)</label>
                        </div>
                        <button type="submit" class="btn btn-outline-primary">Approve Without Payment</button>
                    </form>
                    <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reject_payment">
                        <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                        <div class="mb-2">
                            <label for="reject_reason" class="form-label">Rejection reason</label>
                            <input type="text" class="form-control" id="reject_reason" name="reason" required maxlength="255" placeholder="e.g. Payment screenshot does not match the fee">
                        </div>
                        <button type="submit" class="btn btn-danger"
                                onclick="return confirm('Reject this application?');">Reject Application</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Account Actions</h2></div>
            <div class="card-body d-flex flex-wrap gap-2">
                <?php if (empty($member['is_suspended'])): ?>
                    <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>" class="d-flex gap-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="suspend">
                        <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                        <input type="text" class="form-control form-control-sm" name="reason" placeholder="Suspension reason" required maxlength="255">
                        <button type="submit" class="btn btn-sm btn-warning">Suspend</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reactivate">
                        <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-success">Reactivate</button>
                    </form>
                <?php endif; ?>
                <form method="post" action="/admin/member_view.php?id=<?= (int) $member['id'] ?>"
                      onsubmit="return confirm('Delete this member? This is a soft delete and can be reversed from the database.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete Member</button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Payment History</h2></div>
            <div class="card-body">
                <?php if ($payments === []): ?>
                    <p class="text-muted mb-0">No payments recorded yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Receipt</th><th>Period</th><th>Amount</th><th>Method</th><th>Collected By</th><th>Date</th><th></th></tr></thead>
                            <tbody>
                                <?php foreach ($payments as $p): ?>
                                    <tr>
                                        <td><?= e($p['receipt_no']) ?></td>
                                        <td><?= e(fmt_date($p['period_from'])) ?> – <?= e(fmt_date($p['period_to'])) ?></td>
                                        <td><?= e(money($p['amount'])) ?></td>
                                        <td><?= e($p['method']) ?></td>
                                        <td><?= e($p['collected_by_name'] ?? '—') ?></td>
                                        <td><?= e(fmt_date($p['created_at'])) ?></td>
                                        <td><a href="/admin/receipt.php?id=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-primary">Receipt</a></td>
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

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
